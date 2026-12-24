<script lang="ts" setup>
import type { PersonalPermissionMenuNode } from '#/features/system/api/personal-permission';

import { computed, ref, watch } from 'vue';

import { VbenCheckbox } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { $t, i18n } from '@vben/locales';

import { Empty, Input, Tooltip } from 'ant-design-vue';

import { ROLE_PERMISSION_CHECK_ALL_ICON } from '#/features/system/views/permission/role/data';
import { resolveMenuI18nKey } from '#/utils/menu-i18n';

const props = withDefaults(
  defineProps<{
    mode: 'deny' | 'grant';
    nodes: PersonalPermissionMenuNode[];
    roleMenuIds: number[];
    modelValue: number[];
    disabled?: boolean;
  }>(),
  {
    disabled: false,
  },
);

const emits = defineEmits<{
  'update:modelValue': [value: number[]];
}>();

const MENU_TYPE_CATALOG = 1;
const MENU_TYPE_BUTTON = 3;

const searchText = ref('');

const roleSet = computed(() => new Set<number>(props.roleMenuIds));
const selectedSet = computed(() => new Set<number>(props.modelValue));

function hasTranslation(key: string): boolean {
  const te = (i18n.global as unknown as { te?: (k: string) => boolean }).te;
  return typeof te === 'function' ? te(key) : false;
}

function resolveNodeTitle(node: PersonalPermissionMenuNode): string {
  const i18nKey = resolveMenuI18nKey(node, hasTranslation);
  if (i18nKey) {
    return $t(i18nKey);
  }
  return (node.title && node.title.trim()) || node.name;
}

/** 节点是否为具体可分配节点（非含子节点的目录容器） */
function isConcreteNode(node: PersonalPermissionMenuNode): boolean {
  if (node.type !== MENU_TYPE_CATALOG) {
    return true;
  }
  return !node.children || node.children.length === 0;
}

/** 收集子树中所有具体可分配节点 ID */
function collectConcreteIds(node: PersonalPermissionMenuNode): number[] {
  const ids: number[] = [];
  if (isConcreteNode(node)) {
    ids.push(node.id);
  }
  for (const child of node.children ?? []) {
    ids.push(...collectConcreteIds(child));
  }
  return ids;
}

/** 建立 parent_id 索引与节点映射 */
const nodeMap = computed(() => {
  const map = new Map<number, PersonalPermissionMenuNode>();
  const walk = (list: PersonalPermissionMenuNode[]) => {
    for (const item of list) {
      map.set(item.id, item);
      if (item.children?.length) {
        walk(item.children);
      }
    }
  };
  walk(props.nodes);
  return map;
});

/** 个人收回模式：仅保留包含角色已有权限的分支 */
const effectiveNodes = computed<PersonalPermissionMenuNode[]>(() => {
  if (props.mode === 'grant') {
    return props.nodes;
  }
  const pruneForRole = (
    list: PersonalPermissionMenuNode[],
  ): PersonalPermissionMenuNode[] => {
    const out: PersonalPermissionMenuNode[] = [];
    for (const item of list) {
      const prunedChildren = item.children?.length
        ? pruneForRole(item.children)
        : [];
      const selfInRole = isConcreteNode(item) && roleSet.value.has(item.id);
      if (selfInRole || prunedChildren.length > 0) {
        out.push({
          ...item,
          children: prunedChildren,
        });
      }
    }
    return out;
  };
  return pruneForRole(props.nodes);
});

/** 按关键词过滤展示树（不影响未命中节点的选中状态） */
const filteredNodes = computed<PersonalPermissionMenuNode[]>(() => {
  const kw = searchText.value.trim().toLowerCase();
  if (!kw) {
    return effectiveNodes.value;
  }
  const filterWalk = (
    list: PersonalPermissionMenuNode[],
  ): PersonalPermissionMenuNode[] => {
    const out: PersonalPermissionMenuNode[] = [];
    for (const item of list) {
      const title = resolveNodeTitle(item).toLowerCase();
      const perm = (item.permission ?? '').toLowerCase();
      const selfMatch = title.includes(kw) || perm.includes(kw);
      if (selfMatch) {
        out.push(item);
        continue;
      }
      const matchedChildren = item.children?.length
        ? filterWalk(item.children)
        : [];
      if (matchedChildren.length > 0) {
        out.push({
          ...item,
          children: matchedChildren,
        });
      }
    }
    return out;
  };
  return filterWalk(effectiveNodes.value);
});

/** 当前模式全部可操作的具体节点 ID */
const allOperableIds = computed<number[]>(() => {
  const ids: number[] = [];
  const walk = (list: PersonalPermissionMenuNode[]) => {
    for (const item of list) {
      if (isConcreteNode(item)) {
        if (props.mode === 'grant') {
          if (!roleSet.value.has(item.id)) {
            ids.push(item.id);
          }
        } else if (roleSet.value.has(item.id)) {
          ids.push(item.id);
        }
      }
      if (item.children?.length) {
        walk(item.children);
      }
    }
  };
  walk(effectiveNodes.value);
  return ids;
});

/** 判断某个具体节点当前是否处于视觉「已勾选」状态 */
function isConcreteChecked(id: number): boolean {
  if (props.mode === 'grant') {
    return roleSet.value.has(id) || selectedSet.value.has(id);
  }
  // deny 模式：不在 deny 列表中即表示保留（勾选）
  return !selectedSet.value.has(id);
}

/** 获取节点子树内全部相关具体节点 ID（deny 模式仅统计角色拥有节点） */
function getRelevantConcreteIds(node: PersonalPermissionMenuNode): number[] {
  const ids = collectConcreteIds(node);
  if (props.mode === 'deny') {
    return ids.filter((id) => roleSet.value.has(id));
  }
  return ids;
}

/** 获取节点子树内可编辑的具体节点 ID */
function getEditableConcreteIds(node: PersonalPermissionMenuNode): number[] {
  const ids = getRelevantConcreteIds(node);
  if (props.mode === 'grant') {
    return ids.filter((id) => !roleSet.value.has(id));
  }
  return ids;
}

function isNodeLocked(node: PersonalPermissionMenuNode): boolean {
  if (props.disabled) {
    return true;
  }
  if (props.mode === 'grant') {
    return getEditableConcreteIds(node).length === 0;
  }
  return getRelevantConcreteIds(node).length === 0;
}

function getNodeCheckState(node: PersonalPermissionMenuNode): {
  checked: boolean;
  indeterminate: boolean;
} {
  const relevant = getRelevantConcreteIds(node);
  if (relevant.length === 0) {
    return { checked: false, indeterminate: false };
  }
  let checkedCount = 0;
  for (const id of relevant) {
    if (isConcreteChecked(id)) {
      checkedCount++;
    }
  }
  if (checkedCount === 0) {
    return { checked: false, indeterminate: false };
  }
  if (checkedCount === relevant.length) {
    return { checked: true, indeterminate: false };
  }
  return { checked: false, indeterminate: true };
}

/** 顶部「全选」状态 */
const checkAllState = computed(() => {
  const ids = allOperableIds.value;
  if (ids.length === 0) {
    return { checked: false, indeterminate: false, disabled: true };
  }
  let checkedCount = 0;
  for (const id of ids) {
    if (isConcreteChecked(id)) {
      checkedCount++;
    }
  }
  return {
    checked: checkedCount === ids.length,
    indeterminate: checkedCount > 0 && checkedCount < ids.length,
    disabled: props.disabled,
  };
});

function emitIds(nextSet: Set<number>) {
  emits(
    'update:modelValue',
    Array.from(nextSet).sort((a, b) => a - b),
  );
}

function onToggleCheckAll(checked: boolean) {
  if (props.disabled) {
    return;
  }
  if (props.mode === 'grant') {
    emitIds(checked ? new Set(allOperableIds.value) : new Set());
  } else {
    // deny 模式：全选保留 => deny 为空；取消全选 => 全部角色权限均收回
    emitIds(checked ? new Set() : new Set(allOperableIds.value));
  }
}

/** 向上查找非目录祖先（如按钮对应的页面菜单） */
function collectConcreteAncestors(id: number): number[] {
  const ancestors: number[] = [];
  let current = nodeMap.value.get(id);
  while (current && current.parent_id > 0) {
    const parent = nodeMap.value.get(current.parent_id);
    if (!parent) {
      break;
    }
    if (isConcreteNode(parent)) {
      ancestors.push(parent.id);
    }
    current = parent;
  }
  return ancestors;
}

function onToggleNode(node: PersonalPermissionMenuNode, nextChecked: boolean) {
  if (isNodeLocked(node)) {
    return;
  }

  const next = new Set<number>(selectedSet.value);
  const editableIds = getEditableConcreteIds(node);

  if (props.mode === 'grant') {
    if (nextChecked) {
      for (const id of editableIds) {
        next.add(id);
      }
      // 勾选子节点时，自动补全其尚未被角色赋予的上级菜单（如勾选按钮自动勾选所属菜单）
      for (const ancestorId of collectConcreteAncestors(node.id)) {
        if (!roleSet.value.has(ancestorId)) {
          next.add(ancestorId);
        }
      }
    } else {
      for (const id of editableIds) {
        next.delete(id);
      }
    }
    emitIds(next);
    return;
  }

  // deny 模式：nextChecked = true 表示保留（从 deny 移除），false 表示收回（加入 deny）
  if (nextChecked) {
    for (const id of editableIds) {
      next.delete(id);
    }
    // 恢复某按钮时，自动恢复其所属菜单，避免菜单被收回导致页面不可达
    for (const ancestorId of collectConcreteAncestors(node.id)) {
      if (roleSet.value.has(ancestorId)) {
        next.delete(ancestorId);
      }
    }
  } else {
    for (const id of editableIds) {
      next.add(id);
    }
    // 若某菜单下所有角色按钮均已收回，联动收回该菜单本身
    let current = nodeMap.value.get(node.id);
    while (current && current.parent_id > 0) {
      const parent = nodeMap.value.get(current.parent_id);
      if (!parent || !isConcreteNode(parent) || !roleSet.value.has(parent.id)) {
        break;
      }
      const childConcreteIds = (parent.children ?? [])
        .flatMap((c) => collectConcreteIds(c))
        .filter((id) => roleSet.value.has(id));
      if (
        childConcreteIds.length > 0 &&
        childConcreteIds.every((id) => next.has(id))
      ) {
        next.add(parent.id);
      } else {
        break;
      }
      current = parent;
    }
  }

  emitIds(next);
}

watch(
  () => props.mode,
  () => {
    searchText.value = '';
  },
);

/** 拆分子节点为「按钮列表」和「下级菜单/目录」以便分层排版 */
function splitChildren(node: PersonalPermissionMenuNode): {
  buttons: PersonalPermissionMenuNode[];
  subMenus: PersonalPermissionMenuNode[];
} {
  const buttons: PersonalPermissionMenuNode[] = [];
  const subMenus: PersonalPermissionMenuNode[] = [];
  for (const child of node.children ?? []) {
    if (child.type === MENU_TYPE_BUTTON) {
      buttons.push(child);
    } else {
      subMenus.push(child);
    }
  }
  return { buttons, subMenus };
}
</script>

<template>
  <div
    :class="[
      'personal-perm-tree w-full select-none',
      { 'personal-perm-tree--readonly': disabled },
    ]"
  >
    <!-- 滚动吸顶区：外部 Tabs/提示 + 顶部全选与筛选工具行 -->
    <div class="perm-sticky-header bg-background">
      <slot name="sticky-top" />

      <div
        class="perm-toolbar border-border bg-background flex items-center justify-between gap-3 rounded-t border"
      >
        <div class="perm-check-all shrink-0">
          <VbenCheckbox
            :disabled="checkAllState.disabled"
            :indeterminate="checkAllState.indeterminate"
            :model-value="checkAllState.checked || checkAllState.indeterminate"
            @update:model-value="onToggleCheckAll(!checkAllState.checked)"
          >
            <span
              class="inline-flex items-center gap-1.5 whitespace-nowrap text-sm font-medium leading-5 text-foreground"
            >
              <IconifyIcon
                class="text-primary size-4 shrink-0"
                :icon="ROLE_PERMISSION_CHECK_ALL_ICON"
              />
              <span>
                {{
                  mode === 'grant'
                    ? $t('permission.personalPermission.checkAllGrant')
                    : $t('permission.personalPermission.checkAllKeep')
                }}
              </span>
            </span>
          </VbenCheckbox>
        </div>

        <div class="perm-search-wrap shrink-0">
          <Input
            v-model:value="searchText"
            allow-clear
            size="small"
            :placeholder="$t('permission.personalPermission.searchMenuPlaceholder')"
          />
        </div>
      </div>
    </div>

    <div
      v-if="filteredNodes.length === 0"
      class="border-border bg-background rounded-b border border-t-0 py-8"
    >
      <Empty
        :description="
          mode === 'grant'
            ? $t('permission.personalPermission.emptyGrantTree')
            : $t('permission.personalPermission.emptyDenyTree')
        "
      />
    </div>

    <!-- 权限树主体：完全对齐角色权限树（默认全展开、VbenCheckbox、checkbox 首列对齐、三级层次） -->
    <div
      v-else
      class="border-border bg-background rounded-b border border-t-0 pb-2"
    >
      <div
        v-for="topNode in filteredNodes"
        :key="topNode.id"
        class="perm-group"
      >
        <!-- 一级：目录模块 -->
        <div class="perm-catalog">
          <VbenCheckbox
            :disabled="isNodeLocked(topNode)"
            :indeterminate="getNodeCheckState(topNode).indeterminate"
            :model-value="
              getNodeCheckState(topNode).checked ||
              getNodeCheckState(topNode).indeterminate
            "
            @update:model-value="
              onToggleNode(topNode, !getNodeCheckState(topNode).checked)
            "
          >
            <span class="inline-flex min-w-0 items-center gap-1.5">
              <IconifyIcon
                v-if="topNode.icon"
                class="text-primary size-4 shrink-0"
                :icon="topNode.icon"
              />
              <span class="perm-catalog-label truncate">
                {{ resolveNodeTitle(topNode) }}
              </span>
            </span>
          </VbenCheckbox>

          <Tooltip
            v-if="
              mode === 'grant' &&
              isConcreteNode(topNode) &&
              roleSet.has(topNode.id)
            "
            :title="$t('permission.personalPermission.roleOwnedTag')"
          >
            <IconifyIcon
              class="perm-status-icon perm-status-icon--role"
              icon="lucide:shield-check"
            />
          </Tooltip>
          <Tooltip
            v-else-if="
              mode === 'grant' &&
              isConcreteNode(topNode) &&
              selectedSet.has(topNode.id)
            "
            :title="$t('permission.personalPermission.grantedTag')"
          >
            <IconifyIcon
              class="perm-status-icon perm-status-icon--grant"
              icon="lucide:circle-plus"
            />
          </Tooltip>
          <Tooltip
            v-else-if="
              mode === 'deny' &&
              isConcreteNode(topNode) &&
              selectedSet.has(topNode.id)
            "
            :title="$t('permission.personalPermission.deniedTag')"
          >
            <IconifyIcon
              class="perm-status-icon perm-status-icon--deny"
              icon="lucide:circle-minus"
            />
          </Tooltip>
        </div>

        <!-- 子级内容 -->
        <template v-if="topNode.children?.length">
          <!-- 若顶层直接带按钮 -->
          <div
            v-if="splitChildren(topNode).buttons.length > 0"
            class="perm-btn-grid"
          >
            <div
              v-for="btn in splitChildren(topNode).buttons"
              :key="btn.id"
              class="perm-btn-item"
            >
              <VbenCheckbox
                :disabled="isNodeLocked(btn)"
                :model-value="isConcreteChecked(btn.id)"
                @update:model-value="
                  onToggleNode(btn, !isConcreteChecked(btn.id))
                "
              >
                <span
                  class="perm-btn-label"
                  :class="{
                    'perm-label--denied':
                      mode === 'deny' && selectedSet.has(btn.id),
                    'perm-label--granted':
                      mode === 'grant' && selectedSet.has(btn.id),
                  }"
                  :title="resolveNodeTitle(btn)"
                >
                  {{ resolveNodeTitle(btn) }}
                </span>
              </VbenCheckbox>
              <Tooltip
                v-if="mode === 'grant' && roleSet.has(btn.id)"
                :title="$t('permission.personalPermission.roleOwnedTag')"
              >
                <IconifyIcon
                  class="perm-status-icon perm-status-icon--role"
                  icon="lucide:shield-check"
                />
              </Tooltip>
            </div>
          </div>

          <!-- 二级：页面菜单 / 子目录 -->
          <template
            v-for="menuNode in splitChildren(topNode).subMenus"
            :key="menuNode.id"
          >
            <div class="perm-menu">
              <VbenCheckbox
                :disabled="isNodeLocked(menuNode)"
                :indeterminate="getNodeCheckState(menuNode).indeterminate"
                :model-value="
                  getNodeCheckState(menuNode).checked ||
                  getNodeCheckState(menuNode).indeterminate
                "
                @update:model-value="
                  onToggleNode(menuNode, !getNodeCheckState(menuNode).checked)
                "
              >
                <span class="inline-flex min-w-0 items-center gap-1.5">
                  <IconifyIcon
                    v-if="menuNode.icon"
                    class="text-primary size-4 shrink-0"
                    :icon="menuNode.icon"
                  />
                  <span
                    class="perm-menu-label truncate"
                    :class="{
                      'perm-label--denied':
                        mode === 'deny' &&
                        isConcreteNode(menuNode) &&
                        selectedSet.has(menuNode.id),
                      'perm-label--granted':
                        mode === 'grant' &&
                        isConcreteNode(menuNode) &&
                        selectedSet.has(menuNode.id),
                    }"
                  >
                    {{ resolveNodeTitle(menuNode) }}
                  </span>
                </span>
              </VbenCheckbox>

              <Tooltip
                v-if="
                  mode === 'grant' &&
                  isConcreteNode(menuNode) &&
                  roleSet.has(menuNode.id)
                "
                :title="$t('permission.personalPermission.roleOwnedTag')"
              >
                <IconifyIcon
                  class="perm-status-icon perm-status-icon--role"
                  icon="lucide:shield-check"
                />
              </Tooltip>
              <Tooltip
                v-else-if="
                  mode === 'grant' &&
                  isConcreteNode(menuNode) &&
                  selectedSet.has(menuNode.id)
                "
                :title="$t('permission.personalPermission.grantedTag')"
              >
                <IconifyIcon
                  class="perm-status-icon perm-status-icon--grant"
                  icon="lucide:circle-plus"
                />
              </Tooltip>
              <Tooltip
                v-else-if="
                  mode === 'deny' &&
                  isConcreteNode(menuNode) &&
                  selectedSet.has(menuNode.id)
                "
                :title="$t('permission.personalPermission.deniedTag')"
              >
                <IconifyIcon
                  class="perm-status-icon perm-status-icon--deny"
                  icon="lucide:circle-minus"
                />
              </Tooltip>
            </div>

            <!-- 三级：按钮权限（每行 4 列，移动端 3 列，对齐角色权限树） -->
            <div
              v-if="splitChildren(menuNode).buttons.length > 0"
              class="perm-btn-grid"
            >
              <div
                v-for="btn in splitChildren(menuNode).buttons"
                :key="btn.id"
                class="perm-btn-item"
              >
                <VbenCheckbox
                  :disabled="isNodeLocked(btn)"
                  :model-value="isConcreteChecked(btn.id)"
                  @update:model-value="
                    onToggleNode(btn, !isConcreteChecked(btn.id))
                  "
                >
                  <span
                    class="perm-btn-label"
                    :class="{
                      'perm-label--denied':
                        mode === 'deny' && selectedSet.has(btn.id),
                      'perm-label--granted':
                        mode === 'grant' && selectedSet.has(btn.id),
                    }"
                    :title="resolveNodeTitle(btn)"
                  >
                    {{ resolveNodeTitle(btn) }}
                  </span>
                </VbenCheckbox>
                <Tooltip
                  v-if="mode === 'grant' && roleSet.has(btn.id)"
                  :title="$t('permission.personalPermission.roleOwnedTag')"
                >
                  <IconifyIcon
                    class="perm-status-icon perm-status-icon--role"
                    icon="lucide:shield-check"
                  />
                </Tooltip>
              </div>
            </div>

            <!-- 更深层子菜单（如三级菜单） -->
            <template
              v-for="deepNode in splitChildren(menuNode).subMenus"
              :key="deepNode.id"
            >
              <div class="perm-menu">
                <VbenCheckbox
                  :disabled="isNodeLocked(deepNode)"
                  :indeterminate="getNodeCheckState(deepNode).indeterminate"
                  :model-value="
                    getNodeCheckState(deepNode).checked ||
                    getNodeCheckState(deepNode).indeterminate
                  "
                  @update:model-value="
                    onToggleNode(deepNode, !getNodeCheckState(deepNode).checked)
                  "
                >
                  <span class="inline-flex min-w-0 items-center gap-1.5">
                    <IconifyIcon
                      v-if="deepNode.icon"
                      class="text-primary size-4 shrink-0"
                      :icon="deepNode.icon"
                    />
                    <span
                      class="perm-menu-label truncate"
                      :class="{
                        'perm-label--denied':
                          mode === 'deny' &&
                          isConcreteNode(deepNode) &&
                          selectedSet.has(deepNode.id),
                        'perm-label--granted':
                          mode === 'grant' &&
                          isConcreteNode(deepNode) &&
                          selectedSet.has(deepNode.id),
                      }"
                    >
                      {{ resolveNodeTitle(deepNode) }}
                    </span>
                  </span>
                </VbenCheckbox>

                <Tooltip
                  v-if="
                    mode === 'grant' &&
                    isConcreteNode(deepNode) &&
                    roleSet.has(deepNode.id)
                  "
                  :title="$t('permission.personalPermission.roleOwnedTag')"
                >
                  <IconifyIcon
                    class="perm-status-icon perm-status-icon--role"
                    icon="lucide:shield-check"
                  />
                </Tooltip>
                <Tooltip
                  v-else-if="
                    mode === 'grant' &&
                    isConcreteNode(deepNode) &&
                    selectedSet.has(deepNode.id)
                  "
                  :title="$t('permission.personalPermission.grantedTag')"
                >
                  <IconifyIcon
                    class="perm-status-icon perm-status-icon--grant"
                    icon="lucide:circle-plus"
                  />
                </Tooltip>
                <Tooltip
                  v-else-if="
                    mode === 'deny' &&
                    isConcreteNode(deepNode) &&
                    selectedSet.has(deepNode.id)
                  "
                  :title="$t('permission.personalPermission.deniedTag')"
                >
                  <IconifyIcon
                    class="perm-status-icon perm-status-icon--deny"
                    icon="lucide:circle-minus"
                  />
                </Tooltip>
              </div>

              <div
                v-if="splitChildren(deepNode).buttons.length > 0"
                class="perm-btn-grid"
              >
                <div
                  v-for="deepBtn in splitChildren(deepNode).buttons"
                  :key="deepBtn.id"
                  class="perm-btn-item"
                >
                  <VbenCheckbox
                    :disabled="isNodeLocked(deepBtn)"
                    :model-value="isConcreteChecked(deepBtn.id)"
                    @update:model-value="
                      onToggleNode(deepBtn, !isConcreteChecked(deepBtn.id))
                    "
                  >
                    <span
                      class="perm-btn-label"
                      :class="{
                        'perm-label--denied':
                          mode === 'deny' && selectedSet.has(deepBtn.id),
                        'perm-label--granted':
                          mode === 'grant' && selectedSet.has(deepBtn.id),
                      }"
                      :title="resolveNodeTitle(deepBtn)"
                    >
                      {{ resolveNodeTitle(deepBtn) }}
                    </span>
                  </VbenCheckbox>
                  <Tooltip
                    v-if="mode === 'grant' && roleSet.has(deepBtn.id)"
                    :title="$t('permission.personalPermission.roleOwnedTag')"
                  >
                    <IconifyIcon
                      class="perm-status-icon perm-status-icon--role"
                      icon="lucide:shield-check"
                    />
                  </Tooltip>
                </div>
              </div>
            </template>
          </template>
        </template>
      </div>
    </div>
  </div>
</template>

<style scoped>
/** 与角色权限树（role/modules/form.vue）保持完全一致的排版节奏、复选框与层次 */
.personal-perm-tree {
  --perm-tree-pl: 1rem;
}

/* 统一 VbenCheckbox 内部布局，使复选框与图标/文字间距与角色权限树一致 */
.personal-perm-tree :deep(.flex.items-center > label) {
  display: inline-flex;
  min-width: 0;
  align-items: center;
  margin-left: 0.375rem;
}

.personal-perm-tree :deep(.flex.items-center:has(button[disabled]) > label) {
  cursor: not-allowed;
}

.personal-perm-tree :deep(button[role='checkbox']) {
  flex-shrink: 0;
}

/* 角色已有（锁定）或只读态复选框：对齐角色权限树只读样式 */
.personal-perm-tree
  :deep(button[role='checkbox'][data-state='checked'][data-disabled]) {
  border-color: hsl(var(--border));
  background: hsl(var(--muted));
  color: hsl(var(--muted-foreground));
  opacity: 0.9;
}

.perm-sticky-header {
  position: sticky;
  top: -1rem;
  z-index: 20;
  margin-inline: -1rem;
  padding-inline: 1rem;
  padding-top: 0.25rem;
}

.perm-toolbar {
  padding: 0.375rem 0.75rem 0.375rem var(--perm-tree-pl);
}

.perm-search-wrap {
  width: 210px;
  max-width: 50%;
}

/* 一级：目录模块 */
.perm-group + .perm-group .perm-catalog {
  margin-top: 0.75rem;
}

.perm-catalog {
  position: relative;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 0.75rem 0.5rem var(--perm-tree-pl);
  background: hsl(var(--muted) / 0.45);
}

.perm-catalog::before {
  position: absolute;
  top: 0;
  bottom: 0;
  left: 0;
  width: 3px;
  background: hsl(var(--primary));
  content: '';
}

.perm-catalog-label {
  font-size: 0.9375rem;
  font-weight: 600;
  line-height: 1.375rem;
  color: hsl(var(--foreground));
}

/* 二级：页面菜单 */
.perm-menu {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
  margin-top: 0.375rem;
  padding: 0.375rem 0.75rem 0.25rem var(--perm-tree-pl);
}

.perm-menu-label {
  font-size: 0.8125rem;
  font-weight: 400;
  line-height: 1.125rem;
  color: hsl(var(--foreground) / 0.78);
}

/* 三级：按钮权限，桌面每行 4 列，移动端每行 3 列 */
.perm-btn-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  padding: 0.125rem 0.5rem 0.25rem var(--perm-tree-pl);
}

@media (max-width: 767px) {
  .perm-btn-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    padding-inline: 0.5rem 0.375rem;
  }
}

.perm-btn-item {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 0.25rem;
  padding: 0.25rem 0.5rem 0.25rem 0;
}

.perm-btn-item > .flex.items-center {
  min-width: 0;
  overflow: hidden;
}

.perm-btn-item :deep(.flex.items-center > label) {
  overflow: hidden;
}

.perm-btn-label {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 0.8125rem;
  font-weight: 400;
  line-height: 1.125rem;
  color: hsl(var(--foreground) / 0.78);
}

/* 追加 / 收回状态文案 */
.perm-label--granted {
  font-weight: 400;
  color: hsl(var(--warning, 38 92% 50%));
}

.perm-label--denied {
  color: hsl(var(--muted-foreground));
  text-decoration: line-through;
}

/* 轻量行内状态图标（悬停显示对应含义） */
.perm-status-icon {
  flex-shrink: 0;
  width: 0.875rem;
  height: 0.875rem;
  cursor: help;
}

.perm-status-icon--role {
  color: hsl(var(--muted-foreground) / 0.8);
}

.perm-status-icon--grant {
  color: rgb(217 119 6);
}

.perm-status-icon--deny {
  color: hsl(var(--destructive));
}

.personal-perm-tree--readonly {
  color: hsl(var(--muted-foreground));
}
</style>
