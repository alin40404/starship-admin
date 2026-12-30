<script lang="ts" setup>
import type { DictTypeRow, DictTypeSavePayload } from '#/features/system/api/dict';

import { computed, ref } from 'vue';

import { useVbenDrawer, useVbenModal } from '@vben/common-ui';
import { $t } from '@vben/locales';
import { usePreferences } from '@vben/preferences';

import { message } from 'ant-design-vue';

import { useVbenForm } from '#/adapter/form';
import I18nInput from '#/components/i18n-input/index.vue';
import {
  ensureActiveLanguages,
  useActiveLanguages,
} from '#/composables/use-active-languages';
import { createDictType, updateDictType } from '#/features/system/api/dict';

import { buildDictTypeFormSchema } from '../data';

const emits = defineEmits<{ success: [] }>();

const { isMobile } = usePreferences();
const { activeLanguages } = useActiveLanguages();

const editingId = ref<number | null>(null);

function defaultLanguageCode() {
  return (
    activeLanguages.value.find((lang) => lang.is_default === 1)?.code || 'zh-CN'
  );
}

function hydrateI18n(
  map: Record<string, string> | null | undefined,
  fallback?: string,
) {
  const next = { ...(map || {}) };
  const text = fallback?.trim() ?? '';
  const defCode = defaultLanguageCode();
  if (text && !next[defCode]) {
    next[defCode] = text;
  }
  return next;
}

const [Form, formApi] = useVbenForm({
  commonConfig: {
    componentProps: { class: 'w-full' },
    labelClass: 'justify-start',
  },
  layout: 'vertical',
  schema: buildDictTypeFormSchema(),
  showDefaultActions: false,
  wrapperClass: 'grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1',
});

const formTitle = computed(() =>
  editingId.value
    ? $t('platform.dict.editDict')
    : $t('platform.dict.createDictTitle'),
);

type PopupApi = {
  close: () => void;
  getData: <T = Record<string, never>>() => T;
  lock: () => void;
  open: () => void;
  setData: <T>(data: T) => void;
  unlock: () => void;
};

async function handleConfirm(popupApi: PopupApi) {
  await ensureActiveLanguages();
  const { valid } = await formApi.validate();
  if (!valid) return;

  const rawValues = (await formApi.getValues()) as DictTypeSavePayload;
  const i18n = rawValues.i18n || {};
  const defCode = defaultLanguageCode();
  const derivedName =
    i18n[defCode]?.trim() ||
    Object.values(i18n).find((v) => typeof v === 'string' && v.trim() !== '')?.trim() ||
    '';
  const values: DictTypeSavePayload = {
    code: rawValues.code,
    i18n,
    name: derivedName,
    remark: rawValues.remark,
    status: rawValues.status,
  };
  popupApi.lock();
  try {
    if (!editingId.value) {
      await createDictType(values);
      message.success($t('crud.created'));
    } else {
      await updateDictType(editingId.value, values);
      message.success($t('crud.saved'));
    }
    popupApi.close();
    emits('success');
  } finally {
    popupApi.unlock();
  }
}

async function handleOpenChange(isOpen: boolean, popupApi: PopupApi) {
  if (!isOpen) return;
  void ensureActiveLanguages();
  formApi.resetForm();
  const data = popupApi.getData<DictTypeRow | Record<string, never>>();
  const id =
    data && typeof (data as DictTypeRow).id === 'number'
      ? (data as DictTypeRow).id
      : null;
  editingId.value = id;
  formApi.setState({ schema: buildDictTypeFormSchema(!!id) });

  if (id) {
    const row = data as DictTypeRow;
    formApi.setValues({
      code: row.code,
      i18n: hydrateI18n(row.i18n, row.name),
      remark: row.remark ?? '',
      status: row.status,
    }, false);
  } else {
    formApi.setValues({
      code: '',
      i18n: {},
      remark: '',
      status: 1,
    });
  }
}

const [Modal, modalApi] = useVbenModal({
  closeOnClickModal: false,
  destroyOnClose: true,
  fullscreenButton: false,
  async onConfirm() {
    await handleConfirm(modalApi as PopupApi);
  },
  async onOpenChange(isOpen: boolean) {
    await handleOpenChange(isOpen, modalApi as PopupApi);
  },
});

const [Drawer, drawerApi] = useVbenDrawer({
  closeOnClickModal: false,
  destroyOnClose: true,
  async onConfirm() {
    await handleConfirm(drawerApi as PopupApi);
  },
  async onOpenChange(isOpen: boolean) {
    await handleOpenChange(isOpen, drawerApi as PopupApi);
  },
});

function getActivePopupApi() {
  return (isMobile.value ? drawerApi : modalApi) as PopupApi;
}

function open(data: DictTypeRow | Record<string, never> = {}) {
  const api = getActivePopupApi();
  api.setData(data);
  api.open();
}

defineExpose({ open });
</script>

<template>
  <Modal
    v-if="!isMobile"
    :title="formTitle"
    class="w-full max-w-full md:w-[560px] md:max-w-[560px]"
  >
    <Form>
      <template #i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="100"
          :show-required="false"
          @update:model-value="(val) => formApi.setFieldValue('i18n', val)"
        />
      </template>
    </Form>
  </Modal>
  <Drawer v-else :title="formTitle" class="w-[560px]">
    <Form>
      <template #i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="100"
          :show-required="false"
          @update:model-value="(val) => formApi.setFieldValue('i18n', val)"
        />
      </template>
    </Form>
  </Drawer>
</template>
