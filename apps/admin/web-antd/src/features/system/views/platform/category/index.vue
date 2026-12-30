<script lang="ts" setup>
import type { OnActionClickParams, VxeTableGridOptions } from '#/adapter/vxe-table';
import type { CategoryTreeNode, CategoryTypeOption } from '#/features/system/api/category';

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { useAccess } from '@vben/access';
import { Page } from '@vben/common-ui';
import { IconifyIcon, Plus } from '@vben/icons';

import { $t } from '@vben/locales';
import { preferences } from '@vben/preferences';

import { Button, message, Modal } from 'ant-design-vue';

import { useVbenVxeGrid } from '#/adapter/vxe-table';
import { resolveI18nText } from '#/composables/use-active-languages';
import {
  batchDeleteCategories,
  batchUpdateCategoryStatus,
  deleteCategory,
  fetchCategoryTree,
  fetchCategoryOptionsTypes,
  updateCategorySort,
  updateCategoryStatus,
} from '#/features/system/api/category';
import { CATEGORY_PERMISSIONS } from '#/features/system/constants/category-permissions';
import { filterRowsForStatusChange, formatBatchActionLabel } from '#/utils/batch-status';

import {
  DICT_TYPE_CODE,
  mapDictItemOptions,
  resolveDictIconColor,
  resolveDictTagColor,
} from '#/features/system/views/platform/dict/i18n';

import { useColumns, useGridFormSchema } from './data';
import CategoryForm from './modules/form.vue';

type CategoryFormExpose = {
  open: (
    data?: CategoryTreeNode | { parent_id?: number; type?: string },
  ) => void;
};

const ALL_TYPE_KEY = '__all__';

const { hasAccessByCodes } = useAccess();

const categoryAccess = {
  can: (code: string) => hasAccessByCodes([code]),
};

const activeType = ref(ALL_TYPE_KEY);
const typeOptions = ref<CategoryTypeOption[]>([]);
const selectedRows = ref<CategoryTreeNode[]>([]);

const normalTargetRows = computed(() =>
  filterRowsForStatusChange(selectedRows.value, 'normal'),
);
const hiddenTargetRows = computed(() =>
  filterRowsForStatusChange(selectedRows.value, 'hidden'),
);

const typeTagOptions = computed(() =>
  mapDictItemOptions(DICT_TYPE_CODE.categoryType, typeOptions.value).map(
    (item, index) => ({
      ...item,
      color: resolveDictTagColor(item.color, index),
    }),
  ),
);

const categoryFormRef = ref<CategoryFormExpose>();

function resolveTypeFilter() {
  if (activeType.value === ALL_TYPE_KEY) {
    return undefined;
  }
  return activeType.value;
}

const CATEGORY_CACHE_TTL = 30_000;
const categoryCache = new Map<
  string,
  { data: CategoryTreeNode[]; fetchedAt: number }
>();
let activeAbortController: AbortController | null = null;
let activeQuerySeq = 0;
let pendingTypeRaf: null | number = null;
let pendingTypeTimer: null | number = null;
let lastTypeColumnVisible = true;
let lastRenderedTree: CategoryTreeNode[] = [];

function getCategoryCacheKey(typeKey: string) {
  return `${preferences.app.locale}::${typeKey}`;
}

function readCategoryCache(key: string): CategoryTreeNode[] | null {
  const entry = categoryCache.get(key);
  if (!entry) {
    return null;
  }
  if (Date.now() - entry.fetchedAt > CATEGORY_CACHE_TTL) {
    categoryCache.delete(key);
    return null;
  }
  return entry.data;
}

function clearCategoryCache() {
  categoryCache.clear();
}

function cancelPendingCategoryQuery() {
  if (pendingTypeRaf !== null) {
    cancelAnimationFrame(pendingTypeRaf);
    pendingTypeRaf = null;
  }
  if (pendingTypeTimer !== null) {
    window.clearTimeout(pendingTypeTimer);
    pendingTypeTimer = null;
  }
  if (activeAbortController) {
    activeAbortController.abort();
    activeAbortController = null;
  }
}

function scheduleAfterPaint(task: () => void) {
  pendingTypeRaf = requestAnimationFrame(() => {
    pendingTypeRaf = null;
    pendingTypeTimer = window.setTimeout(() => {
      pendingTypeTimer = null;
      task();
    }, 0);
  });
}

function syncTypeColumnVisibility() {
  const shouldShow = activeType.value === ALL_TYPE_KEY;
  if (shouldShow === lastTypeColumnVisible) {
    return;
  }
  lastTypeColumnVisible = shouldShow;
  const grid = gridApi?.grid;
  if (!grid) {
    return;
  }
  if (shouldShow) {
    void grid.showColumn?.('type');
  } else {
    void grid.hideColumn?.('type');
  }
}

watch(
  () => preferences.app.locale,
  () => {
    clearCategoryCache();
  },
);

function syncGridColumns() {
  lastTypeColumnVisible = activeType.value === ALL_TYPE_KEY;
  gridApi.setGridOptions({
    columns: useColumns(
      onActionClick,
      onCategoryStatusToggle,
      categoryAccess,
      {
        showTypeColumn: lastTypeColumnVisible,
        typeTagOptions: typeTagOptions.value.map(({ color, label, value }) => ({
          color,
          label,
          value,
        })),
      },
    ),
  } as VxeTableGridOptions<CategoryTreeNode>);
}

function syncSelection() {
  const records = gridApi?.grid?.getCheckboxRecords?.() ?? [];
  selectedRows.value = records as CategoryTreeNode[];
}

function clearSelection() {
  gridApi?.grid?.clearCheckboxRow?.();
  selectedRows.value = [];
}

function onRefresh() {
  gridApi.query();
}

function onAfterMutate() {
  clearCategoryCache();
  onRefresh();
}

function onTypeChange(value: string) {
  if (activeType.value === value) {
    return;
  }
  activeType.value = value;
  if (selectedRows.value.length > 0) {
    clearSelection();
  }
  cancelPendingCategoryQuery();
  scheduleAfterPaint(() => {
    const formValues = gridApi?.formApi?.form?.values as
      | Record<string, any>
      | undefined;
    const cached = !formValues?.search
      ? readCategoryCache(getCategoryCacheKey(activeType.value))
      : null;

    if (cached) {
      syncTypeColumnVisibility();
      void gridApi.query();
      return;
    }
    void gridApi.grid?.loadData?.([]);
    syncTypeColumnVisibility();
    void gridApi.query();
  });
}

function onCreate() {
  categoryFormRef.value?.open({
    parent_id: 0,
    type:
      activeType.value === ALL_TYPE_KEY
        ? typeOptions.value[0]?.value
        : activeType.value,
  });
}

function onAppend(row: CategoryTreeNode) {
  categoryFormRef.value?.open({
    parent_id: row.id,
    type: row.type,
  });
}

function onEdit(row: CategoryTreeNode) {
  categoryFormRef.value?.open(row);
}

function onActionClick({ code, row }: OnActionClickParams<CategoryTreeNode>) {
  if (code === 'append') onAppend(row);
  else if (code === 'edit') onEdit(row);
  else if (code === 'delete') onDelete(row);
}

async function onCategoryStatusToggle(
  nextStatus: CategoryTreeNode['status'],
  row: CategoryTreeNode,
) {
  return new Promise<boolean>((resolve) => {
    const label =
      nextStatus === 'normal'
        ? $t('system.shared.status.normal')
        : $t('system.shared.status.hidden');
    Modal.confirm({
      content: $t('platform.category.toggleStatusConfirm', [
        resolveI18nText(row.i18n?.name, row.display_name || row.name),
        label,
      ]),
      okText: $t('common.confirm'),
      cancelText: $t('common.cancel'),
      title: $t('system.shared.toggleStatusTitle'),
      async onOk() {
        try {
          await updateCategoryStatus(row.id, nextStatus);
          clearCategoryCache();
          message.success($t('crud.statusUpdated'));
          onRefresh();
          resolve(true);
        } catch {
          resolve(false);
        }
      },
      onCancel() {
        resolve(false);
      },
    });
  });
}

async function onDelete(row: CategoryTreeNode) {
  await deleteCategory(row.id);
  clearCategoryCache();
  message.success($t('crud.deleted'));
  clearSelection();
  onRefresh();
}

function onBatchDelete() {
  const ids = selectedRows.value.map((row) => row.id);
  if (ids.length === 0) return;
  Modal.confirm({
    content: $t('platform.category.batchDeleteConfirm', [ids.length]),
    okText: $t('common.delete'),
    okType: 'danger',
    cancelText: $t('common.cancel'),
    title: $t('system.shared.batchDelete'),
    async onOk() {
      const result = await batchDeleteCategories(ids);
      clearCategoryCache();
      if (result.skipped > 0) {
        message.warning(
          $t('platform.category.batchDeletePartial', [
            result.deleted,
            result.skipped,
          ]),
        );
      } else {
        message.success($t('crud.batchDeleted'));
      }
      clearSelection();
      onRefresh();
    },
  });
}

function onBatchUpdateStatus(status: CategoryTreeNode['status']) {
  const targets = filterRowsForStatusChange(selectedRows.value, status);
  const ids = targets.map((row) => row.id);
  if (ids.length === 0) return;
  const label =
    status === 'normal'
      ? $t('system.shared.status.normal')
      : $t('system.shared.status.hidden');
  Modal.confirm({
    content: $t('platform.category.batchStatusConfirmCategory', [
      ids.length,
      label,
    ]),
    okText: $t('common.confirm'),
    cancelText: $t('common.cancel'),
    title: $t('system.shared.batchSet', [label]),
    async onOk() {
      await batchUpdateCategoryStatus(ids, status);
      clearCategoryCache();
      message.success($t('system.shared.batchSetDone', [label]));
      clearSelection();
      onRefresh();
    },
  });
}

async function loadTypeOptions() {
  typeOptions.value = await fetchCategoryOptionsTypes();
  syncGridColumns();
}

onMounted(() => {
  loadTypeOptions();
});

onBeforeUnmount(() => {
  cancelPendingCategoryQuery();
});

const [Grid, gridApi] = useVbenVxeGrid<CategoryTreeNode>({
  formOptions: {
    commonConfig: { componentProps: { class: 'w-full' } },
    schema: useGridFormSchema(),
    submitOnChange: true,
  },
  gridEvents: {
    checkboxAll: syncSelection,
    checkboxChange: syncSelection,
    async editClosed({
      column,
      row,
    }: {
      column: { field: string };
      row: CategoryTreeNode;
    }) {
      if (column.field !== 'sort') {
        return;
      }
      const grid = gridApi.grid;
      if (!grid?.isUpdateByRow?.(row)) {
        return;
      }

      const sort = Number(row.sort);
      if (!Number.isFinite(sort) || sort < 0 || !Number.isInteger(sort)) {
        message.warning($t('platform.category.sortInvalid'));
        await gridApi.reload();
        return;
      }

      gridApi.setLoading(true);
      try {
        await updateCategorySort(row.id, sort);
        clearCategoryCache();
        message.success($t('platform.category.sortUpdated'));
        onRefresh();
      } catch {
        await gridApi.reload();
      } finally {
        gridApi.setLoading(false);
      }
    },
  },
  gridOptions: {
    checkboxConfig: { highlight: true },
    columns: useColumns(
      onActionClick,
      onCategoryStatusToggle,
      categoryAccess,
      { typeTagOptions: [] },
    ),
    editConfig: {
      beforeEditMethod({ column }) {
        return (
          column.field === 'sort' &&
          categoryAccess.can(CATEGORY_PERMISSIONS.SORT)
        );
      },
      mode: 'cell',
      trigger: 'dblclick',
    },
    height: 'auto',
    keepSource: true,
    pagerConfig: { enabled: false },
    proxyConfig: {
      ajax: {
        query: async (_ctx, formValues) => {
          const search = formValues?.search || undefined;
          const cacheable = !search;
          const cacheKey = getCategoryCacheKey(activeType.value);

          if (cacheable) {
            const cached = readCategoryCache(cacheKey);
            if (cached) {
              lastRenderedTree = cached;
              syncTypeColumnVisibility();
              return cached;
            }
          }

          if (activeAbortController) {
            activeAbortController.abort();
          }
          const controller = new AbortController();
          activeAbortController = controller;
          const seq = ++activeQuerySeq;

          try {
            const result = await fetchCategoryTree(
              {
                search,
                type: resolveTypeFilter(),
              },
              { signal: controller.signal },
            );
            if (seq !== activeQuerySeq || controller.signal.aborted) {
              return lastRenderedTree;
            }
            if (cacheable) {
              categoryCache.set(cacheKey, {
                data: result,
                fetchedAt: Date.now(),
              });
            }
            lastRenderedTree = result;
            syncTypeColumnVisibility();
            return result;
          } catch (error) {
            if (seq !== activeQuerySeq || controller.signal.aborted) {
              return lastRenderedTree;
            }
            throw error;
          } finally {
            if (activeAbortController === controller) {
              activeAbortController = null;
            }
          }
        },
      },
    },
    rowConfig: { keyField: 'id' },
    toolbarConfig: {
      custom: true,
      refresh: true,
      refreshOptions: {
        queryMethod: async () => {
          clearCategoryCache();
          await gridApi.query();
        },
      },
      search: true,
      zoom: true,
    },
    treeConfig: {
      childrenField: 'children',
      expandAll: true,
      rowField: 'id',
      transform: false,
    },
  } as VxeTableGridOptions<CategoryTreeNode>,
});
</script>

<template>
  <Page auto-content-height>
    <CategoryForm ref="categoryFormRef" @success="onAfterMutate" />
    <div
      class="bg-card flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-border md:min-h-[520px] md:flex-row"
    >
      <aside
        class="category-type-panel flex shrink-0 flex-col overflow-hidden border-b border-border md:w-[168px] md:border-b-0 md:border-r"
      >
        <div class="category-type-header">
          {{ $t('platform.category.typeHeader') }}
        </div>
        <div class="category-type-tabs">
          <button
            class="category-type-item"
            :class="{ 'is-active': activeType === ALL_TYPE_KEY }"
            type="button"
            @click="onTypeChange(ALL_TYPE_KEY)"
          >
            <IconifyIcon
              class="category-type-item__icon"
              icon="lucide:layout-grid"
              :style="{ color: 'hsl(var(--primary))' }"
            />
            <span class="category-type-item__label">
              {{ $t('system.shared.all') }}
            </span>
          </button>
          <button
            v-for="(item, index) in typeTagOptions"
            :key="item.value"
            class="category-type-item"
            :class="{ 'is-active': activeType === item.value }"
            type="button"
            @click="onTypeChange(item.value)"
          >
            <IconifyIcon
              class="category-type-item__icon"
              :icon="item.icon?.trim() || 'lucide:folder'"
              :style="{ color: resolveDictIconColor(item.color, index) }"
            />
            <span class="category-type-item__label">
              {{ item.label }}
            </span>
          </button>
        </div>
      </aside>

      <main class="flex min-h-0 flex-1 flex-col overflow-hidden">
        <div class="min-h-0 flex-1">
          <Grid>
            <template #toolbar-actions>
              <div class="flex flex-wrap items-center gap-3">
                <div v-if="selectedRows.length > 0" class="vxe-grid-batch-toolbar">
                  <Button
                    v-if="categoryAccess.can(CATEGORY_PERMISSIONS.BATCH_DELETE)"
                    danger
                    @click="onBatchDelete"
                  >
                    {{ $t('system.shared.batchDeleteWithCount', [selectedRows.length]) }}
                  </Button>
                  <Button
                    v-if="categoryAccess.can(CATEGORY_PERMISSIONS.BATCH_STATUS)"
                    class="batch-btn-enable ml-2"
                    :disabled="normalTargetRows.length === 0"
                    @click="onBatchUpdateStatus('normal')"
                  >
                    {{ formatBatchActionLabel('system.shared.batchNormal', 'system.shared.batchNormalWithCount', normalTargetRows.length) }}
                  </Button>
                  <Button
                    v-if="categoryAccess.can(CATEGORY_PERMISSIONS.BATCH_STATUS)"
                    class="batch-btn-disable ml-2"
                    :disabled="hiddenTargetRows.length === 0"
                    @click="onBatchUpdateStatus('hidden')"
                  >
                    {{ formatBatchActionLabel('system.shared.batchHidden', 'system.shared.batchHiddenWithCount', hiddenTargetRows.length) }}
                  </Button>
                  <Button class="ml-2" type="link" @click="clearSelection">
                    {{ $t('system.shared.clearSelection') }}
                  </Button>
                </div>
                <Button
                  v-else-if="categoryAccess.can(CATEGORY_PERMISSIONS.CREATE)"
                  type="primary"
                  @click="onCreate"
                >
                  <Plus class="size-4" />
                  {{ $t('platform.category.createCategory') }}
                </Button>
              </div>
            </template>
          </Grid>
        </div>
      </main>
    </div>
  </Page>
</template>

<style scoped>
.category-type-header {
  display: flex;
  height: 44px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  border-bottom: 1px solid hsl(var(--border));
  background-color: hsl(var(--accent));
  padding: 0 12px;
  font-size: 14px;
  font-weight: 500;
  color: hsl(var(--foreground));
}

.category-type-tabs {
  display: flex;
  flex: 1;
  flex-direction: row;
  gap: 8px;
  overflow-x: auto;
  overscroll-behavior-x: contain;
  padding: 8px;
  -webkit-overflow-scrolling: touch;
  scroll-snap-type: x proximity;
  scrollbar-width: thin;
}

.category-type-tabs::-webkit-scrollbar {
  height: 4px;
}

.category-type-tabs::-webkit-scrollbar-thumb {
  border-radius: 9999px;
  background-color: hsl(var(--border));
}

.category-type-item {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
  scroll-snap-align: start;
  border: 1px solid hsl(var(--border));
  border-radius: var(--radius);
  background: transparent;
  padding: 6px 14px;
  font-size: 14px;
  line-height: 1.25;
  color: hsl(var(--muted-foreground));
  transition:
    background-color 0.1s,
    border-color 0.1s,
    color 0.1s;
  white-space: nowrap;
  cursor: pointer;
}

.category-type-item__icon {
  width: 16px;
  height: 16px;
  flex-shrink: 0;
}

.category-type-item__label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.category-type-item:hover {
  border-color: hsl(var(--primary) / 0.35);
  background-color: hsl(var(--accent));
  color: hsl(var(--accent-foreground));
}

.category-type-item.is-active {
  border-color: hsl(var(--primary) / 0.25);
  background-color: hsl(var(--primary) / 0.08);
  color: hsl(var(--primary));
  font-weight: 500;
}

@media (min-width: 768px) {
  .category-type-header {
    justify-content: flex-start;
  }

  .category-type-tabs {
    flex-direction: column;
    gap: 0;
    overflow-x: visible;
    overflow-y: auto;
    padding: 0;
  }

  .category-type-item {
    display: flex;
    width: 100%;
    border: 0;
    border-left: 2px solid transparent;
    border-radius: 0;
    padding: 10px 12px;
    text-align: left;
    color: hsl(var(--foreground));
  }

  .category-type-item:hover {
    border-color: transparent;
    border-left-color: hsl(var(--border));
    background-color: hsl(var(--accent));
    color: hsl(var(--accent-foreground));
  }

  .category-type-item.is-active {
    border-color: transparent;
    border-left-color: hsl(var(--primary));
    background-color: hsl(var(--primary) / 0.08);
    color: hsl(var(--primary));
  }
}
</style>

<style lang="scss">
.vxe-grid .category-sort-editable-col {
  cursor: pointer;
}
</style>
