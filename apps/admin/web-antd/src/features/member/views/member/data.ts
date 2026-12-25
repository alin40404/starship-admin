import type { VbenFormSchema } from '#/adapter/form';
import type {
  CrudGridColumn,
  MobileCrudListConfig,
} from '#/adapter/mobile-list';
import { buildMobileCrudFromColumns } from '#/adapter/mobile-list';
import type { OnActionClickFn } from '#/adapter/vxe-table';

import type { MemberRow } from '#/features/member/api';
import { TABLE_CELL_EMPTY } from '#/constants/table';
import { MEMBER_PERMISSIONS } from '#/features/member/constants/member-permissions';
import { $t } from '#/locales';
import { formatDateTime } from '@vben/utils';

export type MemberAccessChecker = {
  can: (code: string) => boolean;
};

function getStatusSelectOptions() {
  return [
    { label: $t('system.shared.status.enable'), value: 1 },
    { label: $t('system.shared.status.disable'), value: 0 },
  ];
}

export function useGridFormSchema(): VbenFormSchema[] {
  return [
    {
      component: 'Input',
      componentProps: {
        class: 'w-full',
        placeholder: $t('member.username'),
      },
      fieldName: 'username',
      inKeywordSearch: true,
      label: $t('member.username'),
    },
    {
      component: 'Input',
      componentProps: {
        class: 'w-full',
        placeholder: $t('member.mobile'),
      },
      fieldName: 'mobile',
      inKeywordSearch: true,
      label: $t('member.mobile'),
    },
    {
      component: 'Select',
      componentProps: {
        allowClear: true,
        class: 'w-full',
        options: getStatusSelectOptions(),
        placeholder: $t('org.shared.statusPlaceholder'),
      },
      fieldName: 'status',
      label: $t('org.shared.status'),
    },
  ];
}

export function buildMemberFormSchema(isEdit: boolean): VbenFormSchema[] {
  return [
    {
      component: 'Input',
      fieldName: 'username',
      label: $t('member.username'),
      rules: 'required',
    },
    {
      component: 'InputPassword',
      componentProps: {
        class: 'w-full',
        placeholder: isEdit ? $t('member.passwordKeepEmpty') : undefined,
      },
      fieldName: 'password',
      help: isEdit ? $t('member.passwordKeepEmpty') : undefined,
      label: $t('member.password'),
      rules: isEdit ? undefined : 'required',
    },
    {
      component: 'Input',
      fieldName: 'nickname',
      label: $t('member.nickname'),
    },
    {
      component: 'Input',
      fieldName: 'email',
      label: $t('member.email'),
    },
    {
      component: 'Input',
      fieldName: 'mobile',
      label: $t('member.mobile'),
    },
    {
      component: 'Switch',
      componentProps: {
        checkedChildren: $t('system.shared.status.enable'),
        checkedValue: 1,
        class: 'w-auto',
        unCheckedChildren: $t('system.shared.status.disable'),
        unCheckedValue: 0,
      },
      defaultValue: 1,
      fieldName: 'status',
      label: $t('org.shared.status'),
    },
    {
      component: 'Textarea',
      componentProps: { rows: 4 },
      fieldName: 'remark',
      label: $t('org.shared.remark'),
      formItemClass: 'col-span-full',
    },
  ];
}

export function buildMemberMobileCrudConfig(params: {
  columns: CrudGridColumn<MemberRow>[];
  query: MobileCrudListConfig<MemberRow>['query'];
}): MobileCrudListConfig<MemberRow> {
  return buildMobileCrudFromColumns({
    columns: params.columns,
    defaultPageSize: 20,
    query: params.query,
    rowKey: 'id',
    search: {
      keywordFields: ['username', 'nickname', 'mobile', 'email'],
      placeholder: $t('member.searchKeyword'),
    },
  });
}

export function useColumns(
  onActionClick: OnActionClickFn<MemberRow>,
  access: MemberAccessChecker,
  onStatusBeforeChange: (newVal: number, row: MemberRow) => Promise<boolean>,
): CrudGridColumn<MemberRow>[] {
  const canStatus = access.can(MEMBER_PERMISSIONS.STATUS);

  return [
    {
      align: 'center',
      fixed: 'left',
      type: 'checkbox',
      width: 48,
    },
    { field: 'id', sortable: true, title: 'ID', width: 72 },
    {
      align: 'left',
      field: 'username',
      minWidth: 120,
      sortable: true,
      title: $t('member.username'),
    },
    {
      field: 'nickname',
      formatter: ({ cellValue }) => cellValue ?? TABLE_CELL_EMPTY,
      minWidth: 120,
      title: $t('member.nickname'),
    },
    {
      field: 'mobile',
      formatter: ({ cellValue }) => cellValue ?? TABLE_CELL_EMPTY,
      minWidth: 120,
      title: $t('member.mobile'),
    },
    {
      field: 'email',
      formatter: ({ cellValue }) => cellValue ?? TABLE_CELL_EMPTY,
      minWidth: 160,
      title: $t('member.email'),
    },
    {
      field: 'status',
      sortable: true,
      title: $t('org.shared.status'),
      width: 100,
      cellRender: {
        attrs: {
          async beforeChange(newVal: unknown, row: MemberRow) {
            return onStatusBeforeChange(newVal as number, row);
          },
          getSwitchProps: () => ({
            disabled: !canStatus,
          }),
        },
        name: 'CellSwitch',
      },
    },
    {
      field: 'last_login_at',
      formatter: ({ row }: { row: MemberRow }) =>
        row.last_login_at
          ? formatDateTime(row.last_login_at)
          : TABLE_CELL_EMPTY,
      minWidth: 170,
      sortable: true,
      title: $t('member.lastLoginAt'),
    },
    {
      field: 'created_at',
      formatter: ({ row }: { row: MemberRow }) =>
        row.created_at ? formatDateTime(row.created_at) : TABLE_CELL_EMPTY,
      minWidth: 170,
      sortable: true,
      title: $t('member.createdAt'),
    },
    {
      align: 'center',
      cellRender: {
        attrs: {
          nameField: 'username',
          nameTitle: $t('member.entity'),
          onClick: onActionClick,
        },
        name: 'CellOperation',
        options: [
          {
            code: 'edit',
            show: () => access.can(MEMBER_PERMISSIONS.UPDATE),
            text: $t('common.edit'),
            type: 'link',
          },
          {
            code: 'delete',
            show: () => access.can(MEMBER_PERMISSIONS.DELETE),
            text: $t('common.delete'),
            type: 'link',
          },
        ],
      },
      field: 'operation',
      fixed: 'right',
      title: $t('crud.columnActions'),
      width: 140,
    },
  ];
}
