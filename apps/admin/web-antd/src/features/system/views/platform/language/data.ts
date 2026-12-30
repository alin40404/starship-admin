import type { VbenFormSchema } from '#/adapter/form';
import type {
  CrudGridColumn,
  MobileCrudListConfig,
} from '#/adapter/mobile-list';
import type { OnActionClickFn } from '#/adapter/vxe-table';
import type {
  LanguageOptionItem,
  LanguageRow,
} from '#/features/system/api/language';

import { h } from 'vue';

import { formatDateTime } from '@vben/utils';

import { Tag } from 'ant-design-vue';

import { buildMobileCrudFromColumns } from '#/adapter/mobile-list';
import { TABLE_CELL_EMPTY } from '#/constants/table';
import { LANGUAGE_PERMISSIONS } from '#/features/system/constants/language-permissions';
import { $t } from '#/locales';

export type AccessChecker = { can: (code: string) => boolean };

function getDirectionOptions() {
  return [
    { label: $t('system.language.directionLtr'), value: 'ltr' },
    { label: $t('system.language.directionRtl'), value: 'rtl' },
  ];
}

function getStatusOptions() {
  return [
    { label: $t('system.shared.status.enable'), value: 1 },
    { label: $t('system.shared.status.disable'), value: 0 },
  ];
}

function getPortalOptions() {
  return [
    { label: $t('system.language.portalVisible'), value: 1 },
    { label: $t('system.language.portalHidden'), value: 0 },
  ];
}

export function buildFallbackLanguageOptions(
  items: LanguageOptionItem[],
  excludeCode?: string,
) {
  const disabledLabel = $t('system.shared.status.disabled');
  return items
    .filter((item) => !excludeCode || item.value !== excludeCode)
    .map((item) => {
      const displayName = item.name || item.label || item.value;
      const suffix = item.enabled === 0 ? ` [${disabledLabel}]` : '';
      return {
        label: `${displayName} (${item.value})${suffix}`,
        value: item.value,
      };
    });
}

export function useGridFormSchema(): VbenFormSchema[] {
  return [
    {
      component: 'Input',
      componentProps: {
        class: 'w-full',
        placeholder: $t('system.language.searchKeyword'),
      },
      fieldName: 'keyword',
      inKeywordSearch: true,
      label: $t('system.language.keyword'),
    },
    {
      component: 'Select',
      componentProps: {
        allowClear: true,
        class: 'w-full',
        options: getDirectionOptions(),
        placeholder: $t('system.language.direction'),
      },
      fieldName: 'direction',
      label: $t('system.language.direction'),
    },
    {
      component: 'Select',
      componentProps: {
        allowClear: true,
        class: 'w-full',
        options: getStatusOptions(),
        placeholder: $t('system.language.enabled'),
      },
      fieldName: 'enabled',
      label: $t('system.language.enabled'),
    },
    {
      component: 'Select',
      componentProps: {
        allowClear: true,
        class: 'w-full',
        options: getPortalOptions(),
        placeholder: $t('system.language.portalEnabled'),
      },
      fieldName: 'portal_enabled',
      label: $t('system.language.portalEnabled'),
    },
  ];
}

export function buildLanguageFormSchema(): VbenFormSchema[] {
  return [
    {
      component: 'Input',
      componentProps: {
        maxlength: 16,
        placeholder: $t('system.language.codePlaceholder'),
      },
      fieldName: 'code',
      label: $t('system.language.code'),
      rules: 'required',
    },
    {
      component: 'Input',
      componentProps: {
        maxlength: 16,
        placeholder: $t('system.language.laravelLocalePlaceholder'),
      },
      fieldName: 'laravel_locale',
      help: $t('system.language.laravelLocaleHelp'),
      label: $t('system.language.laravelLocale'),
    },
    {
      component: 'Input',
      componentProps: {
        maxlength: 64,
        placeholder: $t('system.language.namePlaceholder'),
      },
      fieldName: 'name',
      label: $t('system.language.name'),
      rules: 'required',
    },
    {
      component: 'Input',
      componentProps: {
        maxlength: 64,
        placeholder: $t('system.language.nativeNamePlaceholder'),
      },
      fieldName: 'native_name',
      label: $t('system.language.nativeName'),
      rules: 'required',
    },
    {
      component: 'Select',
      componentProps: {
        class: 'w-full',
        options: getDirectionOptions(),
      },
      defaultValue: 'ltr',
      fieldName: 'direction',
      label: $t('system.language.direction'),
      rules: 'required',
    },
    {
      component: 'Select',
      componentProps: {
        allowClear: true,
        class: 'w-full',
        optionFilterProp: 'label',
        options: [],
        placeholder: $t('system.language.fallbackCodePlaceholder'),
        showSearch: true,
      },
      fieldName: 'fallback_code',
      label: $t('system.language.fallbackCode'),
    },
    {
      component: 'InputNumber',
      componentProps: { class: 'w-full', min: 0, precision: 0 },
      defaultValue: 0,
      fieldName: 'sort',
      label: $t('system.language.sort'),
    },
    {
      component: 'Switch',
      componentProps: {
        checkedChildren: $t('system.language.yes'),
        checkedValue: 1,
        class: 'w-auto',
        unCheckedChildren: $t('system.language.no'),
        unCheckedValue: 0,
      },
      defaultValue: 0,
      fieldName: 'is_default',
      label: $t('system.language.isDefault'),
    },
    {
      component: 'Switch',
      componentProps: {
        checkedChildren: $t('system.language.required'),
        checkedValue: 1,
        class: 'w-auto',
        unCheckedChildren: $t('system.language.optional'),
        unCheckedValue: 0,
      },
      defaultValue: 0,
      fieldName: 'is_required',
      label: $t('system.language.isRequired'),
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
      fieldName: 'enabled',
      label: $t('system.language.enabled'),
    },
    {
      component: 'Switch',
      componentProps: {
        checkedChildren: $t('system.language.portalVisible'),
        checkedValue: 1,
        class: 'w-auto',
        unCheckedChildren: $t('system.language.portalHidden'),
        unCheckedValue: 0,
      },
      defaultValue: 0,
      fieldName: 'portal_enabled',
      help: $t('system.language.portalEnabledHelp'),
      label: $t('system.language.portalEnabled'),
    },
  ];
}

export function useColumns(
  onActionClick: OnActionClickFn<LanguageRow>,
  access: AccessChecker,
  onStatusBeforeChange: (newVal: number, row: LanguageRow) => Promise<boolean>,
  onPortalBeforeChange: (newVal: number, row: LanguageRow) => Promise<boolean>,
): CrudGridColumn<LanguageRow>[] {
  const canEdit = access.can(LANGUAGE_PERMISSIONS.UPDATE);
  const canDelete = access.can(LANGUAGE_PERMISSIONS.DELETE);
  const canSort = access.can(LANGUAGE_PERMISSIONS.SORT);
  const canStatus = access.can(LANGUAGE_PERMISSIONS.STATUS);

  return [
    { align: 'center', fixed: 'left', type: 'checkbox', width: 48 },
    {
      field: 'code',
      minWidth: 110,
      sortable: true,
      title: $t('system.language.code'),
    },
    {
      field: 'laravel_locale',
      minWidth: 115,
      title: $t('system.language.laravelLocale'),
    },
    {
      field: 'name',
      minWidth: 120,
      title: $t('system.language.name'),
    },
    {
      field: 'native_name',
      minWidth: 130,
      title: $t('system.language.nativeName'),
    },
    {
      align: 'center',
      field: 'direction',
      formatter: ({ cellValue }: { cellValue: unknown }) =>
        cellValue === 'rtl' ? 'RTL' : 'LTR',
      minWidth: 90,
      title: $t('system.language.direction'),
    },
    {
      align: 'center',
      field: 'fallback_code',
      formatter: ({ cellValue }: { cellValue: unknown }) =>
        typeof cellValue === 'string' && cellValue.trim()
          ? cellValue
          : TABLE_CELL_EMPTY,
      minWidth: 100,
      title: $t('system.language.fallbackCode'),
    },
    {
      align: 'center',
      field: 'is_default',
      minWidth: 95,
      slots: {
        default: ({ row }: { row: LanguageRow }) =>
          row.is_default === 1
            ? h(Tag, { color: 'success' }, () => $t('system.language.defaultTag'))
            : TABLE_CELL_EMPTY,
      },
      sortable: true,
      title: $t('system.language.isDefault'),
    },
    {
      align: 'center',
      field: 'is_required',
      minWidth: 95,
      slots: {
        default: ({ row }: { row: LanguageRow }) =>
          row.is_required === 1
            ? h(Tag, { color: 'warning' }, () => $t('system.language.required'))
            : h(Tag, {}, () => $t('system.language.optional')),
      },
      title: $t('system.language.isRequired'),
    },
    {
      align: 'center',
      className: canSort ? 'language-sort-editable-col' : undefined,
      editRender: canSort
        ? {
            events: {
              keydown(
                params: { $table: { clearEdit: () => Promise<unknown> } },
                event: KeyboardEvent,
              ) {
                if (event.key !== 'Enter') {
                  return;
                }
                event.preventDefault();
                (event.target as HTMLElement | null)?.blur?.();
                void params.$table.clearEdit();
              },
            },
            name: 'VxeNumberInput',
            props: {
              min: 0,
              type: 'integer',
            },
          }
        : undefined,
      field: 'sort',
      minWidth: 100,
      sortable: true,
      title: $t('system.language.sort'),
    },
    {
      align: 'center',
      cellRender: {
        attrs: {
          beforeChange: (newVal: number, row: LanguageRow) =>
            onStatusBeforeChange(newVal, row),
          getSwitchProps: (row: LanguageRow) => ({
            disabled: !canStatus || row.is_default === 1,
          }),
        },
        name: 'CellSwitch',
        props: {
          checkedChildren: $t('system.shared.status.enabled'),
          checkedValue: 1,
          unCheckedChildren: $t('system.shared.status.disabled'),
          unCheckedValue: 0,
        },
      },
      field: 'enabled',
      minWidth: 110,
      sortable: true,
      title: $t('system.language.enabled'),
    },
    {
      align: 'center',
      cellRender: {
        attrs: {
          beforeChange: (newVal: number, row: LanguageRow) =>
            onPortalBeforeChange(newVal, row),
          getSwitchProps: (row: LanguageRow) => ({
            disabled: !canStatus || row.is_default === 1 || row.enabled === 0,
          }),
        },
        name: 'CellSwitch',
        props: {
          checkedChildren: $t('system.language.portalVisible'),
          checkedValue: 1,
          unCheckedChildren: $t('system.language.portalHidden'),
          unCheckedValue: 0,
        },
      },
      field: 'portal_enabled',
      minWidth: 115,
      sortable: true,
      title: $t('system.language.portalEnabled'),
    },
    {
      field: 'created_at',
      formatter: ({ cellValue }: { cellValue: unknown }) =>
        formatDateTime(cellValue as string) || TABLE_CELL_EMPTY,
      minWidth: 165,
      sortable: true,
      title: $t('system.language.createdAt'),
    },
    {
      align: 'center',
      cellRender: {
        attrs: {
          nameField: 'name',
          nameTitle: $t('system.language.entity'),
          onClick: onActionClick,
        },
        name: 'CellOperation',
        options: [
          {
            code: 'edit',
            show: () => canEdit,
            text: $t('common.edit'),
            type: 'link',
          },
          {
            code: 'delete',
            danger: true,
            show: (row: LanguageRow) => canDelete && row.is_default !== 1,
            text: $t('common.delete'),
            type: 'link',
          },
        ],
      },
      field: 'operation',
      fixed: 'right',
      minWidth: 130,
      title: $t('system.language.operation'),
    },
  ];
}

export function buildLanguageMobileCrudConfig(options: {
  columns: CrudGridColumn<LanguageRow>[];
  query: MobileCrudListConfig<LanguageRow>['query'];
}): MobileCrudListConfig<LanguageRow> {
  return buildMobileCrudFromColumns<LanguageRow>({
    columns: options.columns,
    defaultPageSize: 20,
    query: options.query,
    rowKey: 'id',
    search: {
      keywordFields: ['code', 'laravel_locale', 'name', 'native_name'],
      placeholder: $t('system.language.searchKeyword'),
    },
  });
}
