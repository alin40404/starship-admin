<script lang="ts" setup>
import type { OnActionClickParams, VxeTableGridOptions } from '#/adapter/vxe-table';
import type { DevModuleRow } from '#/features/system/api/dev-module';

import { ref, watch } from 'vue';

import { useAccess } from '@vben/access';
import { Page } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { preferences } from '@vben/preferences';

import { Alert, Tag, Tooltip } from 'ant-design-vue';

import { useVbenVxeGrid } from '#/adapter/vxe-table';
import { fetchDevModules } from '#/features/system/api/dev-module';
import { MODULE_PERMISSIONS } from '#/features/system/constants/module-permissions';
import { $t } from '#/locales';
import {
  devOnlyModuleTagColor,
  devOnlyModuleTooltipKey,
  isDevOnlyModuleUnavailable,
} from '#/features/system/utils/dev-only-module';

import { resolveModuleIconMeta, useColumns } from './data';
import DetailDrawer from './modules/detail-drawer.vue';

const detailDrawerRef = ref<InstanceType<typeof DetailDrawer>>();

const { hasAccessByCodes } = useAccess();

const moduleAccess = {
  can: (code: string) =>
    hasAccessByCodes([MODULE_PERMISSIONS.MANAGE, code]),
};

function onActionClick({ code, row }: OnActionClickParams<DevModuleRow>) {
  if (code === 'detail') {
    detailDrawerRef.value?.open(row);
  }
}

const columns = useColumns(onActionClick, moduleAccess);

const [Grid, gridApi] = useVbenVxeGrid<DevModuleRow>({
  gridOptions: {
    columns: columns as VxeTableGridOptions<DevModuleRow>['columns'],
    height: 'auto',
    pagerConfig: { enabled: false },
    proxyConfig: {
      ajax: {
        query: async () => await fetchDevModules(),
      },
    },
    rowConfig: { keyField: 'name' },
    // 模块列表无搜索/批量，不需要右侧刷新/缩放/列设置
    toolbarConfig: { enabled: false },
  } as VxeTableGridOptions<DevModuleRow>,
});

watch(
  () => preferences.app.locale,
  () => {
    gridApi.setGridOptions({
      columns: useColumns(
        onActionClick,
        moduleAccess,
      ) as VxeTableGridOptions<DevModuleRow>['columns'],
    });
    void gridApi.reload();
    void detailDrawerRef.value?.refreshIfOpen();
  },
);
</script>

<template>
  <Page auto-content-height>
    <div class="flex h-full min-h-0 flex-col">
      <Alert
        class="mb-4 shrink-0"
        :message="$t('dev.modules.hint')"
        show-icon
        type="info"
      />

      <DetailDrawer
        ref="detailDrawerRef"
        :can-update="moduleAccess.can(MODULE_PERMISSIONS.UPDATE)"
        @success="gridApi.reload()"
      />

      <div class="min-h-0 flex-1">
        <Grid class="h-full">
          <template #moduleTitle="{ row }">
            <button
              v-if="moduleAccess.can(MODULE_PERMISSIONS.QUERY)"
              class="module-title-cell module-title-cell--clickable"
              type="button"
              @click="detailDrawerRef?.open(row)"
            >
              <span
                class="module-title-cell__icon"
                :style="{
                  color: resolveModuleIconMeta(row).color,
                  borderColor: `color-mix(in srgb, ${resolveModuleIconMeta(row).color} 28%, transparent)`,
                  background: `color-mix(in srgb, ${resolveModuleIconMeta(row).color} 10%, transparent)`,
                }"
              >
                <IconifyIcon
                  class="size-3.5"
                  :icon="resolveModuleIconMeta(row).icon"
                />
              </span>
              <span class="module-title-cell__text truncate">{{
                row.title || '—'
              }}</span>
            </button>
            <div v-else class="module-title-cell">
              <span
                class="module-title-cell__icon"
                :style="{
                  color: resolveModuleIconMeta(row).color,
                  borderColor: `color-mix(in srgb, ${resolveModuleIconMeta(row).color} 28%, transparent)`,
                  background: `color-mix(in srgb, ${resolveModuleIconMeta(row).color} 10%, transparent)`,
                }"
              >
                <IconifyIcon
                  class="size-3.5"
                  :icon="resolveModuleIconMeta(row).icon"
                />
              </span>
              <span class="module-title-cell__text truncate">{{
                row.title || '—'
              }}</span>
            </div>
          </template>
          <template #devOnly="{ row }">
            <Tooltip
              v-if="row.dev_only"
              :title="$t(devOnlyModuleTooltipKey(row))"
            >
              <Tag :color="devOnlyModuleTagColor(row)">
                {{
                  isDevOnlyModuleUnavailable(row)
                    ? $t('dev.shared.devOnlyUnavailableTag')
                    : $t('dev.shared.devOnlyTag')
                }}
              </Tag>
            </Tooltip>
            <span v-else class="text-muted-foreground">—</span>
          </template>
        </Grid>
      </div>
    </div>
  </Page>
</template>

<style scoped>
.module-title-cell {
  display: inline-flex;
  gap: 8px;
  align-items: center;
  min-width: 0;
  max-width: 100%;
  padding: 0;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: left;
}

.module-title-cell--clickable {
  cursor: pointer;
}

.module-title-cell__text {
  transition: color 0.15s ease;
}

.module-title-cell--clickable:hover .module-title-cell__text {
  color: hsl(var(--primary));
}

.module-title-cell__icon {
  display: inline-flex;
  flex: 0 0 24px;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border: 1px solid hsl(var(--border));
  border-radius: var(--radius);
}
</style>
