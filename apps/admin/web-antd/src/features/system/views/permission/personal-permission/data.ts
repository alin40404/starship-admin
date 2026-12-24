import type { VbenFormSchema } from '#/adapter/form';
import type {
  CrudGridColumn,
  MobileCrudListConfig,
} from '#/adapter/mobile-list';
import { buildMobileCrudFromColumns } from '#/adapter/mobile-list';
import type { OnActionClickFn } from '#/adapter/vxe-table';
import type { PersonalPermissionAdminRow } from '#/features/system/api/personal-permission';

import { formatDateTime } from '@vben/utils';

import { TABLE_CELL_EMPTY } from '#/constants/table';
import {
  fetchDepartmentOptionsTree,
  mapDeptForTreeSelect,
} from '#/features/system/api/department';
import { PERSONAL_PERMISSION_PERMISSIONS } from '#/features/system/constants/personal-permission-permissions';
import { $t } from '#/locales';

export type PersonalPermissionAccessChecker = {
  can: (code: string) => boolean;
};

export function formatPersonalPermText(row: {
  grant_count?: number;
  deny_count?: number;
}): string {
  const grant = Number(row.grant_count ?? 0);
  const deny = Number(row.deny_count ?? 0);
  if (grant <= 0 && deny <= 0) {
    return $t('permission.personalPermission.none');
  }
  const parts: string[] = [];
  if (grant > 0) {
    parts.push(`+${grant}`);
  }
  if (deny > 0) {
    parts.push(`-${deny}`);
  }
  return parts.join(' / ');
}

function formatAdminRoles(row: PersonalPermissionAdminRow): string {
  return (row.roles ?? []).map((r) => r.name).join('、') || TABLE_CELL_EMPTY;
}

export function buildPersonalPermissionMobileCrudConfig(params: {
  columns: CrudGridColumn<PersonalPermissionAdminRow>[];
  query: MobileCrudListConfig<PersonalPermissionAdminRow>['query'];
}): MobileCrudListConfig<PersonalPermissionAdminRow> {
  return buildMobileCrudFromColumns({
    columns: params.columns,
    defaultPageSize: 20,
    defaultSort: { field: 'id', order: 'desc' },
    query: params.query,
    rowKey: 'id',
    search: {
      placeholder: $t('permission.personalPermission.searchKeyword'),
    },
    selection: {
      enabled: true,
    },
  });
}

export function useGridFormSchema(): VbenFormSchema[] {
  return [
    {
      component: 'Input',
      componentProps: {
        class: 'w-full',
        placeholder: $t('permission.admin.searchUsername'),
      },
      fieldName: 'username',
      hideOnMobile: true,
      inKeywordSearch: true,
      label: $t('permission.admin.username'),
    },
    {
      component: 'Input',
      componentProps: {
        class: 'w-full',
        placeholder: $t('permission.admin.searchName'),
      },
      fieldName: 'name',
      hideOnMobile: true,
      inKeywordSearch: true,
      label: $t('permission.admin.name'),
    },
    {
      component: 'Input',
      componentProps: {
        class: 'w-full',
        placeholder: $t('permission.admin.searchMobile'),
      },
      fieldName: 'mobile',
      label: $t('permission.admin.mobile'),
    },
    {
      component: 'ApiTreeSelect',
      componentProps: {
        allowClear: true,
        api: async () => mapDeptForTreeSelect(await fetchDepartmentOptionsTree()),
        class: 'w-full',
        fieldNames: { children: 'children', label: 'label', value: 'value' },
        placeholder: $t('permission.admin.searchDept'),
        treeIcon: false,
        treeLine: false,
      },
      fieldName: 'dept_id',
      label: $t('permission.admin.dept'),
    },
    {
      component: 'Select',
      componentProps: {
        allowClear: true,
        class: 'w-full',
        options: [
          {
            label: $t('permission.personalPermission.overrideYes'),
            value: '1',
          },
          {
            label: $t('permission.personalPermission.overrideNo'),
            value: '0',
          },
        ],
        placeholder: $t('permission.personalPermission.hasOverride'),
      },
      fieldName: 'has_override',
      label: $t('permission.personalPermission.hasOverride'),
    },
  ];
}

export function useColumns(
  onActionClick: OnActionClickFn<PersonalPermissionAdminRow>,
  access: PersonalPermissionAccessChecker,
): CrudGridColumn<PersonalPermissionAdminRow>[] {
  return [
    {
      align: 'center',
      fixed: 'left',
      type: 'checkbox',
      width: 48,
    },
    { field: 'id', sortable: true, title: 'ID', width: 72 },
    {
      field: 'username',
      minWidth: 130,
      sortable: true,
      title: $t('permission.admin.username'),
    },
    {
      field: 'nickname',
      formatter: ({ row }: { row: PersonalPermissionAdminRow }) =>
        row.nickname || row.real_name || TABLE_CELL_EMPTY,
      minWidth: 120,
      sortable: true,
      title: $t('permission.admin.nickname'),
    },
    {
      field: 'mobile',
      formatter: ({ cellValue }: { cellValue: string | null }) =>
        cellValue || TABLE_CELL_EMPTY,
      minWidth: 130,
      title: $t('permission.admin.mobile'),
    },
    {
      field: 'dept_id',
      formatter: ({ row }: { row: PersonalPermissionAdminRow }) =>
        row.department?.name ?? TABLE_CELL_EMPTY,
      minWidth: 130,
      sortable: true,
      title: $t('permission.admin.dept'),
    },
    {
      field: 'roles',
      formatter: ({ row }: { row: PersonalPermissionAdminRow }) =>
        formatAdminRoles(row),
      minWidth: 160,
      slots: { default: 'roles' },
      title: $t('permission.admin.roles'),
    },
    {
      field: 'personal_perm',
      minWidth: 130,
      mobile: {
        format: (row) => formatPersonalPermText(row),
      },
      slots: { default: 'personal_perm' },
      title: $t('permission.personalPermission.title'),
    },
    {
      field: 'updated_at',
      formatter: ({ row }: { row: PersonalPermissionAdminRow }) =>
        row.updated_at ? formatDateTime(row.updated_at) : TABLE_CELL_EMPTY,
      minWidth: 170,
      sortable: true,
      title: $t('permission.admin.updatedAt'),
    },
    {
      align: 'center',
      cellRender: {
        attrs: {
          nameField: 'username',
          nameTitle: $t('permission.admin.entity'),
          onClick: onActionClick,
        },
        name: 'CellOperation',
        options: [
          {
            code: 'config',
            show: () => access.can(PERSONAL_PERMISSION_PERMISSIONS.CONFIG),
            text: $t('permission.personalPermission.configAction'),
            type: 'link',
          },
        ],
      },
      fixed: 'right',
      title: $t('crud.columnActions'),
      width: 110,
    },
  ] as CrudGridColumn<PersonalPermissionAdminRow>[];
}
