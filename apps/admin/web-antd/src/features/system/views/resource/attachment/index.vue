<script lang="ts" setup>
import type { OnActionClickParams, VxeTableGridOptions } from '#/adapter/vxe-table';
import type {
  AttachmentCategoryOption,
  AttachmentRow,
} from '#/features/system/api/attachment';
import type { LaravelPaginate } from '#/features/system/api/types';

import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { useAccess } from '@vben/access';
import { Page } from '@vben/common-ui';
import { IconifyIcon, Plus } from '@vben/icons';
import { $t } from '@vben/locales';
import { preferences, usePreferences } from '@vben/preferences';

import { Button, message, Modal, Tooltip } from 'ant-design-vue';

import { useVbenVxeGrid } from '#/adapter/vxe-table';
import {
  batchDeleteAttachments,
  deleteAttachment,
  fetchAttachmentOptionsCategories,
  fetchAttachmentPage,
} from '#/features/system/api/attachment';
import { ATTACHMENT_PERMISSIONS } from '#/features/system/constants/attachment-permissions';
import {
  getAdminAttachmentFlowPageSizeSync,
} from '#/utils/admin-runtime-config';

import {
  DICT_TYPE_CODE,
  mapDictItemOptions,
} from '#/features/system/views/platform/dict/i18n';

import {
  ALL_ATTACHMENT_CATEGORY_KEY,
  buildCategoryTagOptions,
  getAttachmentCategoryColor,
  getAttachmentCategoryIcon,
  useColumns,
  useGridFormSchema,
} from './data';
import AttachmentFlowView from './modules/flow-view.vue';
import AttachmentMobileBody from './modules/mobile-body.vue';
import UploadForm from './modules/upload-form.vue';

type UploadFormExpose = {
  open: () => void;
};

const ALL_CATEGORY_KEY = ALL_ATTACHMENT_CATEGORY_KEY;
const ATTACHMENT_VIEW_MODE_KEY = 'attachment-view-mode';

type AttachmentViewMode = 'flow' | 'list';

const { hasAccessByCodes } = useAccess();
const { isMobile } = usePreferences();

const attachmentAccess = {
  can: (code: string) => hasAccessByCodes([code]),
};

const activeCategory = ref(ALL_CATEGORY_KEY);
const categoryOptionsRaw = ref<AttachmentCategoryOption[]>([]);
const categoryOptions = computed(() =>
  mapDictItemOptions(
    DICT_TYPE_CODE.attachmentCategory,
    categoryOptionsRaw.value,
  ),
);
const selectedRows = ref<AttachmentRow[]>([]);
const flowRows = ref<AttachmentRow[]>([]);
const flowTotal = ref(0);
const flowPage = ref(1);
const flowLoading = ref(false);
const flowLoadingMore = ref(false);
const attachmentFlowPageSize = ref(getAdminAttachmentFlowPageSizeSync());
const viewMode = ref<AttachmentViewMode>(
  (localStorage.getItem(ATTACHMENT_VIEW_MODE_KEY) as AttachmentViewMode) ||
    'list',
);

const selectedFlowIds = computed({
  get: () => selectedRows.value.map((row) => row.id),
  set: (ids: number[]) => {
    selectedRows.value = flowRows.value.filter((row) => ids.includes(row.id));
  },
});

const isFlowMode = computed(() => viewMode.value === 'flow');
const flowHasMore = computed(() => flowRows.value.length < flowTotal.value);
const layoutRef = ref<HTMLElement>();
const flowTeleportTarget = ref<HTMLElement | null>(null);
const mobileBodyRef = ref<InstanceType<typeof AttachmentMobileBody> | null>(null);

async function syncFlowTeleportTarget() {
  if (isMobile.value) {
    flowTeleportTarget.value = null;
    return;
  }
  if (flowTeleportTarget.value?.isConnected) {
    return;
  }
  await nextTick();
  if (!layoutRef.value) {
    flowTeleportTarget.value = null;
    return;
  }
  flowTeleportTarget.value = layoutRef.value.querySelector(
    '.vxe-grid--layout-body-content-wrapper',
  ) as HTMLElement | null;
}

watch(viewMode, (mode) => {
  localStorage.setItem(ATTACHMENT_VIEW_MODE_KEY, mode);
  if (isMobile.value && selectedRows.value.length > 0) {
    clearSelection();
  }
  if (!isMobile.value) {
    void syncFlowTeleportTarget();
  }
});

watch(isMobile, () => {
  void syncFlowTeleportTarget();
});

const uploadFormRef = ref<UploadFormExpose>();

function resolveCategoryFilter() {
  if (activeCategory.value === ALL_CATEGORY_KEY) {
    return undefined;
  }
  return activeCategory.value;
}

function buildAttachmentQueryParams(
  pageNum: number,
  pageSize: number,
  sort: { field?: string; order?: null | string } | undefined,
  formValues?: Record<string, any>,
) {
  const order = sort?.order;
  return {
    page: pageNum,
    per_page: pageSize,
    file_name: formValues?.file_name || undefined,
    file_ext: formValues?.file_ext || undefined,
    category: resolveCategoryFilter(),
    storage: formValues?.storage || undefined,
    sort_field: sort?.field,
    sort_order: order === 'asc' || order === 'desc' ? order : undefined,
  };
}

function getGridPageSize() {
  if (isFlowMode.value) {
    return attachmentFlowPageSize.value;
  }
  const pager = gridApi?.grid?.getProxyInfo?.()?.pager;
  return pager?.pageSize ?? 20;
}

async function loadMoreFlow() {
  if (!isFlowMode.value || flowLoadingMore.value || !flowHasMore.value) {
    return;
  }
  flowLoadingMore.value = true;
  try {
    const proxyInfo = gridApi?.grid?.getProxyInfo?.();
    const formValues = (await gridApi.formApi?.getValues?.()) ?? {};
    const result = await fetchAttachmentPage(
      buildAttachmentQueryParams(
        flowPage.value + 1,
        getGridPageSize(),
        proxyInfo?.sort,
        formValues,
      ),
    );
    flowRows.value = [...flowRows.value, ...(result.data ?? [])];
    flowPage.value += 1;
    flowTotal.value = result.total;
  } finally {
    flowLoadingMore.value = false;
  }
}

const ATTACHMENT_CACHE_TTL = 30_000;
const attachmentCache = new Map<
  string,
  { data: LaravelPaginate<AttachmentRow>; fetchedAt: number }
>();
let activeAbortController: AbortController | null = null;
let activeQuerySeq = 0;
let pendingCategoryRaf: null | number = null;
let pendingTabTimer: null | number = null;
let lastCategoryColumnVisible = true;
let lastRenderedResult: LaravelPaginate<AttachmentRow> | null = null;

function getAttachmentCacheKey(category: string, pageSize: number) {
  return `${preferences.app.locale}::${pageSize}::${category}`;
}

function isAttachmentCacheable(
  pageNum: number,
  sort: { field?: string; order?: null | string } | undefined,
  formValues?: Record<string, any>,
) {
  if (pageNum !== 1) {
    return false;
  }
  if (sort?.field && (sort.order === 'asc' || sort.order === 'desc')) {
    return false;
  }
  if (formValues?.file_name || formValues?.file_ext || formValues?.storage) {
    return false;
  }
  return true;
}

function readAttachmentCache(key: string): LaravelPaginate<AttachmentRow> | null {
  const entry = attachmentCache.get(key);
  if (!entry) {
    return null;
  }
  if (Date.now() - entry.fetchedAt > ATTACHMENT_CACHE_TTL) {
    attachmentCache.delete(key);
    return null;
  }
  return entry.data;
}

function clearAttachmentCache() {
  attachmentCache.clear();
}

function cancelPendingAttachmentQuery() {
  if (pendingCategoryRaf !== null) {
    cancelAnimationFrame(pendingCategoryRaf);
    pendingCategoryRaf = null;
  }
  if (pendingTabTimer !== null) {
    window.clearTimeout(pendingTabTimer);
    pendingTabTimer = null;
  }
  if (activeAbortController) {
    activeAbortController.abort();
    activeAbortController = null;
  }
}

function scheduleAfterPaint(task: () => void) {
  pendingCategoryRaf = requestAnimationFrame(() => {
    pendingCategoryRaf = null;
    pendingTabTimer = window.setTimeout(() => {
      pendingTabTimer = null;
      task();
    }, 0);
  });
}

function syncCategoryColumnVisibility() {
  const shouldShow = activeCategory.value === ALL_CATEGORY_KEY;
  if (shouldShow === lastCategoryColumnVisible) {
    return;
  }
  lastCategoryColumnVisible = shouldShow;
  const grid = gridApi?.grid;
  if (!grid) {
    return;
  }
  if (shouldShow) {
    void grid.showColumn?.('category');
  } else {
    void grid.hideColumn?.('category');
  }
}

watch(
  () => preferences.app.locale,
  () => {
    clearAttachmentCache();
  },
);

function syncGridColumns() {
  lastCategoryColumnVisible = activeCategory.value === ALL_CATEGORY_KEY;
  gridApi.setGridOptions({
    columns: columns.value as VxeTableGridOptions<AttachmentRow>['columns'],
  } as VxeTableGridOptions<AttachmentRow>);
}

function syncSelection() {
  if (isMobile.value || isFlowMode.value) {
    return;
  }
  const records = gridApi?.grid?.getCheckboxRecords?.() ?? [];
  selectedRows.value = records as AttachmentRow[];
}

function setViewMode(mode: AttachmentViewMode) {
  if (viewMode.value === mode) {
    return;
  }
  if (selectedRows.value.length > 0) {
    clearSelection();
  }
  cancelPendingAttachmentQuery();
  viewMode.value = mode;
  if (isMobile.value) {
    return;
  }

  const sort = gridApi?.grid?.getProxyInfo?.()?.sort;
  const formValues = gridApi?.formApi?.form?.values as
    | Record<string, any>
    | undefined;
  const cached = isAttachmentCacheable(1, sort, formValues)
    ? readAttachmentCache(
        getAttachmentCacheKey(activeCategory.value, getGridPageSize()),
      )
    : null;

  if (mode === 'flow') {
    void syncFlowTeleportTarget();
    if (cached) {
      flowRows.value = cached.data ?? [];
      flowPage.value = 1;
      flowTotal.value = cached.total;
      flowLoading.value = false;
      lastRenderedResult = cached;
      return;
    }
    flowRows.value = [];
    flowPage.value = 1;
    flowTotal.value = 0;
    flowLoading.value = true;
    scheduleAfterPaint(() => {
      if (isMobile.value || viewMode.value !== 'flow') {
        return;
      }
      void gridApi.query();
    });
    return;
  }

  scheduleAfterPaint(() => {
    if (isMobile.value || viewMode.value !== 'list') {
      return;
    }
    if (cached) {
      syncCategoryColumnVisibility();
      void gridApi.query();
      return;
    }
    void gridApi.grid?.loadData?.([]);
    syncCategoryColumnVisibility();
    void gridApi.query();
  });
}

function clearSelection() {
  if (isMobile.value) {
    mobileBodyRef.value?.clearSelection();
    selectedRows.value = [];
    return;
  }
  if (!isFlowMode.value) {
    gridApi?.grid?.clearCheckboxRow?.();
  }
  selectedRows.value = [];
}

function onRefresh() {
  if (isMobile.value) {
    mobileBodyRef.value?.reload();
    return;
  }
  gridApi.query();
}

function onAfterMutate() {
  clearAttachmentCache();
  onRefresh();
}

function onCategoryChange(value: string) {
  if (activeCategory.value === value) {
    return;
  }
  activeCategory.value = value;
  if (selectedRows.value.length > 0) {
    clearSelection();
  }
  cancelPendingAttachmentQuery();
  scheduleAfterPaint(() => {
    if (isMobile.value) {
      return;
    }
    const pageSize = getGridPageSize();
    const sort = gridApi?.grid?.getProxyInfo?.()?.sort;
    const formValues = gridApi?.formApi?.form?.values as
      | Record<string, any>
      | undefined;
    const cached = isAttachmentCacheable(1, sort, formValues)
      ? readAttachmentCache(
          getAttachmentCacheKey(activeCategory.value, pageSize),
        )
      : null;

    if (isFlowMode.value) {
      if (cached) {
        flowRows.value = cached.data ?? [];
        flowPage.value = 1;
        flowTotal.value = cached.total;
        flowLoading.value = false;
        lastRenderedResult = cached;
        return;
      }
      flowRows.value = [];
      flowPage.value = 1;
      flowTotal.value = 0;
      flowLoading.value = true;
      void gridApi.query();
      return;
    }

    if (cached) {
      syncCategoryColumnVisibility();
      void gridApi.query();
      return;
    }
    void gridApi.grid?.loadData?.([]);
    syncCategoryColumnVisibility();
    void gridApi.query();
  });
}

function onMobileCategoryChange(value: string) {
  if (activeCategory.value === value) {
    return;
  }
  activeCategory.value = value;
  clearSelection();
  syncGridColumns();
}

function onUpload() {
  uploadFormRef.value?.open();
}

function onActionClick({ code, row }: OnActionClickParams<AttachmentRow>) {
  if (code === 'open') onOpen(row);
  else if (code === 'copy') onCopyLink(row);
  else if (code === 'delete') onDelete(row);
}

function onOpen(row: AttachmentRow) {
  if (!row.file_url) return;
  window.open(row.file_url, '_blank', 'noopener,noreferrer');
}

async function onCopyLink(row: AttachmentRow) {
  if (!row.file_url) return;
  try {
    await navigator.clipboard.writeText(row.file_url);
    message.success($t('resource.attachment.linkCopied'));
  } catch {
    message.error($t('resource.attachment.copyFailed'));
  }
}

async function onDelete(row: AttachmentRow) {
  await performDelete(row);
}

async function performDelete(row: AttachmentRow) {
  await deleteAttachment(row.id);
  clearAttachmentCache();
  message.success($t('crud.deleted'));
  clearSelection();
  onRefresh();
}

function onBatchDelete() {
  const ids = selectedRows.value.map((row) => row.id);
  if (ids.length === 0) return;
  Modal.confirm({
    content: $t('resource.attachment.batchDeleteConfirm', [ids.length]),
    okText: $t('common.delete'),
    okType: 'danger',
    cancelText: $t('common.cancel'),
    title: $t('resource.attachment.batchDeleteTitle'),
    async onOk() {
      const result = await batchDeleteAttachments(ids);
      clearAttachmentCache();
      message.success($t('resource.attachment.batchDeleted', [result.deleted]));
      clearSelection();
      onRefresh();
    },
  });
}

async function loadCategoryOptions() {
  categoryOptionsRaw.value = await fetchAttachmentOptionsCategories();
  syncGridColumns();
}

onMounted(async () => {
  await loadCategoryOptions();
  syncFlowTeleportTarget();
});

onBeforeUnmount(() => {
  cancelPendingAttachmentQuery();
});

const columns = computed(() =>
  useColumns(onActionClick, attachmentAccess, {
    categoryTagOptions: buildCategoryTagOptions(categoryOptionsRaw.value),
    showCategoryColumn: true,
  }),
);

const [Grid, gridApi] = useVbenVxeGrid<AttachmentRow>({
  showSearchForm: false,
  formOptions: {
    commonConfig: { componentProps: { class: 'w-full' } },
    schema: useGridFormSchema(),
    submitOnChange: true,
  },
  gridEvents: {
    checkboxAll: syncSelection,
    checkboxChange: syncSelection,
  },
  gridOptions: {
    checkboxConfig: { highlight: true },
    columns: columns.value as VxeTableGridOptions<AttachmentRow>['columns'],
    height: 'auto',
    proxyConfig: {
      ajax: {
        query: async ({ page, sort }, formValues) => {
          const pageSize = isFlowMode.value
            ? attachmentFlowPageSize.value
            : page.pageSize;
          const pageNum = isFlowMode.value ? 1 : page.currentPage;
          const category = activeCategory.value;
          const cacheable = isAttachmentCacheable(pageNum, sort, formValues);
          const cacheKey = getAttachmentCacheKey(category, pageSize);

          if (cacheable) {
            const cached = readAttachmentCache(cacheKey);
            if (cached) {
              if (isFlowMode.value) {
                flowRows.value = cached.data ?? [];
                flowPage.value = 1;
                flowTotal.value = cached.total;
              }
              lastRenderedResult = cached;
              syncCategoryColumnVisibility();
              return cached;
            }
          }

          if (activeAbortController) {
            activeAbortController.abort();
          }
          const controller = new AbortController();
          activeAbortController = controller;
          const seq = ++activeQuerySeq;
          if (isFlowMode.value) {
            flowLoading.value = true;
          }

          try {
            const result = await fetchAttachmentPage(
              buildAttachmentQueryParams(pageNum, pageSize, sort, formValues),
              { signal: controller.signal },
            );
            if (seq !== activeQuerySeq || controller.signal.aborted) {
              return lastRenderedResult ?? result;
            }
            if (cacheable) {
              attachmentCache.set(cacheKey, {
                data: result,
                fetchedAt: Date.now(),
              });
            }
            if (isFlowMode.value) {
              flowRows.value = result.data ?? [];
              flowPage.value = 1;
              flowTotal.value = result.total;
            }
            lastRenderedResult = result;
            syncCategoryColumnVisibility();
            return result;
          } catch (error) {
            if (seq !== activeQuerySeq || controller.signal.aborted) {
              return (
                lastRenderedResult ?? {
                  current_page: pageNum,
                  data: [],
                  last_page: 1,
                  per_page: pageSize,
                  total: 0,
                }
              );
            }
            throw error;
          } finally {
            if (activeAbortController === controller) {
              activeAbortController = null;
            }
            if (seq === activeQuerySeq) {
              flowLoading.value = false;
            }
          }
        },
      },
      sort: true,
    },
    rowConfig: { keyField: 'id' },
    sortConfig: { remote: true },
    toolbarConfig: {
      custom: true,
      refresh: true,
      refreshOptions: {
        queryMethod: async () => {
          clearAttachmentCache();
          await gridApi.query();
        },
      },
      search: true,
      zoom: true,
    },
  } as VxeTableGridOptions<AttachmentRow>,
});
</script>

<template>
  <Page auto-content-height>
    <UploadForm ref="uploadFormRef" @success="onAfterMutate" />
    <div
      class="bg-card flex h-full min-h-0 flex-col overflow-hidden rounded-lg border border-border md:min-h-[520px] md:flex-row"
    >
      <aside
        class="attachment-category-panel hidden shrink-0 flex-col overflow-hidden border-b border-border md:flex md:w-[168px] md:border-b-0 md:border-r"
      >
        <div class="attachment-category-header">
          {{ $t('resource.attachment.categoryTitle') }}
        </div>
        <div class="attachment-category-tabs">
          <button
            class="attachment-category-item"
            :class="{ 'is-active': activeCategory === ALL_CATEGORY_KEY }"
            type="button"
            @click="onCategoryChange(ALL_CATEGORY_KEY)"
          >
            <IconifyIcon
              class="attachment-category-item__icon"
              :icon="getAttachmentCategoryIcon({ value: ALL_CATEGORY_KEY })"
              :style="{ color: getAttachmentCategoryColor({ value: ALL_CATEGORY_KEY }) }"
            />
            <span class="attachment-category-item__label">
              {{ $t('system.shared.all') }}
            </span>
          </button>
          <button
            v-for="(item, index) in categoryOptions"
            :key="item.value"
            class="attachment-category-item"
            :class="{ 'is-active': activeCategory === item.value }"
            type="button"
            @click="onCategoryChange(item.value)"
          >
            <IconifyIcon
              class="attachment-category-item__icon"
              :icon="getAttachmentCategoryIcon(item)"
              :style="{ color: getAttachmentCategoryColor(item, index) }"
            />
            <span class="attachment-category-item__label">
              {{ item.label }}
            </span>
          </button>
        </div>
      </aside>

      <main class="flex min-h-0 flex-1 flex-col overflow-hidden">
        <AttachmentMobileBody
          v-if="isMobile"
          ref="mobileBodyRef"
          v-model:selected-rows="selectedRows"
          v-model:view-mode="viewMode"
          :active-category="activeCategory"
          :can-batch-delete="
            attachmentAccess.can(ATTACHMENT_PERMISSIONS.BATCH_DELETE)
          "
          :can-delete="attachmentAccess.can(ATTACHMENT_PERMISSIONS.DELETE)"
          :can-upload="attachmentAccess.can(ATTACHMENT_PERMISSIONS.UPLOAD)"
          :category-options="categoryOptions"
          :columns="columns"
          @batch-delete="onBatchDelete"
          @category-change="onMobileCategoryChange"
          @copy="onCopyLink"
          @delete="performDelete"
          @open="onOpen"
          @upload="onUpload"
        />

        <div
          v-else
          ref="layoutRef"
          class="attachment-layout min-h-0 flex-1"
          :class="{ 'attachment-layout--flow': isFlowMode }"
        >
          <Grid>
            <template #toolbar-actions>
              <div class="attachment-toolbar-actions">
                <div
                  v-show="selectedRows.length > 0"
                  class="attachment-toolbar-actions__panel"
                  :class="{ 'vxe-grid-batch-toolbar': selectedRows.length > 0 }"
                >
                  <Button
                    v-if="
                      attachmentAccess.can(ATTACHMENT_PERMISSIONS.BATCH_DELETE)
                    "
                    danger
                    @click="onBatchDelete"
                  >
                    {{ $t('system.shared.batchDeleteWithCount', [selectedRows.length]) }}
                  </Button>
                  <Button class="ml-2" type="link" @click="clearSelection">
                    {{ $t('system.shared.clearSelection') }}
                  </Button>
                </div>
                <Button
                  v-show="
                    selectedRows.length === 0 &&
                    attachmentAccess.can(ATTACHMENT_PERMISSIONS.UPLOAD)
                  "
                  class="attachment-toolbar-actions__panel"
                  type="primary"
                  @click="onUpload"
                >
                  <Plus class="size-4" />
                  {{ $t('resource.attachment.uploadBtn') }}
                </Button>
              </div>
            </template>
            <template #toolbar-tools>
              <div class="attachment-view-toggle ml-2">
                <Tooltip :title="$t('resource.attachment.listView')">
                  <button
                    class="attachment-view-toggle__btn"
                    :class="{ 'is-active': viewMode === 'list' }"
                    type="button"
                    @click="setViewMode('list')"
                  >
                    <IconifyIcon class="size-4" icon="lucide:list" />
                  </button>
                </Tooltip>
                <Tooltip :title="$t('resource.attachment.flowView')">
                  <button
                    class="attachment-view-toggle__btn"
                    :class="{ 'is-active': viewMode === 'flow' }"
                    type="button"
                    @click="setViewMode('flow')"
                  >
                    <IconifyIcon class="size-4" icon="lucide:layout-grid" />
                  </button>
                </Tooltip>
              </div>
            </template>
          </Grid>

          <Teleport v-if="isFlowMode && flowTeleportTarget" :to="flowTeleportTarget">
            <AttachmentFlowView
              v-model:selected-ids="selectedFlowIds"
              class="attachment-flow-panel"
              :can-delete="attachmentAccess.can(ATTACHMENT_PERMISSIONS.DELETE)"
              :has-more="flowHasMore"
              :loading="flowLoading"
              :loading-more="flowLoadingMore"
              :rows="flowRows"
              :total="flowTotal"
              @copy="onCopyLink"
              @delete="onDelete"
              @load-more="loadMoreFlow"
              @open="onOpen"
            />
          </Teleport>
        </div>
      </main>
    </div>
  </Page>
</template>

<style scoped>
.attachment-layout {
  display: flex;
  flex-direction: column;
  min-height: 0;
}

.attachment-layout :deep(.h-full.rounded-md.bg-card) {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-height: 0;
}

.attachment-layout--flow :deep(.vxe-grid) {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-height: 0;
}

.attachment-layout--flow :deep(.vxe-grid--layout-body-wrapper) {
  flex: 1;
  min-height: 0;
}

.attachment-layout--flow :deep(.vxe-grid--layout-body-content-wrapper) {
  display: flex;
  flex: 1;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
}

.attachment-layout :deep(.vxe-grid--toolbar-wrapper) {
  flex-shrink: 0;
  /* 固定高度，避免批量切换时 flex 内容区重算导致上下跳动 */
  height: calc(34px + 1.2em);
  overflow: hidden;
}

.attachment-layout :deep(.vxe-toolbar) {
  flex-wrap: nowrap;
  align-items: center;
  height: 100%;
}

.attachment-layout :deep(.vxe-grid-batch-toolbar) {
  flex-wrap: nowrap;
}

/* 桌面端：工具区占位隐藏，避免 display:none 后工具栏变矮 */
@media (min-width: 768px) {
  .attachment-layout :deep(.vxe-toolbar:has(.vxe-grid-batch-toolbar) .vxe-tools--operate),
  .attachment-layout :deep(.vxe-toolbar:has(.vxe-grid-batch-toolbar) .vxe-tools--wrapper) {
    display: flex !important;
    visibility: hidden;
    pointer-events: none;
  }
}

.attachment-layout--flow :deep(.vxe-grid--toolbar-wrapper) {
  order: 1;
}

.attachment-toolbar-actions {
  display: flex;
  align-items: center;
  height: 34px;
  flex-wrap: nowrap;
  overflow: hidden;
}

.attachment-toolbar-actions__panel {
  display: flex;
  align-items: center;
  flex-wrap: nowrap;
  height: 34px;
}

.attachment-layout--flow :deep(.vxe-grid--table-container) {
  display: none !important;
}

.attachment-layout--flow :deep(.vxe-grid--pager-wrapper) {
  display: none !important;
}

.attachment-flow-panel {
  flex: 1 1 0;
  min-height: 0;
  order: 2;
  padding: 8px 2px 8px;
}

.attachment-view-toggle {
  display: inline-flex;
  overflow: hidden;
  border: 1px solid hsl(var(--border));
  border-radius: 6px;
}

.attachment-view-toggle__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 32px;
  height: 32px;
  color: hsl(var(--muted-foreground));
  cursor: pointer;
  background: transparent;
  border: 0;
  transition:
    background-color 0.2s,
    color 0.2s;
}

.attachment-view-toggle__btn + .attachment-view-toggle__btn {
  border-left: 1px solid hsl(var(--border));
}

.attachment-view-toggle__btn:hover {
  background: hsl(var(--accent));
  color: hsl(var(--foreground));
}

.attachment-view-toggle__btn.is-active {
  background: hsl(var(--primary) / 0.1);
  color: hsl(var(--primary));
}

.attachment-category-header {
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

.attachment-category-tabs {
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

@media (max-width: 767px) {
  .attachment-category-panel {
    flex: 0 0 auto;
  }

  .attachment-category-tabs {
    flex: 0 0 auto;
  }
}

.attachment-category-tabs::-webkit-scrollbar {
  height: 4px;
}

.attachment-category-tabs::-webkit-scrollbar-thumb {
  border-radius: 9999px;
  background-color: hsl(var(--border));
}

.attachment-category-item {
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

.attachment-category-item__icon {
  width: 16px;
  height: 16px;
  flex-shrink: 0;
}

.attachment-category-item__label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.attachment-category-item:hover {
  border-color: hsl(var(--primary) / 0.35);
  background-color: hsl(var(--accent));
  color: hsl(var(--accent-foreground));
}

.attachment-category-item.is-active {
  border-color: hsl(var(--primary) / 0.25);
  background-color: hsl(var(--primary) / 0.08);
  color: hsl(var(--primary));
  font-weight: 500;
}

@media (min-width: 768px) {
  .attachment-category-header {
    justify-content: flex-start;
  }

  .attachment-category-tabs {
    flex-direction: column;
    gap: 0;
    overflow-x: visible;
    overflow-y: auto;
    padding: 0;
  }

  .attachment-category-item {
    display: flex;
    width: 100%;
    border: 0;
    border-left: 2px solid transparent;
    border-radius: 0;
    padding: 10px 12px;
    text-align: left;
    color: hsl(var(--foreground));
  }

  .attachment-category-item:hover {
    border-color: transparent;
    border-left-color: hsl(var(--border));
    background-color: hsl(var(--accent));
    color: hsl(var(--accent-foreground));
  }

  .attachment-category-item.is-active {
    border-color: transparent;
    border-left-color: hsl(var(--primary));
    background-color: hsl(var(--primary) / 0.08);
    color: hsl(var(--primary));
  }
}
</style>
