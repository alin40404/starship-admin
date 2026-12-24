<script lang="ts" setup>
import type { OnActionClickParams, VxeTableGridOptions } from '#/adapter/vxe-table';
import type { PersonalPermissionAdminRow } from '#/features/system/api/personal-permission';

import { computed } from 'vue';

import { useAccess } from '@vben/access';
import { Page, useVbenDrawer, useVbenModal } from '@vben/common-ui';
import { $t } from '@vben/locales';

import { Button, Tag } from 'ant-design-vue';

import { useResponsiveCrud } from '#/adapter/mobile-list';
import { fetchPersonalPermissionPage } from '#/features/system/api/personal-permission';
import { PERSONAL_PERMISSION_PERMISSIONS } from '#/features/system/constants/personal-permission-permissions';

import {
  buildPersonalPermissionMobileCrudConfig,
  useColumns,
  useGridFormSchema,
} from './data';
import ConfigDrawer from './modules/config-drawer.vue';
import CopyModal from './modules/copy-modal.vue';

const { hasAccessByCodes } = useAccess();

const permAccess = {
  can: (code: string) => hasAccessByCodes([code]),
};

const canCopy = computed(() =>
  permAccess.can(PERSONAL_PERMISSION_PERMISSIONS.COPY),
);

const [PersonalPermConfigDrawer, configDrawerApi] = useVbenDrawer({
  connectedComponent: ConfigDrawer,
});

const [PersonalPermCopyModal, copyModalApi] = useVbenModal({
  connectedComponent: CopyModal,
});

function onConfig(row: PersonalPermissionAdminRow) {
  configDrawerApi
    .setData({
      adminId: row.id,
      adminName: row.nickname || row.real_name || row.username,
    })
    .open();
}

function onActionClick({
  code,
  row,
}: OnActionClickParams<PersonalPermissionAdminRow>) {
  if (code === 'config') {
    onConfig(row);
  }
}

const columns = useColumns(onActionClick, permAccess);

const [CrudView, crudApi] = useResponsiveCrud<PersonalPermissionAdminRow>({
  formOptions: {
    commonConfig: {
      componentProps: {
        class: 'w-full',
      },
    },
    schema: useGridFormSchema(),
    submitOnChange: true,
  },
  gridOptions: {
    checkboxConfig: {
      highlight: true,
    },
    columns: columns as VxeTableGridOptions<PersonalPermissionAdminRow>['columns'],
    height: 'auto',
    keepSource: true,
    proxyConfig: {
      ajax: {
        query: async ({ page, sort }, formValues) => {
          const order = sort?.order;
          return await fetchPersonalPermissionPage({
            dept_id: formValues?.dept_id,
            has_override: formValues?.has_override || undefined,
            mobile: formValues?.mobile || undefined,
            name: formValues?.name || undefined,
            page: page.currentPage,
            per_page: page.pageSize,
            sort_field: sort?.field,
            sort_order: order === 'asc' || order === 'desc' ? order : undefined,
            username: formValues?.username || undefined,
          });
        },
      },
      sort: true,
    },
    rowConfig: {
      keyField: 'id',
    },
    sortConfig: {
      remote: true,
    },
    toolbarConfig: {
      custom: true,
      refresh: true,
      search: true,
      zoom: true,
    },
  } as VxeTableGridOptions<PersonalPermissionAdminRow>,
  mobile: buildPersonalPermissionMobileCrudConfig({
    columns,
    query: async ({
      filters,
      keyword,
      page,
      pageSize,
      sortField,
      sortOrder,
    }) => {
      const result = await fetchPersonalPermissionPage({
        dept_id: filters?.dept_id,
        has_override: filters?.has_override || undefined,
        keyword: keyword || undefined,
        mobile: filters?.mobile || undefined,
        name: filters?.name || undefined,
        page,
        per_page: pageSize,
        sort_field: sortField,
        sort_order: sortOrder,
        username: filters?.username || undefined,
      });
      return {
        data: result.data,
        total: result.total,
      };
    },
  }),
});

const { clearSelection, reload, selectedRows } = crudApi;

function onRefresh() {
  reload();
}

function onOpenCopyModal() {
  copyModalApi
    .setData({
      prefillRows: selectedRows.value,
    })
    .open();
}

function onCopySuccess() {
  clearSelection();
  onRefresh();
}
</script>

<template>
  <Page auto-content-height>
    <PersonalPermConfigDrawer @success="onRefresh" />
    <PersonalPermCopyModal @success="onCopySuccess" />

    <CrudView>
      <template #toolbar-actions>
        <div
          v-if="selectedRows.length > 0"
          class="vxe-grid-batch-toolbar"
        >
          <Button
            v-if="canCopy"
            type="primary"
            @click="onOpenCopyModal"
          >
            {{
              $t('permission.personalPermission.copyActionWithCount', [
                selectedRows.length,
              ])
            }}
          </Button>
          <Button class="ml-2" type="link" @click="clearSelection">
            {{ $t('system.shared.clearSelection') }}
          </Button>
        </div>
        <Button
          v-else-if="canCopy"
          type="primary"
          @click="onOpenCopyModal"
        >
          {{ $t('permission.personalPermission.copyAction') }}
        </Button>
      </template>

      <template #roles="{ row }">
        <div
          v-if="row.roles?.length"
          class="flex flex-wrap items-center gap-1"
        >
          <Tag
            v-for="role in row.roles"
            :key="role.id"
            class="m-0"
            color="processing"
          >
            {{ role.name }}
          </Tag>
        </div>
        <span v-else class="text-muted-foreground">-</span>
      </template>

      <template #personal_perm="{ row }">
        <div
          v-if="(row.grant_count ?? 0) > 0 || (row.deny_count ?? 0) > 0"
          class="flex flex-wrap items-center gap-1"
        >
          <Tag
            v-if="(row.grant_count ?? 0) > 0"
            class="m-0"
            color="warning"
          >
            +{{ row.grant_count }}
          </Tag>
          <Tag
            v-if="(row.deny_count ?? 0) > 0"
            class="m-0"
            color="error"
          >
            -{{ row.deny_count }}
          </Tag>
        </div>
        <span v-else class="text-muted-foreground">
          {{ $t('permission.personalPermission.none') }}
        </span>
      </template>
    </CrudView>
  </Page>
</template>
