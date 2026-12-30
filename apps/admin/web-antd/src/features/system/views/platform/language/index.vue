<script lang="ts" setup>
import type { OnActionClickParams, VxeTableGridOptions } from '#/adapter/vxe-table';
import type {
  LanguageOptionItem,
  LanguageRow,
} from '#/features/system/api/language';

import { computed, ref } from 'vue';

import { useAccess } from '@vben/access';
import { Page, useVbenModal } from '@vben/common-ui';
import { Plus } from '@vben/icons';

import { Button, message, Modal, Select } from 'ant-design-vue';

import { useResponsiveCrud } from '#/adapter/mobile-list';
import { ensureActiveLanguages } from '#/composables/use-active-languages';
import {
  batchDeleteLanguages,
  batchUpdateLanguageFallback,
  batchUpdateLanguageStatus,
  deleteLanguage,
  fetchLanguageOptions,
  fetchLanguagePage,
  updateLanguagePortalStatus,
  updateLanguageSort,
  updateLanguageStatus,
} from '#/features/system/api/language';
import { LANGUAGE_PERMISSIONS } from '#/features/system/constants/language-permissions';
import { $t } from '#/locales';
import { formatBatchActionLabel } from '#/utils/batch-status';

import {
  buildFallbackLanguageOptions,
  buildLanguageMobileCrudConfig,
  useColumns,
  useGridFormSchema,
} from './data';
import LanguageForm from './modules/form.vue';

const formRef = ref<{
  open: (data?: LanguageRow | Record<string, never>) => void;
}>();
const { hasAccessByCodes } = useAccess();
const access = { can: (code: string) => hasAccessByCodes([code]) };

function onCreate() {
  formRef.value?.open({});
}

function onEdit(row: LanguageRow) {
  formRef.value?.open(row);
}

function onActionClick({ code, row }: OnActionClickParams<LanguageRow>) {
  if (code === 'edit') {
    onEdit(row);
  } else if (code === 'delete') {
    void onDelete(row);
  }
}

async function onDelete(row: LanguageRow) {
  if (row.is_default === 1) {
    message.warning($t('system.language.defaultCannotDelete'));
    return;
  }
  await deleteLanguage(row.id);
  void ensureActiveLanguages(true);
  message.success($t('crud.deleted'));
  clearSelection();
  reload();
}

async function onStatusBeforeChange(newVal: number, row: LanguageRow) {
  if (row.is_default === 1 && newVal === 0) {
    message.warning($t('system.language.defaultCannotDisable'));
    return false;
  }
  try {
    await updateLanguageStatus(row.id, newVal as 0 | 1);
    void ensureActiveLanguages(true);
    message.success($t('crud.saved'));
    if (newVal === 0 && row.portal_enabled === 1) {
      reload();
    }
    return true;
  } catch {
    return false;
  }
}

async function onPortalBeforeChange(newVal: number, row: LanguageRow) {
  if (row.is_default === 1 && newVal === 0) {
    message.warning($t('system.language.defaultCannotHidePortal'));
    return false;
  }
  if (newVal === 1 && row.enabled === 0) {
    message.warning($t('system.language.portalRequiresEnabled'));
    return false;
  }
  try {
    await updateLanguagePortalStatus(row.id, newVal as 0 | 1);
    void ensureActiveLanguages(true);
    message.success($t('crud.saved'));
    return true;
  } catch {
    return false;
  }
}

const columns = useColumns(
  onActionClick,
  access,
  onStatusBeforeChange,
  onPortalBeforeChange,
);

const [CrudView, crudApi] = useResponsiveCrud<LanguageRow>({
  formOptions: {
    commonConfig: { componentProps: { class: 'w-full' } },
    schema: useGridFormSchema(),
    submitOnChange: true,
  },
  gridEvents: {
    async editClosed({
      column,
      row,
    }: {
      column: { field: string };
      row: LanguageRow;
    }) {
      if (column.field !== 'sort') {
        return;
      }
      const grid = crudApi.gridApi.grid;
      if (!grid?.isUpdateByRow?.(row)) {
        return;
      }

      const sort = Number(row.sort);
      if (!Number.isFinite(sort) || sort < 0 || !Number.isInteger(sort)) {
        message.warning($t('system.language.sortInvalid'));
        await reload();
        return;
      }

      crudApi.gridApi.setLoading(true);
      try {
        await updateLanguageSort(row.id, sort);
        void ensureActiveLanguages(true);
        message.success($t('system.language.sortUpdated'));
        await reload();
      } catch {
        await reload();
      } finally {
        crudApi.gridApi.setLoading(false);
      }
    },
  },
  gridOptions: {
    checkboxConfig: { highlight: true },
    columns: columns as VxeTableGridOptions<LanguageRow>['columns'],
    editConfig: {
      beforeEditMethod({ column }) {
        return (
          column.field === 'sort' &&
          access.can(LANGUAGE_PERMISSIONS.SORT)
        );
      },
      mode: 'cell',
      trigger: 'dblclick',
    },
    height: 'auto',
    keepSource: true,
    proxyConfig: {
      ajax: {
        query: async ({ page, sort }, formValues) => {
          const order = sort?.order;
          return await fetchLanguagePage({
            direction: formValues?.direction || undefined,
            enabled:
              formValues?.enabled === undefined || formValues?.enabled === null
                ? undefined
                : formValues.enabled,
            keyword: formValues?.keyword || undefined,
            page: page.currentPage,
            per_page: page.pageSize,
            portal_enabled:
              formValues?.portal_enabled === undefined ||
              formValues?.portal_enabled === null
                ? undefined
                : formValues.portal_enabled,
            sort_field: sort?.field,
            sort_order: order === 'asc' || order === 'desc' ? order : undefined,
          });
        },
      },
      sort: true,
    },
    rowConfig: { keyField: 'id' },
    sortConfig: { remote: true },
    toolbarConfig: { custom: true, refresh: true, search: true, zoom: true },
  } as VxeTableGridOptions<LanguageRow>,
  mobile: buildLanguageMobileCrudConfig({
    columns,
    query: async ({ filters, keyword, page, pageSize, sortField, sortOrder }) => {
      const result = await fetchLanguagePage({
        direction: filters?.direction || undefined,
        enabled:
          filters?.enabled === undefined || filters?.enabled === null
            ? undefined
            : filters.enabled,
        keyword: keyword || undefined,
        page,
        per_page: pageSize,
        portal_enabled:
          filters?.portal_enabled === undefined ||
          filters?.portal_enabled === null
            ? undefined
            : filters.portal_enabled,
        sort_field: sortField,
        sort_order: sortOrder,
      });
      return { data: result.data, total: result.total };
    },
  }),
});

const { clearSelection, reload, selectedRows } = crudApi;

const deleteTargetRows = computed(() =>
  selectedRows.value.filter((row) => row.is_default !== 1),
);
const enableTargetRows = computed(() =>
  selectedRows.value.filter((row) => Number(row.enabled) !== 1),
);
const disableTargetRows = computed(() =>
  selectedRows.value.filter(
    (row) => Number(row.enabled) !== 0 && row.is_default !== 1,
  ),
);

function onBatchDelete() {
  const ids = deleteTargetRows.value.map((row) => row.id);
  if (ids.length === 0) return;
  Modal.confirm({
    cancelText: $t('common.cancel'),
    content: $t('system.language.batchDeleteConfirm', [ids.length]),
    okText: $t('common.delete'),
    okType: 'danger',
    title: $t('system.shared.batchDelete'),
    async onOk() {
      await batchDeleteLanguages(ids);
      void ensureActiveLanguages(true);
      message.success($t('crud.batchDeleted'));
      clearSelection();
      reload();
    },
  });
}

function onBatchStatus(enabled: 0 | 1) {
  const targets =
    enabled === 1 ? enableTargetRows.value : disableTargetRows.value;
  const ids = targets.map((row) => row.id);
  if (ids.length === 0) return;
  const label =
    enabled === 1
      ? $t('system.shared.status.enable')
      : $t('system.shared.status.disable');
  Modal.confirm({
    cancelText: $t('common.cancel'),
    content: $t('system.language.batchStatusConfirm', [ids.length, label]),
    okText: $t('common.confirm'),
    title: $t('system.shared.batchSet', [label]),
    async onOk() {
      await batchUpdateLanguageStatus(ids, enabled);
      void ensureActiveLanguages(true);
      message.success($t('system.shared.batchStatusDone', [label]));
      clearSelection();
      reload();
    },
  });
}

const batchFallbackCode = ref<string | undefined>(undefined);
const batchFallbackSource = ref<LanguageOptionItem[]>([]);
const batchFallbackLoading = ref(false);
let batchFallbackSeq = 0;

const batchFallbackOptions = computed(() => {
  const excludeCode =
    selectedRows.value.length === 1 ? selectedRows.value[0]?.code : undefined;
  return buildFallbackLanguageOptions(batchFallbackSource.value, excludeCode);
});

const [BatchFallbackModal, batchFallbackModalApi] = useVbenModal({
  centered: true,
  class: 'w-[460px]',
  closeOnClickModal: true,
  overlayBlur: 4,
  async onConfirm() {
    const ids = selectedRows.value.map((row) => row.id);
    if (ids.length === 0) {
      batchFallbackModalApi.close();
      return;
    }
    batchFallbackModalApi.lock();
    try {
      await batchUpdateLanguageFallback(
        ids,
        batchFallbackCode.value?.trim() || null,
      );
      void ensureActiveLanguages(true);
      message.success($t('system.language.batchFallbackSuccess'));
      batchFallbackModalApi.close();
      clearSelection();
      reload();
    } finally {
      batchFallbackModalApi.unlock();
    }
  },
  onOpenChange(isOpen: boolean) {
    if (!isOpen) return;
    batchFallbackCode.value = undefined;
    const seq = ++batchFallbackSeq;
    batchFallbackLoading.value = true;
    void fetchLanguageOptions({ include_disabled: 1 })
      .then((options) => {
        if (seq !== batchFallbackSeq) return;
        batchFallbackSource.value = options;
      })
      .finally(() => {
        if (seq === batchFallbackSeq) {
          batchFallbackLoading.value = false;
        }
      });
  },
});

function onOpenBatchFallback() {
  if (selectedRows.value.length === 0) return;
  batchFallbackModalApi.open();
}
</script>

<template>
  <Page auto-content-height>
    <LanguageForm ref="formRef" @success="reload" />
    <BatchFallbackModal :title="$t('system.language.batchFallbackTitle')">
      <div class="space-y-3 py-1">
        <div class="text-sm text-foreground">
          {{ $t('system.language.batchFallbackSummary', [selectedRows.length]) }}
        </div>
        <div>
          <div class="mb-1.5 text-sm font-medium text-foreground">
            {{ $t('system.language.fallbackCode') }}
          </div>
          <Select
            v-model:value="batchFallbackCode"
            allow-clear
            class="w-full"
            :loading="batchFallbackLoading"
            option-filter-prop="label"
            :options="batchFallbackOptions"
            :placeholder="$t('system.language.batchFallbackPlaceholder')"
            show-search
          />
        </div>
        <div class="text-xs text-muted-foreground">
          {{ $t('system.language.batchFallbackHint') }}
        </div>
      </div>
    </BatchFallbackModal>
    <CrudView>
      <template #toolbar-actions>
        <div v-if="selectedRows.length > 0" class="vxe-grid-batch-toolbar">
          <Button
            v-if="hasAccessByCodes([LANGUAGE_PERMISSIONS.BATCH_DELETE])"
            :disabled="deleteTargetRows.length === 0"
            danger
            @click="onBatchDelete"
          >
            {{
              formatBatchActionLabel(
                'system.shared.batchDelete',
                'system.shared.batchDeleteWithCount',
                deleteTargetRows.length,
              )
            }}
          </Button>
          <Button
            v-if="hasAccessByCodes([LANGUAGE_PERMISSIONS.BATCH_STATUS])"
            :disabled="enableTargetRows.length === 0"
            class="batch-btn-enable ml-2"
            @click="onBatchStatus(1)"
          >
            {{
              formatBatchActionLabel(
                'system.shared.batchEnable',
                'system.shared.batchEnableWithCount',
                enableTargetRows.length,
              )
            }}
          </Button>
          <Button
            v-if="hasAccessByCodes([LANGUAGE_PERMISSIONS.BATCH_STATUS])"
            :disabled="disableTargetRows.length === 0"
            class="batch-btn-disable ml-2"
            @click="onBatchStatus(0)"
          >
            {{
              formatBatchActionLabel(
                'system.shared.batchDisable',
                'system.shared.batchDisableWithCount',
                disableTargetRows.length,
              )
            }}
          </Button>
          <Button
            v-if="hasAccessByCodes([LANGUAGE_PERMISSIONS.UPDATE])"
            class="ml-2"
            @click="onOpenBatchFallback"
          >
            {{
              formatBatchActionLabel(
                'system.language.batchFallback',
                'system.language.batchFallbackWithCount',
                selectedRows.length,
              )
            }}
          </Button>
          <Button class="ml-2" type="link" @click="clearSelection">
            {{ $t('system.shared.clearSelection') }}
          </Button>
        </div>
        <Button
          v-else-if="hasAccessByCodes([LANGUAGE_PERMISSIONS.CREATE])"
          type="primary"
          @click="onCreate"
        >
          <Plus class="size-4" />
          {{ $t('system.language.createTitle') }}
        </Button>
      </template>
    </CrudView>
  </Page>
</template>

<style lang="scss">
/** 排序列：提示可双击编辑 */
.vxe-grid .language-sort-editable-col {
  cursor: pointer;
}
</style>
