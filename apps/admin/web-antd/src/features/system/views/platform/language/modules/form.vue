<script lang="ts" setup>
import type { LanguageDirection, LanguageRow } from '#/features/system/api/language';

import { computed, ref } from 'vue';

import { useVbenDrawer, useVbenModal } from '@vben/common-ui';
import { usePreferences } from '@vben/preferences';

import { message } from 'ant-design-vue';

import { useVbenForm } from '#/adapter/form';
import { ensureActiveLanguages } from '#/composables/use-active-languages';
import {
  createLanguage,
  fetchLanguage,
  fetchLanguageOptions,
  updateLanguage,
} from '#/features/system/api/language';
import { $t } from '#/locales';

import {
  buildFallbackLanguageOptions,
  buildLanguageFormSchema,
} from '../data';

const emits = defineEmits<{ success: [] }>();
const { isMobile } = usePreferences();

const editingId = ref<number | null>(null);
const editingLockVersion = ref<number>(0);
let requestSeq = 0;

const [Form, formApi] = useVbenForm({
  commonConfig: {
    componentProps: { class: 'w-full' },
    labelClass: 'justify-start',
  },
  layout: 'vertical',
  schema: buildLanguageFormSchema(),
  showDefaultActions: false,
  wrapperClass: 'grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1',
});

const formTitle = computed(() =>
  editingId.value
    ? $t('system.language.editTitle')
    : $t('system.language.createTitle'),
);

type PopupApi = {
  close: () => void;
  getData: <T = Record<string, never>>() => T;
  lock: () => void;
  open: () => void;
  setData: <T>(data: T) => void;
  setState: (state: Record<string, unknown>) => void;
  unlock: () => void;
};

interface FormValues {
  code: string;
  direction: LanguageDirection;
  enabled: number;
  fallback_code?: string;
  is_default: number;
  is_required: number;
  laravel_locale?: string;
  name: string;
  native_name: string;
  portal_enabled: number;
  sort?: number;
}

async function handleConfirm(popupApi: PopupApi) {
  const { valid } = await formApi.validate();
  if (!valid) return;

  const values = (await formApi.getValues()) as FormValues;
  const payload = {
    code: values.code.trim(),
    direction: values.direction || 'ltr',
    enabled: Number(values.enabled ?? 1) as 0 | 1,
    fallback_code: values.fallback_code?.trim() || null,
    is_default: Number(values.is_default ?? 0) as 0 | 1,
    is_required: Number(values.is_required ?? 0) as 0 | 1,
    laravel_locale: values.laravel_locale?.trim() || null,
    name: values.name.trim(),
    native_name: values.native_name.trim(),
    portal_enabled: Number(values.portal_enabled ?? 0) as 0 | 1,
    sort: Number(values.sort ?? 0),
  };

  popupApi.lock();
  try {
    if (editingId.value) {
      await updateLanguage(editingId.value, {
        ...payload,
        lock_version: editingLockVersion.value,
      });
      message.success($t('crud.saved'));
    } else {
      await createLanguage(payload);
      message.success($t('crud.created'));
    }
    void ensureActiveLanguages(true);
    popupApi.close();
    emits('success');
  } finally {
    popupApi.unlock();
  }
}

function updateFallbackSelectOptions(
  items: Awaited<ReturnType<typeof fetchLanguageOptions>>,
  excludeCode?: string,
) {
  formApi.updateSchema([
    {
      componentProps: {
        allowClear: true,
        class: 'w-full',
        optionFilterProp: 'label',
        options: buildFallbackLanguageOptions(items, excludeCode),
        placeholder: $t('system.language.fallbackCodePlaceholder'),
        showSearch: true,
      },
      fieldName: 'fallback_code',
    },
  ]);
}

function handleOpenChange(popupApi: PopupApi, isOpen: boolean) {
  if (!isOpen) return;
  const data = popupApi.getData<LanguageRow | Record<string, never>>();
  editingId.value = data && 'id' in data ? Number(data.id) : null;
  if (editingId.value) {
    popupApi.setState({ loading: true });
  } else {
    const seq = ++requestSeq;
    editingLockVersion.value = 0;
    void formApi.resetForm();
    void formApi.setValues({
      direction: 'ltr',
      enabled: 1,
      fallback_code: undefined,
      is_default: 0,
      is_required: 0,
      portal_enabled: 0,
      sort: 0,
    });
    void fetchLanguageOptions({ include_disabled: 1 }).then((options) => {
      if (seq !== requestSeq) return;
      updateFallbackSelectOptions(options);
    });
  }
}

async function handleOpened(popupApi: PopupApi) {
  if (!editingId.value) return;
  const seq = ++requestSeq;
  try {
    const [detail, options] = await Promise.all([
      fetchLanguage(editingId.value),
      fetchLanguageOptions({ include_disabled: 1 }),
    ]);
    if (seq !== requestSeq) return;
    editingLockVersion.value = Number(detail.lock_version ?? 0);
    updateFallbackSelectOptions(options, detail.code);
    await formApi.setValues({
      code: detail.code,
      direction: detail.direction,
      enabled: detail.enabled,
      fallback_code: detail.fallback_code || undefined,
      is_default: detail.is_default,
      is_required: detail.is_required,
      laravel_locale: detail.laravel_locale || '',
      name: detail.name,
      native_name: detail.native_name,
      portal_enabled: detail.portal_enabled,
      sort: detail.sort,
    });
  } finally {
    if (seq === requestSeq) {
      popupApi.setState({ loading: false });
    }
  }
}

const [Modal, modalApi] = useVbenModal({
  class: 'w-[640px]',
  closeOnClickModal: false,
  onConfirm: () => handleConfirm(modalApi),
  onOpenChange: (isOpen: boolean) => handleOpenChange(modalApi, isOpen),
  onOpened: () => handleOpened(modalApi),
});

const [Drawer, drawerApi] = useVbenDrawer({
  class: 'w-full max-w-[100vw]',
  closeOnClickModal: false,
  onConfirm: () => handleConfirm(drawerApi),
  onOpenChange: (isOpen: boolean) => handleOpenChange(drawerApi, isOpen),
  onOpened: () => handleOpened(drawerApi),
});

function open(data: LanguageRow | Record<string, never> = {}) {
  const api = isMobile.value ? drawerApi : modalApi;
  api.setData(data).open();
}

defineExpose({ open });
</script>

<template>
  <Drawer v-if="isMobile" :title="formTitle">
    <Form />
  </Drawer>
  <Modal v-else :title="formTitle">
    <Form />
  </Modal>
</template>
