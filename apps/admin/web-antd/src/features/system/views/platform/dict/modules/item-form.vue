<script lang="ts" setup>
import type {
  DictItemRow,
  DictItemSavePayload,
  DictTypeRow,
} from '#/features/system/api/dict';

import { computed, ref } from 'vue';

import { useVbenModal } from '@vben/common-ui';

import { $t } from '@vben/locales';

import { message } from 'ant-design-vue';

import { useVbenForm } from '#/adapter/form';
import I18nInput from '#/components/i18n-input/index.vue';
import {
  ensureActiveLanguages,
  useActiveLanguages,
} from '#/composables/use-active-languages';
import { createDictItem, updateDictItem } from '#/features/system/api/dict';

import { buildDictItemFormSchema } from '../data';

const emits = defineEmits<{ success: [] }>();
const { activeLanguages } = useActiveLanguages();

const activeType = ref<DictTypeRow | null>(null);
const editingItemId = ref<number | null>(null);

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
  schema: buildDictItemFormSchema(),
  showDefaultActions: false,
  wrapperClass: 'grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1',
});

const modalTitle = computed(() =>
  editingItemId.value
    ? $t('platform.dict.editItem')
    : $t('platform.dict.createItemTitle'),
);

const [Modal, modalApi] = useVbenModal({
  closeOnClickModal: false,
  confirmText: $t('platform.dict.save'),
  destroyOnClose: true,
  fullscreenButton: false,
  async onConfirm() {
    if (!activeType.value) return;
    await ensureActiveLanguages();
    const { valid } = await formApi.validate();
    if (!valid) return;

    const values = (await formApi.getValues()) as Omit<
      DictItemSavePayload,
      'dict_type_id'
    >;
    const i18n = values.i18n || {};
    const defCode = defaultLanguageCode();
    const derivedLabel =
      i18n[defCode]?.trim() ||
      Object.values(i18n)
        .find((v) => typeof v === 'string' && v.trim() !== '')
        ?.trim() ||
      '';
    const payload: DictItemSavePayload = {
      color: values.color?.trim() || null,
      dict_type_id: activeType.value.id,
      i18n,
      icon: values.icon?.trim() || null,
      label: derivedLabel,
      remark: values.remark,
      sort: values.sort,
      status: values.status,
      value: values.value,
    };

    modalApi.lock();
    try {
      if (!editingItemId.value) {
        await createDictItem(payload);
        message.success($t('crud.created'));
      } else {
        await updateDictItem(editingItemId.value, payload);
        message.success($t('crud.saved'));
      }
      modalApi.close();
      emits('success');
    } finally {
      modalApi.unlock();
    }
  },
  onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      editingItemId.value = null;
      activeType.value = null;
    }
  },
});

function open(type: DictTypeRow, item?: DictItemRow) {
  void ensureActiveLanguages();
  activeType.value = type;
  formApi.resetForm();
  const id = item?.id ?? null;
  editingItemId.value = id;
  formApi.setState({ schema: buildDictItemFormSchema(!!id) });

  if (id && item) {
    formApi.setValues({
      color: item.color || undefined,
      i18n: hydrateI18n(item.i18n, item.label),
      icon: item.icon ?? '',
      remark: item.remark ?? '',
      sort: item.sort ?? 0,
      status: item.status,
      value: item.value,
    }, false);
  } else {
    formApi.setValues({
      color: undefined,
      i18n: {},
      icon: '',
      remark: '',
      sort: 0,
      status: 1,
      value: '',
    });
  }

  modalApi.open();
}

defineExpose({ open });
</script>

<template>
  <Modal
    :title="modalTitle"
    class="w-full max-w-full md:w-[560px] md:max-w-[560px]"
  >
    <Form>
      <template #i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="100"
          @update:model-value="(val) => formApi.setFieldValue('i18n', val)"
        />
      </template>
    </Form>
  </Modal>
</template>
