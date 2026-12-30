<script lang="ts" setup>
import type {
  CategorySavePayload,
  CategoryTreeNode,
  CategoryTypeOption,
} from '#/features/system/api/category';

import type { UploadFile } from 'ant-design-vue/es/upload';

import { computed, reactive, ref, watch } from 'vue';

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
import {
  createCategory,
  fetchCategory,
  fetchCategoryOptionsTypes,
  updateCategory,
} from '#/features/system/api/category';
import { uploadAttachment } from '#/features/system/api/attachment';
import { validateUploadFile } from '#/utils/upload-policy';

import { buildFormSchema } from '../data';

const emits = defineEmits<{ success: [] }>();

const { isMobile } = usePreferences();
const { activeLanguages } = useActiveLanguages();

const editingId = ref<number | null>(null);
let requestSeq = 0;
const typeOptions = ref<CategoryTypeOption[]>([]);

function normalizeImageToFileList(image?: null | string): UploadFile[] {
  if (!image) {
    return [];
  }
  return [
    {
      name: 'image',
      status: 'done',
      uid: 'category-image-existing',
      url: image,
    },
  ];
}

function resolveImageUrl(files: unknown): string {
  const imageFiles = Array.isArray(files) ? files : [];
  const imageFile = imageFiles[0] as
    | { response?: { file_url?: string }; url?: string }
    | undefined;
  if (!imageFile) {
    return '';
  }
  return imageFile.response?.file_url ?? imageFile.url ?? '';
}

function onImageChange(_event: unknown) {}

async function onImageUpload(options: any) {
  const file = options?.file as File | undefined;
  if (!file) {
    options?.onError?.(new Error('missing file'));
    return;
  }

  const validationError = validateUploadFile(file, 'image');
  if (validationError) {
    message.error(validationError);
    options?.onError?.(new Error(validationError));
    return;
  }

  try {
    const row = await uploadAttachment(file);
    options?.onSuccess?.(row);
  } catch (error) {
    options?.onError?.(error);
    throw error;
  }
}

function refreshFormSchema() {
  formApi.setState({
    schema: buildFormSchema({
      excludeId: editingId.value ?? undefined,
      onImageChange,
      onImageUpload,
      onTypeChange: () => {
        formApi.setFieldValue('parent_id', 0);
      },
      typeOptions: typeOptions.value,
    }),
  });
}

const [Form, formApi] = useVbenForm(
  reactive({
    commonConfig: {
      componentProps: { class: 'w-full' },
      labelClass: 'justify-start',
    },
    layout: 'vertical' as const,
    schema: buildFormSchema({
      onImageChange,
      onImageUpload,
      onTypeChange: () => {
        formApi.setFieldValue('parent_id', 0);
      },
      typeOptions: [],
    }),
    showDefaultActions: false,
    wrapperClass: 'grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1',
  }) as any,
);

watch([editingId, typeOptions], () => {
  refreshFormSchema();
});

const formTitle = computed(() =>
  editingId.value
    ? $t('platform.category.editCategory')
    : $t('platform.category.createCategoryTitle'),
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

function defaultLanguageCode() {
  return (
    activeLanguages.value.find((lang) => lang.is_default === 1)?.code || 'zh-CN'
  );
}

function hydrateMap(
  map: Record<string, string> | undefined,
  fallback?: null | string,
): Record<string, string> {
  const next = { ...(map || {}) };
  const text = fallback?.trim() ?? '';
  const defCode = defaultLanguageCode();
  if (text && !next[defCode]) {
    next[defCode] = text;
  }
  return next;
}

async function handleConfirm(popupApi: PopupApi) {
  await ensureActiveLanguages();
  const { valid } = await formApi.validate();
  if (!valid) return;

  const rawValues = (await formApi.getValues()) as {
    description_i18n?: Record<string, string>;
    image?: unknown;
    keywords_i18n?: Record<string, string>;
    name_i18n?: Record<string, string>;
    parent_id?: number;
    slug: string;
    sort?: number;
    status?: CategorySavePayload['status'];
    type: string;
  };
  const payload: CategorySavePayload = {
    i18n: {
      description: rawValues.description_i18n || {},
      keywords: rawValues.keywords_i18n || {},
      name: rawValues.name_i18n || {},
    },
    image: resolveImageUrl(rawValues.image) || null,
    parent_id: rawValues.parent_id || 0,
    slug: rawValues.slug,
    sort: rawValues.sort ?? 0,
    status: rawValues.status ?? 'normal',
    type: rawValues.type,
  };

  popupApi.lock();
  try {
    if (!editingId.value) {
      await createCategory(payload);
      message.success($t('crud.created'));
    } else {
      await updateCategory(editingId.value, payload);
      message.success($t('crud.saved'));
    }
    popupApi.close();
    emits('success');
  } finally {
    popupApi.unlock();
  }
}

function handleOpenChange(isOpen: boolean, popupApi: PopupApi) {
  if (!isOpen) {
    requestSeq++;
    editingId.value = null;
    popupApi.setState({ loading: false });
    return;
  }

  void ensureActiveLanguages();
  formApi.resetForm();

  const data = popupApi.getData<
    CategoryTreeNode | { parent_id?: number; type?: string }
  >();
  const id =
    data && typeof (data as CategoryTreeNode).id === 'number'
      ? (data as CategoryTreeNode).id
      : null;
  editingId.value = id;

  if (id) {
    popupApi.setState({ loading: true });
  } else {
    const preset = data as { parent_id?: number; type?: string };
    refreshFormSchema();
    void formApi.setValues({
      description_i18n: {},
      image: [],
      keywords_i18n: {},
      name_i18n: {},
      parent_id: preset.parent_id ?? 0,
      slug: '',
      sort: 0,
      status: 'normal',
      type: preset.type ?? typeOptions.value[0]?.value ?? '',
    });
  }
}

async function handleOpened(popupApi: PopupApi) {
  const seq = ++requestSeq;
  try {
    if (typeOptions.value.length === 0) {
      const types = await fetchCategoryOptionsTypes();
      if (seq !== requestSeq) return;
      typeOptions.value = types;
    }
    await ensureActiveLanguages();
    if (seq !== requestSeq) return;
    refreshFormSchema();

    const id = editingId.value;
    if (!id) {
      const currentType = (await formApi.getValues())?.type;
      if (!currentType && typeOptions.value[0]?.value) {
        await formApi.setFieldValue('type', typeOptions.value[0].value);
      }
      return;
    }

    const detail = await fetchCategory(id);
    if (seq !== requestSeq) return;
    await formApi.setValues({
      description_i18n: hydrateMap(detail.i18n?.description, detail.description),
      image: normalizeImageToFileList(detail.image),
      keywords_i18n: hydrateMap(detail.i18n?.keywords, detail.keywords),
      name_i18n: hydrateMap(detail.i18n?.name, detail.name),
      parent_id: detail.parent_id ?? 0,
      slug: detail.slug,
      sort: detail.sort ?? 0,
      status: detail.status,
      type: detail.type,
    }, false);
  } finally {
    if (seq === requestSeq) {
      popupApi.setState({ loading: false });
    }
  }
}

const [Modal, modalApi] = useVbenModal({
  closeOnClickModal: false,
  destroyOnClose: true,
  fullscreenButton: false,
  async onConfirm() {
    await handleConfirm(modalApi as PopupApi);
  },
  onOpenChange(isOpen: boolean) {
    handleOpenChange(isOpen, modalApi as PopupApi);
  },
  async onOpened() {
    await handleOpened(modalApi as PopupApi);
  },
});

const [Drawer, drawerApi] = useVbenDrawer({
  closeOnClickModal: false,
  destroyOnClose: true,
  async onConfirm() {
    await handleConfirm(drawerApi as PopupApi);
  },
  onOpenChange(isOpen: boolean) {
    handleOpenChange(isOpen, drawerApi as PopupApi);
  },
  async onOpened() {
    await handleOpened(drawerApi as PopupApi);
  },
});

function getActivePopupApi() {
  return (isMobile.value ? drawerApi : modalApi) as PopupApi;
}

function open(
  data: CategoryTreeNode | { parent_id?: number; type?: string } = {},
) {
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
    class="w-full max-w-full md:w-[720px] md:max-w-[720px]"
  >
    <div
      class="mb-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
    >
      {{ $t('platform.category.typeHint') }}
    </div>
    <Form>
      <template #name_i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="100"
          @update:model-value="(val) => formApi.setFieldValue('name_i18n', val)"
        />
      </template>
      <template #keywords_i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="255"
          :show-required="false"
          @update:model-value="
            (val) => formApi.setFieldValue('keywords_i18n', val)
          "
        />
      </template>
      <template #description_i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="255"
          :rows="4"
          :show-required="false"
          type="textarea"
          @update:model-value="
            (val) => formApi.setFieldValue('description_i18n', val)
          "
        />
      </template>
    </Form>
  </Modal>
  <Drawer v-else :title="formTitle" class="w-full">
    <div
      class="mb-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
    >
      {{ $t('platform.category.typeHint') }}
    </div>
    <Form>
      <template #name_i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="100"
          @update:model-value="(val) => formApi.setFieldValue('name_i18n', val)"
        />
      </template>
      <template #keywords_i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="255"
          :show-required="false"
          @update:model-value="
            (val) => formApi.setFieldValue('keywords_i18n', val)
          "
        />
      </template>
      <template #description_i18n="slotProps">
        <I18nInput
          :model-value="(slotProps.modelValue as Record<string, string>) || {}"
          :maxlength="255"
          :rows="4"
          :show-required="false"
          type="textarea"
          @update:model-value="
            (val) => formApi.setFieldValue('description_i18n', val)
          "
        />
      </template>
    </Form>
  </Drawer>
</template>
