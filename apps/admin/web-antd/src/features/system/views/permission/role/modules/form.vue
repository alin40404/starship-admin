<script lang="ts" setup>
import type { FlattenedItem } from '@vben/common-ui';
import type { Recordable } from '@vben/types';
import type { VbenFormSchema } from '#/adapter/form';
import type { DeptNode } from '#/features/system/api/department';
import type { MenuTreeNode } from '#/features/system/api/menu';
import type { RoleDetail, RoleRow, RoleSavePayload } from '#/features/system/api/role';

import { computed, defineAsyncComponent, nextTick, onMounted, reactive, ref, watch } from 'vue';

import { useAccess } from '@vben/access';
import { Tree, useVbenDrawer, VbenCheckbox } from '@vben/common-ui';
import { $t } from '@vben/locales';
import { IconifyIcon } from '@vben/icons';

import { Empty, Input, message, Spin } from 'ant-design-vue';

const Cascader = defineAsyncComponent(
  () => import('ant-design-vue/es/cascader'),
);

import { useVbenForm } from '#/adapter/form';
import {
  createRole,
  fetchRole,
  syncRoleDepts,
  syncRoleMenus,
  updateRole,
} from '#/features/system/api/role';
import {
  fetchDepartmentOptionsTree,
  mapDeptForTreeSelect,
} from '#/features/system/api/department';
import { fetchMenuOptionsTree } from '#/features/system/api/menu';
import { ROLE_PERMISSIONS } from '#/features/system/constants/role-permissions';

import {
  buildRoleFormSchema,
  cascaderPathsToDeptIds,
  DATA_SCOPE_CUSTOM,
  deptIdsToCascaderPaths,
  ROLE_PERMISSION_CHECK_ALL_ICON,
} from '../data';

const emits = defineEmits<{ success: [] }>();

const { hasAccessByCodes } = useAccess();

type OpenMode = 'create' | 'edit' | 'view';

const MENU_TYPE_MENU = 2;
const MENU_TYPE_BUTTON = 3;

const editingId = ref<number | null>(null);
const openMode = ref<OpenMode>('create');
const detailLoading = ref(false);
const showFormContent = ref(false);
const menuTree = ref<MenuTreeNode[]>([]);
const menuReady = ref(false);
const menuSearchText = ref('');
const deptTree = ref<DeptNode[]>([]);
const deptReady = ref(false);

const isViewOnly = computed(() => openMode.value === 'view');

const canWriteRole = computed(() => {
  if (isViewOnly.value) {
    return false;
  }
  if (openMode.value === 'create') {
    return hasAccessByCodes([ROLE_PERMISSIONS.CREATE]);
  }
  if (openMode.value === 'edit') {
    return hasAccessByCodes([ROLE_PERMISSIONS.UPDATE]);
  }
  return false;
});

function mapMenuToVbenTree(
  nodes: MenuTreeNode[],
): Record<string, unknown>[] {
  return nodes.map((n) => {
    const typeStr =
      n.type === MENU_TYPE_BUTTON
        ? 'button'
        : n.type === MENU_TYPE_MENU
          ? 'menu'
          : 'catalog';
    const meta: Record<string, unknown> = {
      title: (n.title && n.title.trim()) || n.name,
    };
    const icon = n.icon?.trim();
    if (icon) {
      meta.icon = icon;
    }
    return {
      children: n.children?.length
        ? mapMenuToVbenTree(n.children)
        : undefined,
      id: n.id,
      meta,
      type: typeStr,
    };
  });
}

const vbenTreeData = computed(() => mapMenuToVbenTree(menuTree.value));

const allMenuIds = computed<number[]>(() => {
  const ids: number[] = [];
  const walk = (nodes: MenuTreeNode[]) => {
    for (const node of nodes) {
      ids.push(node.id);
      if (node.children?.length) {
        walk(node.children);
      }
    }
  };
  walk(menuTree.value);
  return ids;
});

/** 关键词筛选命中的节点 ID 集合（保留命中节点及其祖先、子孙，不改变 Tree 数据源避免丢弃未命中项勾选状态） */
const matchedMenuIdSet = computed<Set<number> | null>(() => {
  const kw = menuSearchText.value.trim().toLowerCase();
  if (!kw) {
    return null;
  }
  const matched = new Set<number>();
  const collectAll = (node: MenuTreeNode) => {
    matched.add(node.id);
    for (const child of node.children ?? []) {
      collectAll(child);
    }
  };
  const walk = (nodes: MenuTreeNode[]): boolean => {
    let anyMatched = false;
    for (const node of nodes) {
      const title = (
        (node.title && node.title.trim()) ||
        node.name
      ).toLowerCase();
      const perm = (node.permission ?? '').toLowerCase();
      if (title.includes(kw) || perm.includes(kw)) {
        collectAll(node);
        anyMatched = true;
        continue;
      }
      if (node.children?.length && walk(node.children)) {
        matched.add(node.id);
        anyMatched = true;
      }
    }
    return anyMatched;
  };
  walk(menuTree.value);
  return matched;
});

const isMenuSearchEmpty = computed(
  () => matchedMenuIdSet.value !== null && matchedMenuIdSet.value.size === 0,
);

const firstVisibleNodeId = computed<number | null>(() => {
  if (matchedMenuIdSet.value === null) {
    return menuTree.value[0]?.id ?? null;
  }
  for (const node of menuTree.value) {
    if (matchedMenuIdSet.value.has(node.id)) {
      return node.id;
    }
  }
  return null;
});

function getMenuCheckAllState(modelValue: unknown): {
  checked: boolean;
  indeterminate: boolean;
} {
  const total = allMenuIds.value.length;
  if (total === 0) {
    return { checked: false, indeterminate: false };
  }
  const selected = new Set(
    ((modelValue as (number | string)[] | undefined) ?? []).map((v) =>
      Number(v),
    ),
  );
  let count = 0;
  for (const id of allMenuIds.value) {
    if (selected.has(id)) {
      count++;
    }
  }
  return {
    checked: count === total,
    indeterminate: count > 0 && count < total,
  };
}

function handleToggleCheckAllMenus(slotProps: Record<string, any>) {
  if (!canWriteRole.value || allMenuIds.value.length === 0) {
    return;
  }
  const { checked } = getMenuCheckAllState(slotProps.modelValue);
  slotProps['onUpdate:modelValue']?.(checked ? [] : [...allMenuIds.value]);
}

const deptCascaderOptions = computed(() =>
  mapDeptForTreeSelect(deptTree.value),
);

function getAuthNodeClass(item: FlattenedItem<Recordable<any>>) {
  const classes: string[] = [];
  const type = item.value?.type as string | undefined;
  const id = Number(item.value?.id);
  if (type === 'button') {
    classes.push('permission-tree-btn');
  } else if (type === 'menu') {
    classes.push('permission-tree-menu');
  } else if (type === 'catalog') {
    classes.push('permission-tree-catalog');
    if (id === firstVisibleNodeId.value) {
      classes.push('permission-tree-catalog--first');
    }
  }
  if (matchedMenuIdSet.value !== null && !matchedMenuIdSet.value.has(id)) {
    classes.push('permission-tree-node--hidden');
  }
  return classes.join(' ');
}

const [Form, formApi] = useVbenForm(
  reactive({
    commonConfig: {
      componentProps: {
        class: 'w-full',
      },
      labelClass: 'justify-start',
    },
    layout: 'vertical' as const,
    schema: [] as VbenFormSchema[],
    showDefaultActions: false,
    wrapperClass: 'grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1',
  }) as any,
);

watch(
  [editingId, openMode, canWriteRole],
  () => {
    formApi.setState({
      schema: buildRoleFormSchema({
        isEdit: editingId.value !== null,
        lockBuiltin: false,
        readonly: !canWriteRole.value,
      }),
    });
  },
  { immediate: true },
);

const drawerTitle = computed(() => {
  if (openMode.value === 'view') {
    return $t('permission.role.viewRole');
  }
  return editingId.value
    ? $t('permission.role.editRole')
    : $t('permission.role.createRoleTitle');
});

function stripRolePayload(values: Record<string, unknown>): RoleSavePayload {
  const { menu_ids: _m, dept_ids: _d, ...rest } = values;
  return rest as unknown as RoleSavePayload;
}

function applyRolePreview(row: RoleRow) {
  formApi.setValues({
    code: row.code,
    data_scope: row.data_scope,
    dept_ids: [],
    menu_ids: [],
    name: row.name,
    remark: row.remark ?? '',
    status: row.status,
  });
}

function applyRoleDetail(detail: RoleDetail) {
  formApi.setValues({
    code: detail.code,
    data_scope: detail.data_scope,
    dept_ids: detail.dept_ids ?? [],
    menu_ids: detail.menu_ids ?? [],
    name: detail.name,
    remark: detail.remark ?? '',
    status: detail.status,
  });
}

function applyCreateDefaults() {
  formApi.setValues({
    code: '',
    data_scope: 1,
    dept_ids: [],
    menu_ids: [],
    name: '',
    remark: '',
    status: 1,
  });
}

function resolveOpenPayload() {
  const data = drawerApi.getData<
    (RoleRow & { _mode?: 'view' }) | Record<string, never>
  >();
  const id =
    data && typeof (data as RoleRow).id === 'number'
      ? (data as RoleRow).id
      : null;
  const isView = (data as RoleRow & { _mode?: 'view' })?._mode === 'view';

  return {
    data: data as RoleRow,
    id,
    isView,
  };
}

function applyDrawerFooterState() {
  if (openMode.value === 'view' || !canWriteRole.value) {
    drawerApi.setState({
      cancelText: $t('system.shared.close'),
      showConfirmButton: false,
    });
  } else {
    drawerApi.setState({
      cancelText: undefined,
      showConfirmButton: true,
    });
  }
}

async function mountDrawerForm() {
  const { data, id } = resolveOpenPayload();

  formApi.resetForm();
  showFormContent.value = true;
  await nextTick();

  if (id) {
    applyRolePreview(data);
    void loadRoleDetail(id);
    return;
  }

  applyCreateDefaults();
}

async function loadRoleDetail(id: number) {
  detailLoading.value = true;
  try {
    await Promise.all([ensureMenuTree(), ensureDeptTree()]);
    const detail = await fetchRole(id);
    applyRoleDetail(detail);
  } catch {
    drawerApi.close();
  } finally {
    detailLoading.value = false;
  }
}

const [Drawer, drawerApi] = useVbenDrawer({
  async onConfirm() {
    if (!canWriteRole.value) {
      drawerApi.close();
      return;
    }
    const { valid } = await formApi.validate();
    if (!valid) {
      return;
    }
    const raw = (await formApi.getValues()) as Record<string, unknown>;
    const menuIds = ((raw.menu_ids as (number | string)[] | undefined) ?? []).map(
      (k) => Number(k),
    );
    const dataScope = Number(raw.data_scope);
    const deptIds =
      dataScope === DATA_SCOPE_CUSTOM
        ? ((raw.dept_ids as (number | string)[] | undefined) ?? []).map((k) =>
            Number(k),
          )
        : [];
    const values = stripRolePayload(raw);
    drawerApi.lock();
    try {
      if (!editingId.value) {
        const created = await createRole(values);
        await syncRoleMenus(created.id, menuIds);
        if (dataScope === DATA_SCOPE_CUSTOM) {
          await syncRoleDepts(created.id, deptIds);
        }
        message.success($t('crud.created'));
      } else {
        await updateRole(editingId.value, values);
        await syncRoleMenus(editingId.value, menuIds);
        if (dataScope === DATA_SCOPE_CUSTOM) {
          await syncRoleDepts(editingId.value, deptIds);
        }
        message.success($t('crud.saved'));
      }
      drawerApi.close();
      emits('success');
    } finally {
      drawerApi.unlock();
    }
  },

  async onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      showFormContent.value = false;
      detailLoading.value = false;
      menuSearchText.value = '';
      drawerApi.setState({
        cancelText: undefined,
        loading: false,
        showConfirmButton: true,
      });
      return;
    }

    const { id, isView } = resolveOpenPayload();
    editingId.value = id;
    openMode.value = isView ? 'view' : id ? 'edit' : 'create';
    menuSearchText.value = '';
    showFormContent.value = false;
    drawerApi.setState({ loading: true });
    applyDrawerFooterState();
  },

  onOpened() {
    void mountDrawerForm().finally(() => {
      drawerApi.setState({ loading: false });
    });
  },
});

async function loadMenuTree() {
  menuTree.value = await fetchMenuOptionsTree();
  menuReady.value = true;
}

async function ensureMenuTree() {
  if (!menuReady.value) {
    await loadMenuTree();
  }
}

async function loadDeptTree() {
  deptTree.value = await fetchDepartmentOptionsTree(true);
  deptReady.value = true;
}

async function ensureDeptTree() {
  if (!deptReady.value) {
    await loadDeptTree();
  }
}

onMounted(() => {
  void loadMenuTree();
  void loadDeptTree();
});
</script>

<template>
  <Drawer :title="drawerTitle" class="max-w-[720px] w-[92vw]">
    <Form v-if="showFormContent" class="role-drawer-form">
      <template #dept_ids="slotProps">
        <div class="dept-cascader-field w-full min-w-0">
          <Cascader
            v-if="deptReady"
            :allow-clear="canWriteRole"
            class="dept-cascader w-full"
            :disabled="!canWriteRole"
            :field-names="{
              label: 'label',
              value: 'value',
              children: 'children',
            }"
            max-tag-count="responsive"
            :multiple="true"
            :options="deptCascaderOptions"
            :placeholder="$t('permission.role.selectDataDept')"
            show-checked-strategy="SHOW_CHILD"
            style="width: 100%"
            :value="
              deptIdsToCascaderPaths(
                (slotProps.modelValue as number[] | undefined) ?? [],
                deptCascaderOptions,
              )
            "
            @update:value="
              (paths: number[][]) =>
                slotProps['onUpdate:modelValue']?.(
                  cascaderPathsToDeptIds(paths),
                )
            "
          />
          <div
            v-else
            class="border-input bg-background h-8 w-full animate-pulse rounded-md border"
          />
        </div>
      </template>
      <template #menu_ids="slotProps">
        <Spin :spinning="!menuReady || detailLoading" wrapper-class-name="w-full">
          <div
            :class="[
              'permission-tree w-full',
              { 'permission-tree--readonly': !canWriteRole },
            ]"
          >
            <!-- 滚动吸顶工具栏：全选 + 关键词筛选 -->
            <div class="role-perm-sticky-header bg-background">
              <div
                class="role-perm-toolbar border-border bg-background flex items-center justify-between gap-3 rounded-t border"
              >
                <div class="shrink-0">
                  <VbenCheckbox
                    :disabled="!canWriteRole || allMenuIds.length === 0"
                    :indeterminate="
                      getMenuCheckAllState(slotProps.modelValue).indeterminate
                    "
                    :model-value="
                      getMenuCheckAllState(slotProps.modelValue).checked ||
                      getMenuCheckAllState(slotProps.modelValue).indeterminate
                    "
                    @update:model-value="handleToggleCheckAllMenus(slotProps)"
                  >
                    <span
                      class="inline-flex items-center gap-1.5 whitespace-nowrap text-sm font-medium leading-5 text-foreground"
                    >
                      <IconifyIcon
                        class="text-primary size-4 shrink-0"
                        :icon="ROLE_PERMISSION_CHECK_ALL_ICON"
                      />
                      <span>{{ $t('system.shared.all') }}</span>
                    </span>
                  </VbenCheckbox>
                </div>

                <div class="role-perm-search-wrap shrink-0">
                  <Input
                    v-model:value="menuSearchText"
                    allow-clear
                    size="small"
                    :placeholder="
                      $t('permission.personalPermission.searchMenuPlaceholder')
                    "
                  />
                </div>
              </div>
            </div>

            <div
              v-if="isMenuSearchEmpty"
              class="border-border bg-background rounded-b border border-t-0 py-8"
            >
              <Empty :description="$t('common.noData')" />
            </div>

            <Tree
              v-show="!isMenuSearchEmpty"
              :tree-data="vbenTreeData"
              :check-all-icon="ROLE_PERMISSION_CHECK_ALL_ICON"
              :check-all-label="$t('system.shared.all')"
              multiple
              bordered
              :default-expanded-level="10"
              :disabled="!canWriteRole"
              :get-node-class="getAuthNodeClass"
              v-bind="slotProps"
              value-field="id"
              label-field="meta.title"
              icon-field="meta.icon"
            >
              <template #node="{ value }">
                <IconifyIcon
                  v-if="value.meta?.icon && value.type !== 'button'"
                  class="size-4 shrink-0 text-primary"
                  :icon="value.meta.icon"
                />
                <span
                  :class="{
                    'permission-tree-btn-label min-w-0 flex-1 truncate':
                      value.type === 'button',
                    'permission-tree-menu-label min-w-0 truncate':
                      value.type === 'menu',
                    'permission-tree-catalog-label min-w-0 truncate':
                      value.type === 'catalog',
                  }"
                  :title="String(value.meta?.title ?? '')"
                >
                  {{ value.meta?.title }}
                </span>
              </template>
            </Tree>
          </div>
        </Spin>
      </template>
    </Form>
  </Drawer>
</template>

<style scoped>
.role-drawer-form :deep(.grid > .col-span-full) {
  width: 100%;
}

/* 解除权限树所在表单项的 overflow-hidden，使工具栏 position: sticky 正常生效 */
.role-drawer-form :deep(.role-perm-field) {
  padding-bottom: 0 !important;
  overflow: visible !important;
}

.role-drawer-form :deep(.role-perm-field > .flex-auto),
.role-drawer-form :deep(.role-perm-field .overflow-hidden) {
  overflow: visible !important;
}

/** 角色权限树：默认全展开，保留边框与顶部吸顶全选筛选栏，三级层次排版 */
.role-drawer-form {
  --permission-tree-pl: 1rem;
}

.role-drawer-form :deep(.role-perm-sticky-header) {
  position: sticky;
  top: -1rem;
  z-index: 20;
  padding-top: 0.25rem;
}

.role-drawer-form :deep(.role-perm-toolbar) {
  padding: 0.375rem 0.75rem 0.375rem var(--permission-tree-pl);
}

.role-drawer-form :deep(.role-perm-toolbar .flex.items-center > label) {
  display: inline-flex;
  min-width: 0;
  align-items: center;
  margin-left: 0.375rem;
}

.role-drawer-form :deep(.role-perm-search-wrap) {
  width: 210px;
  max-width: 55%;
}

.role-drawer-form :deep(.permission-tree .container.list-none) {
  padding-bottom: 0.5rem;
  border-top: none;
  border-radius: 0 0 0.25rem 0.25rem;
}

/* 隐藏 Tree 内置工具行（已由上方吸顶工具栏替代） */
.role-drawer-form
  :deep(
    .permission-tree .container.list-none > div:has(> .flex.size-5.flex-1.cursor-pointer)
  ) {
  display: none !important;
}

/* 去掉节点箭头与占位，层级缩进改由内容区表达，checkbox 第一列统一对齐 */
.role-drawer-form :deep(.permission-tree .tree-node) {
  margin-left: 0 !important;
  padding-right: 0.5rem;
  padding-left: var(--permission-tree-pl) !important;
  border-radius: 0.25rem;
}

.role-drawer-form :deep(.permission-tree .tree-node > :first-child),
.role-drawer-form :deep(.permission-tree .tree-node > :last-child) {
  display: none;
}

.role-drawer-form :deep(.permission-tree .tree-node > .flex.items-center.gap-1) {
  min-width: 0;
  flex: 1;
  align-items: center;
}

.role-drawer-form
  :deep(.permission-tree .tree-node button[role='checkbox']) {
  flex-shrink: 0;
}

/* 一级：目录模块 */
.role-drawer-form :deep(.permission-tree .tree-node.permission-tree-catalog) {
  position: relative;
  display: flex !important;
  width: 100% !important;
  margin-top: 0.75rem;
  padding: 0.5rem 0.75rem 0.5rem var(--permission-tree-pl);
  background: hsl(var(--muted) / 0.45);
  border-left: none;
  font-weight: 600;
}

.role-drawer-form :deep(.permission-tree .tree-node.permission-tree-catalog::before) {
  position: absolute;
  top: 0;
  bottom: 0;
  left: 0;
  width: 3px;
  background: hsl(var(--primary));
  content: '';
}

.role-drawer-form
  :deep(.permission-tree .tree-node.permission-tree-catalog--first) {
  margin-top: 0 !important;
}

.role-drawer-form :deep(.permission-tree-catalog-label) {
  font-size: 0.9375rem;
  font-weight: 600;
  line-height: 1.375rem;
  color: hsl(var(--foreground));
}

/* 二级：页面菜单 */
.role-drawer-form :deep(.permission-tree .tree-node.permission-tree-menu) {
  display: flex !important;
  width: 100% !important;
  margin-top: 0.375rem;
  padding: 0.375rem 0.75rem 0.25rem var(--permission-tree-pl);
}

.role-drawer-form :deep(.permission-tree-menu-label) {
  font-size: 0.8125rem;
  font-weight: 400;
  line-height: 1.125rem;
  color: hsl(var(--foreground) / 0.78);
}

/* 三级：按钮权限，每行 4 个 */
.role-drawer-form :deep(.permission-tree .tree-node.permission-tree-btn) {
  display: inline-flex !important;
  box-sizing: border-box;
  width: 25% !important;
  max-width: 25%;
  margin-top: 0;
  padding: 0.25rem 0.5rem 0.25rem var(--permission-tree-pl);
  vertical-align: top;
}

.role-drawer-form
  :deep(
    .permission-tree
      .tree-node.permission-tree-btn
      > .flex.items-center.gap-1
      > .flex.items-center.gap-1
  ) {
  min-width: 0;
  flex: 1;
  overflow: hidden;
}

.role-drawer-form :deep(.permission-tree .tree-node.permission-tree-btn > .flex.items-center.gap-1) {
  min-width: 0;
  flex: 1;
  overflow: hidden;
}

.role-drawer-form :deep(.permission-tree-btn-label) {
  display: block;
  font-size: 0.8125rem;
  font-weight: 400;
  line-height: 1.125rem;
  color: hsl(var(--foreground) / 0.78);
}

@media (max-width: 767px) {
  /* 移动端：按钮权限 checkbox 每行 3 列 */
  .role-drawer-form :deep(.permission-tree .tree-node.permission-tree-btn) {
    width: 33.3333% !important;
    max-width: 33.3333%;
    padding-inline: 0.25rem 0.375rem;
  }
}

.role-drawer-form :deep(.role-dept-field) {
  width: 100%;
  min-width: 0;
}

.role-drawer-form :deep(.role-dept-field > .w-full.flex-auto) {
  width: 100%;
  min-width: 0;
}

.role-drawer-form :deep(.dept-cascader-field) {
  display: block;
  width: 100%;
  min-width: 0;
}

.role-drawer-form :deep(.dept-cascader.ant-select),
.role-drawer-form :deep(.dept-cascader-field .ant-select) {
  display: block;
  width: 100% !important;
  max-width: 100%;
}

.role-drawer-form :deep(.dept-cascader-field .ant-select-selector) {
  width: 100% !important;
}

.role-drawer-form :deep(.permission-tree--readonly) {
  @apply text-muted-foreground;
}

.role-drawer-form :deep(.permission-tree--readonly .tree-node) {
  @apply cursor-default;
}

.role-drawer-form :deep(.permission-tree--readonly button[role='checkbox']) {
  pointer-events: none;
  @apply opacity-100;
}

.role-drawer-form
  :deep(
    .permission-tree--readonly button[role='checkbox'][data-state='checked']
  ) {
  @apply border-border bg-muted text-muted-foreground;
}

.role-drawer-form :deep(.permission-tree--readonly button[role='checkbox'][data-state='checked'][data-disabled]) {
  @apply opacity-90;
}

/* 关键词未命中节点仅隐藏展示（置于 catalog/menu/btn 之后以覆盖其 display !important），不改动勾选状态 */
.role-drawer-form
  :deep(
    .permission-tree
      .tree-node.permission-tree-node--hidden.permission-tree-node--hidden
  ) {
  display: none !important;
}

</style>
