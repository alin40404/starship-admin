<script lang="ts" setup>
import type { PersonalPermissionMenuNode } from '#/features/system/api/personal-permission';

import { computed, ref, watch } from 'vue';

import { ChevronRight, IconifyIcon } from '@vben/icons';
import { $t, i18n } from '@vben/locales';

import { Checkbox, Empty, Input, Tag } from 'ant-design-vue';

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
const collapsedIds = ref<Set<number>>(new Set());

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

/** 所有目录/可折叠节点 ID */
const allCatalogIds = computed<number[]>(() => {
  const ids: number[] = [];
  const walk = (list: PersonalPermissionMenuNode[]) => {
    for (const item of list) {
      if (item.type === MENU_TYPE_CATALOG && item.children?.length) {
        ids.push(item.id);
      }
      if (item.children?.length) {
        walk(item.children);
      }
    }
  };
  walk(effectiveNodes.value);
  return ids;
});

const isAllExpanded = computed(
  () =>
    allCatalogIds.value.length > 0 &&
    allCatalogIds.value.every((id) => !collapsedIds.value.has(id)),
);

function toggleExpandAll() {
  if (isAllExpanded.value) {
    collapsedIds.value = new Set(allCatalogIds.value);
  } else {
    collapsedIds.value = new Set();
  }
}

function toggleCatalogCollapse(id: number) {
  const next = new Set(collapsedIds.value);
  if (next.has(id)) {
    next.delete(id);
  } else {
    next.add(id);
  }
  collapsedIds.value = next;
}

function isCollapsed(id: number): boolean {
  return collapsedIds.value.has(id);
}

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

/** 切换模式或树变更时重置折叠状态 */
watch(
  () => props.nodes,
  () => {
    collapsedIds.value = new Set();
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
  <div class="personal-perm-tree w-full">
    <div
      class="border-border bg-muted/30 mb-3 flex flex-wrap items-center justify-between gap-2 rounded-md border px-3 py-2"
    >
      <div class="flex flex-wrap items-center gap-4">
        <Checkbox
          :checked="checkAllState.checked"
          :disabled="checkAllState.disabled"
          :indeterminate="checkAllState.indeterminate"
          @change="(e) => onToggleCheckAll(Boolean(e.target.checked))"
        >
          <span class="font-medium">
            {{
              mode === 'grant'
                ? $t('permission.personalPermission.checkAllGrant')
                : $t('permission.personalPermission.checkAllKeep')
            }}
          </span>
        </Checkbox>
        <button
          v-if="allCatalogIds.length > 0"
          class="text-primary hover:text-primary/80 cursor-pointer text-xs transition"
          type="button"
          @click="toggleExpandAll"
        >
          {{
            isAllExpanded
              ? $t('permission.personalPermission.collapseAll')
              : $t('permission.personalPermission.expandAll')
          }}
        </button>
      </div>
      <Input
        v-model:value="searchText"
        allow-clear
        class="w-full sm:w-56"
        size="small"
        :placeholder="$t('permission.personalPermission.searchMenuPlaceholder')"
      />
    </div>

    <div
      v-if="filteredNodes.length === 0"
      class="border-border rounded-md border py-8"
    >
      <Empty
        :description="
          mode === 'grant'
            ? $t('permission.personalPermission.emptyGrantTree')
            : $t('permission.personalPermission.emptyDenyTree')
        "
      />
    </div>

    <div
      v-else
      class="border-border divide-border max-h-[54vh] divide-y overflow-y-auto rounded-md border"
    >
      <div
        v-for="topNode in filteredNodes"
        :key="topNode.id"
        class="perm-group"
      >
        <!-- 一级：目录（或顶层菜单） -->
        <div
          class="perm-catalog flex items-center justify-between gap-2 px-3 py-2"
        >
          <div class="flex min-w-0 flex-1 items-center gap-2">
            <button
              v-if="topNode.type === MENU_TYPE_CATALOG && topNode.children?.length"
              class="text-muted-foreground hover:text-foreground flex size-5 shrink-0 cursor-pointer items-center justify-center rounded transition"
              type="button"
              @click="toggleCatalogCollapse(topNode.id)"
            >
              <ChevronRight
                class="size-4 transition-transform"
                :class="{ 'rotate-90': !isCollapsed(topNode.id) }"
              />
            </button>
            <Checkbox
              :checked="getNodeCheckState(topNode).checked"
              :disabled="isNodeLocked(topNode)"
              :indeterminate="getNodeCheckState(topNode).indeterminate"
              @change="
                (e) => onToggleNode(topNode, Boolean(e.target.checked))
              "
            >
              <span class="inline-flex items-center gap-1.5 font-semibold">
                <IconifyIcon
                  v-if="topNode.icon"
                  class="text-primary size-4 shrink-0"
                  :icon="topNode.icon"
                />
                <span>{{ resolveNodeTitle(topNode) }}</span>
              </span>
            </Checkbox>
            <Tag
              v-if="
                mode === 'grant' &&
                isConcreteNode(topNode) &&
                roleSet.has(topNode.id)
              "
              class="perm-mini-tag"
              color="default"
            >
              {{ $t('permission.personalPermission.roleOwnedTag') }}
            </Tag>
            <Tag
              v-else-if="
                mode === 'grant' &&
                isConcreteNode(topNode) &&
                selectedSet.has(topNode.id)
              "
              class="perm-mini-tag"
              color="warning"
            >
              {{ $t('permission.personalPermission.grantedTag') }}
            </Tag>
            <Tag
              v-else-if="
                mode === 'deny' &&
                isConcreteNode(topNode) &&
                selectedSet.has(topNode.id)
              "
              class="perm-mini-tag"
              color="error"
            >
              {{ $t('permission.personalPermission.deniedTag') }}
            </Tag>
          </div>
        </div>

        <!-- 子级内容 -->
        <div
          v-if="topNode.children?.length && !isCollapsed(topNode.id)"
          class="bg-background px-3 py-2"
        >
          <!-- 若顶层直接带按钮 -->
          <div
            v-if="splitChildren(topNode).buttons.length > 0"
            class="mb-2 grid grid-cols-2 gap-x-3 gap-y-1.5 pl-6 sm:grid-cols-4"
          >
            <div
              v-for="btn in splitChildren(topNode).buttons"
              :key="btn.id"
              class="flex min-w-0 items-center gap-1"
            >
              <Checkbox
                :checked="isConcreteChecked(btn.id)"
                :disabled="isNodeLocked(btn)"
                @change="(e) => onToggleNode(btn, Boolean(e.target.checked))"
              >
                <span
                  class="perm-btn-label truncate"
                  :class="{
                    'text-muted-foreground line-through':
                      mode === 'deny' && selectedSet.has(btn.id),
                    'text-warning font-medium':
                      mode === 'grant' && selectedSet.has(btn.id),
                  }"
                  :title="resolveNodeTitle(btn)"
                >
                  {{ resolveNodeTitle(btn) }}
                </span>
              </Checkbox>
              <Tag
                v-if="mode === 'grant' && roleSet.has(btn.id)"
                class="perm-mini-tag"
                color="default"
              >
                {{ $t('permission.personalPermission.roleOwnedTag') }}
              </Tag>
            </div>
          </div>

          <!-- 二级：页面菜单 / 子目录 -->
          <div
            v-for="menuNode in splitChildren(topNode).subMenus"
            :key="menuNode.id"
            class="perm-menu-block py-1.5"
          >
            <div class="flex flex-wrap items-center gap-1.5 pl-4">
              <Checkbox
                :checked="getNodeCheckState(menuNode).checked"
                :disabled="isNodeLocked(menuNode)"
                :indeterminate="getNodeCheckState(menuNode).indeterminate"
                @change="
                  (e) => onToggleNode(menuNode, Boolean(e.target.checked))
                "
              >
                <span
                  class="inline-flex items-center gap-1.5"
                  :class="{
                    'text-muted-foreground line-through':
                      mode === 'deny' &&
                      isConcreteNode(menuNode) &&
                      selectedSet.has(menuNode.id),
                    'text-warning font-medium':
                      mode === 'grant' &&
                      isConcreteNode(menuNode) &&
                      selectedSet.has(menuNode.id),
                  }"
                >
                  <IconifyIcon
                    v-if="menuNode.icon"
                    class="text-primary/80 size-4 shrink-0"
                    :icon="menuNode.icon"
                  />
                  <span>{{ resolveNodeTitle(menuNode) }}</span>
                </span>
              </Checkbox>
              <Tag
                v-if="
                  mode === 'grant' &&
                  isConcreteNode(menuNode) &&
                  roleSet.has(menuNode.id)
                "
                class="perm-mini-tag"
                color="default"
              >
                {{ $t('permission.personalPermission.roleOwnedTag') }}
              </Tag>
              <Tag
                v-else-if="
                  mode === 'grant' &&
                  isConcreteNode(menuNode) &&
                  selectedSet.has(menuNode.id)
                "
                class="perm-mini-tag"
                color="warning"
              >
                {{ $t('permission.personalPermission.grantedTag') }}
              </Tag>
              <Tag
                v-else-if="
                  mode === 'deny' &&
                  isConcreteNode(menuNode) &&
                  selectedSet.has(menuNode.id)
                "
                class="perm-mini-tag"
                color="error"
              >
                {{ $t('permission.personalPermission.deniedTag') }}
              </Tag>
            </div>

            <!-- 三级：按钮权限（每行 4 列，移动端 2 列） -->
            <div
              v-if="splitChildren(menuNode).buttons.length > 0"
              class="mt-1.5 grid grid-cols-2 gap-x-3 gap-y-1.5 pl-10 sm:grid-cols-4"
            >
              <div
                v-for="btn in splitChildren(menuNode).buttons"
                :key="btn.id"
                class="flex min-w-0 items-center gap-1"
              >
                <Checkbox
                  :checked="isConcreteChecked(btn.id)"
                  :disabled="isNodeLocked(btn)"
                  @change="(e) => onToggleNode(btn, Boolean(e.target.checked))"
                >
                  <span
                    class="perm-btn-label truncate"
                    :class="{
                      'text-muted-foreground line-through':
                        mode === 'deny' && selectedSet.has(btn.id),
                      'text-warning font-medium':
                        mode === 'grant' && selectedSet.has(btn.id),
                    }"
                    :title="resolveNodeTitle(btn)"
                  >
                    {{ resolveNodeTitle(btn) }}
                  </span>
                </Checkbox>
                <Tag
                  v-if="mode === 'grant' && roleSet.has(btn.id)"
                  class="perm-mini-tag"
                  color="default"
                >
                  {{ $t('permission.personalPermission.roleOwnedTag') }}
                </Tag>
              </div>
            </div>

            <!-- 若存在更深层子菜单（如三级菜单） -->
            <div
              v-for="deepNode in splitChildren(menuNode).subMenus"
              :key="deepNode.id"
              class="mt-1.5 pl-8"
            >
              <div class="flex flex-wrap items-center gap-1.5">
                <Checkbox
                  :checked="getNodeCheckState(deepNode).checked"
                  :disabled="isNodeLocked(deepNode)"
                  :indeterminate="getNodeCheckState(deepNode).indeterminate"
                  @change="
                    (e) => onToggleNode(deepNode, Boolean(e.target.checked))
                  "
                >
                  <span
                    :class="{
                      'text-muted-foreground line-through':
                        mode === 'deny' &&
                        isConcreteNode(deepNode) &&
                        selectedSet.has(deepNode.id),
                      'text-warning font-medium':
                        mode === 'grant' &&
                        isConcreteNode(deepNode) &&
                        selectedSet.has(deepNode.id),
                    }"
                  >
                    {{ resolveNodeTitle(deepNode) }}
                  </span>
                </Checkbox>
                <Tag
                  v-if="
                    mode === 'grant' &&
                    isConcreteNode(deepNode) &&
                    roleSet.has(deepNode.id)
                  "
                  class="perm-mini-tag"
                  color="default"
                >
                  {{ $t('permission.personalPermission.roleOwnedTag') }}
                </Tag>
              </div>
              <div
                v-if="splitChildren(deepNode).buttons.length > 0"
                class="mt-1 grid grid-cols-2 gap-x-3 gap-y-1.5 pl-6 sm:grid-cols-4"
              >
                <div
                  v-for="deepBtn in splitChildren(deepNode).buttons"
                  :key="deepBtn.id"
                  class="flex min-w-0 items-center gap-1"
                >
                  <Checkbox
                    :checked="isConcreteChecked(deepBtn.id)"
                    :disabled="isNodeLocked(deepBtn)"
                    @change="
                      (e) => onToggleNode(deepBtn, Boolean(e.target.checked))
                    "
                  >
                    <span
                      class="perm-btn-label truncate"
                      :class="{
                        'text-muted-foreground line-through':
                          mode === 'deny' && selectedSet.has(deepBtn.id),
                        'text-warning font-medium':
                          mode === 'grant' && selectedSet.has(deepBtn.id),
                      }"
                    >
                      {{ resolveNodeTitle(deepBtn) }}
                    </span>
                  </Checkbox>
                  <Tag
                    v-if="mode === 'grant' && roleSet.has(deepBtn.id)"
                    class="perm-mini-tag"
                    color="default"
                  >
                    {{ $t('permission.personalPermission.roleOwnedTag') }}
                  </Tag>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.perm-catalog {
  position: relative;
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

.perm-menu-block + .perm-menu-block {
  border-top: 1px dashed hsl(var(--border) / 0.65);
}

.perm-btn-label {
  font-size: var(--admin-font-control);
}

.perm-mini-tag {
  margin-inline-end: 0;
  padding-inline: 0.375rem;
  font-size: var(--admin-font-search-xs);
  line-height: 1.25;
}
</style>
