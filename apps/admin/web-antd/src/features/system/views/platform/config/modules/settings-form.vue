<script lang="ts" setup>
import type { ConfigRow } from '#/features/system/api/config';

import { computed, onMounted, ref, useTemplateRef, watch } from 'vue';

import { useElementSize } from '@vueuse/core';
import { $t } from '@vben/locales';
import {
  Form,
  Input,
  InputNumber,
  message,
  Select,
  Spin,
  Switch,
  Button,
} from 'ant-design-vue';
import type { DefaultOptionType } from 'ant-design-vue/es/select';

import {
  batchUpsertConfigs,
  fetchConfigs,
  testMailConfig,
  testSmsConfig,
} from '#/features/system/api/config';
import { fetchDictOptions } from '#/features/system/api/dict';
import { uploadAttachment } from '#/features/system/api/attachment';
import { PictureUploadField } from '#/components/picture-upload-field';
import I18nInput from '#/components/i18n-input/index.vue';
import {
  ensureActiveLanguages,
  useActiveLanguages,
} from '#/composables/use-active-languages';
import { useUserStore } from '@vben/stores';
import { preferences } from '@vben/preferences';
import type { UploadFile } from 'ant-design-vue/es/upload';

import { validateUploadFile } from '#/utils/upload-policy';

import {
  configFieldLabel,
  configFieldRemark,
  CONFIG_PICTURE_UPLOAD_KEYS,
  getConfigSelectOptions,
  isPictureUploadField,
  isHomePathSelectField,
  isStorageFieldVisible,
  mapMenuTreeForHomePathCascader,
  mergeLegacyHomePathCascaderOption,
  mergeSiteTimezoneSelectOptions,
  SITE_FIXED_PAGE_KEY,
  SITE_TIMEZONE_KEY,
  STORAGE_DRIVER_KEY,
  type HomePathCascaderOption,
} from '../data';
import { mapDictItemOptions, DICT_TYPE_CODE } from '#/features/system/views/platform/dict/i18n';
import { applySiteBranding } from '#/utils/site-branding';
import { initAdminRuntimeConfig } from '#/utils/admin-runtime-config';
import { fetchMenuOptionsTree } from '#/features/system/api/menu';
import HomePathCascader from './home-path-cascader.vue';

const props = defineProps<{
  canManage: boolean;
  groupName: string;
}>();

const emit = defineEmits<{
  baseVersion: [version: string];
}>();

const scrollWrapRef = useTemplateRef<HTMLElement>('scrollWrapRef');
const { height: scrollWrapHeight } = useElementSize(scrollWrapRef);

const loading = ref(false);
const saving = ref(false);
const { activeLanguages } = useActiveLanguages();
const rows = ref<ConfigRow[]>([]);
const draftValues = ref<Record<string, string>>({});
const pictureFileLists = ref<Record<string, UploadFile[]>>({});
const homePathCascaderOptions = ref<HomePathCascaderOption[]>([]);
const siteTimezoneOptions = ref<{ label: string; value: string }[]>([]);
const smsTestMobile = ref('');
const smsTesting = ref(false);
const mailTestEmail = ref('');
const mailTesting = ref(false);

const scrollStyle = computed(() => ({
  height: `${Math.max(Math.floor(scrollWrapHeight.value), 280)}px`,
  overflowY: 'auto' as const,
}));

const fieldControlClass = 'config-field-control';

const sortedRows = computed(() =>
  [...rows.value].sort((a, b) => a.sort - b.sort || a.id - b.id),
);

const visibleRows = computed(() => {
  if (props.groupName !== 'storage') {
    return sortedRows.value;
  }

  const driver = draftValues.value[STORAGE_DRIVER_KEY] || 'public';

  return sortedRows.value.filter((row) =>
    isStorageFieldVisible(row.key, driver),
  );
});

function syncDraftFromRows(list: ConfigRow[]) {
  const next: Record<string, string> = {};
  for (const row of list) {
    next[row.key] = row.value ?? '';
  }
  draftValues.value = next;

  const nextPictureLists: Record<string, UploadFile[]> = {};
  for (const key of CONFIG_PICTURE_UPLOAD_KEYS) {
    nextPictureLists[key] = normalizeUploadToFileList(next[key]);
  }
  pictureFileLists.value = nextPictureLists;
}

async function loadSiteTimezoneOptions() {
  const items = await fetchDictOptions(DICT_TYPE_CODE.siteTimezone);
  siteTimezoneOptions.value = mapDictItemOptions(
    DICT_TYPE_CODE.siteTimezone,
    items.map((item) => ({
      label: item.label,
      value: item.value,
    })),
  );
}

function defaultLanguageCode() {
  return (
    activeLanguages.value.find((lang) => lang.is_default === 1)?.code || 'zh-CN'
  );
}

function getI18nDraft(key: string): Record<string, string> {
  const raw = (draftValues.value[key] ?? '').trim();
  if (!raw) {
    return {};
  }
  if (raw.startsWith('{')) {
    try {
      const parsed = JSON.parse(raw);
      if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
        const clean: Record<string, string> = {};
        for (const [k, v] of Object.entries(parsed)) {
          if (typeof v === 'string') {
            clean[k] = v;
          }
        }
        return clean;
      }
    } catch {
      // 解析失败按旧纯字符串处理
    }
  }
  return { [defaultLanguageCode()]: raw };
}

function setI18nDraft(key: string, next: Record<string, string>) {
  const clean: Record<string, string> = {};
  for (const [k, v] of Object.entries(next || {})) {
    if (typeof v === 'string' && v.trim() !== '') {
      clean[k] = v;
    }
  }
  draftValues.value[key] =
    Object.keys(clean).length > 0 ? JSON.stringify(clean) : '';
}

async function loadConfigs() {
  loading.value = true;
  try {
    void ensureActiveLanguages();
    if (props.groupName === 'basic') {
      const [result, menuTree] = await Promise.all([
        fetchConfigs(props.groupName),
        fetchMenuOptionsTree(),
        loadSiteTimezoneOptions(),
      ]);
      rows.value = result.list ?? [];
      if (result.base_version) {
        emit('baseVersion', result.base_version);
      }
      syncDraftFromRows(rows.value);
      refreshHomePathCascader(menuTree);
      return;
    }

    const result = await fetchConfigs(props.groupName);
    rows.value = result.list ?? [];
    syncDraftFromRows(rows.value);
  } finally {
    loading.value = false;
  }
}

function refreshHomePathCascader(menuTree: Awaited<ReturnType<typeof fetchMenuOptionsTree>>) {
  const options = mapMenuTreeForHomePathCascader(menuTree);
  homePathCascaderOptions.value = mergeLegacyHomePathCascaderOption(
    options,
    draftValues.value[SITE_FIXED_PAGE_KEY] ?? '',
  );
}

async function onSave() {
  const items = sortedRows.value.map((row) => ({
    group_name: row.group_name,
    key: row.key,
    name: row.name,
    remark: row.remark,
    sort: row.sort,
    type: row.type,
    value: draftValues.value[row.key] ?? '',
  }));
  saving.value = true;
  try {
    await batchUpsertConfigs(items);
    message.success($t('platform.config.saved'));
    await loadConfigs();
    if (props.groupName === 'basic') {
      await applySiteBranding();
      const userStore = useUserStore();
      if (userStore.userInfo) {
        userStore.setUserInfo({
          ...userStore.userInfo,
          homePath: preferences.app.defaultHomePath,
        });
      }
    }
    if (props.groupName === 'storage') {
      await initAdminRuntimeConfig(true);
    }
  } finally {
    saving.value = false;
  }
}

function filterTimezoneOption(input: string, option?: DefaultOptionType) {
  const keyword = input.trim().toLowerCase();
  if (!keyword) {
    return true;
  }

  const label = String(option?.label ?? '').toLowerCase();
  const value = String(option?.value ?? '').toLowerCase();

  return label.includes(keyword) || value.includes(keyword);
}

function selectOptions(row: ConfigRow) {
  if (row.key === SITE_TIMEZONE_KEY) {
    return mergeSiteTimezoneSelectOptions(
      siteTimezoneOptions.value,
      draftValues.value[row.key],
    );
  }

  return getConfigSelectOptions()[row.key] ?? [];
}

function isSelectField(row: ConfigRow) {
  return row.type === 'select' || !!getConfigSelectOptions()[row.key];
}

async function onSmsTest() {
  const mobile = smsTestMobile.value.trim();
  if (!/^1[3-9]\d{9}$/.test(mobile)) {
    message.warning($t('authentication.mobileErrortip'));
    return;
  }

  smsTesting.value = true;
  try {
    await testSmsConfig(mobile);
    message.success($t('platform.config.smsTest.sent'));
  } finally {
    smsTesting.value = false;
  }
}

async function onMailTest() {
  const email = mailTestEmail.value.trim();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    message.warning($t('platform.config.mailTest.emailPlaceholder'));
    return;
  }

  mailTesting.value = true;
  try {
    await testMailConfig(email);
    message.success($t('platform.config.mailTest.sent'));
  } finally {
    mailTesting.value = false;
  }
}

function normalizeUploadToFileList(url?: null | string): UploadFile[] {
  if (!url) {
    return [];
  }
  return [
    {
      name: 'file',
      status: 'done',
      uid: `upload-${url}`,
      url,
    },
  ];
}

function resolveUploadUrl(files: unknown): string {
  const uploadFiles = Array.isArray(files) ? files : [];
  const file = uploadFiles[0] as
    | {
        response?: { file_url?: string };
        thumbUrl?: string;
        url?: string;
      }
    | undefined;
  if (!file) {
    return '';
  }
  return file.response?.file_url ?? file.url ?? file.thumbUrl ?? '';
}

function getPictureFileList(key: string) {
  return (
    pictureFileLists.value[key] ??
    normalizeUploadToFileList(draftValues.value[key])
  );
}

function setPictureFileList(key: string, files: UploadFile[]) {
  pictureFileLists.value[key] = files;
  if (files.length === 0) {
    draftValues.value[key] = '';
    return;
  }
  // 上传中尚无 url 时保留原值，避免受控 fileList 被清空导致预览消失
  const url = resolveUploadUrl(files);
  if (url) {
    draftValues.value[key] = url;
  }
}

function onPictureUploadChange(_event: unknown) {}

async function onPictureUpload(options: any) {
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

watch(
  () => props.groupName,
  () => {
    loadConfigs();
  },
);

onMounted(() => {
  loadConfigs();
});

defineExpose({
  onSave,
  saving: computed(() => saving.value),
});
</script>

<template>
  <div class="flex h-full min-h-0 flex-col overflow-hidden">
    <div ref="scrollWrapRef" class="min-h-0 flex-1">
      <Spin :spinning="loading" :tip="$t('system.shared.loading')">
        <div :style="scrollStyle">
          <Form class="config-settings-form w-full max-w-3xl pb-4" layout="vertical">
            <Form.Item
              v-for="row in visibleRows"
              :key="row.key"
              :label="configFieldLabel(row)"
            >
              <template v-if="configFieldRemark(row)" #extra>
                {{ configFieldRemark(row) }}
              </template>

              <Switch
                v-if="row.type === 'bool'"
                :checked="draftValues[row.key] === '1'"
                :disabled="!props.canManage"
                @update:checked="
                  (checked: boolean) =>
                    (draftValues[row.key] = checked ? '1' : '0')
                "
              />
              <InputNumber
                v-else-if="row.type === 'number'"
                :disabled="!props.canManage"
                :class="fieldControlClass"
                :value="Number(draftValues[row.key] || 0)"
                @update:value="
                  (val) => (draftValues[row.key] = String(val ?? ''))
                "
              />
              <HomePathCascader
                v-else-if="isHomePathSelectField(row.key)"
                :disabled="!props.canManage"
                :options="homePathCascaderOptions"
                :value="draftValues[row.key]"
                @update:value="(val) => (draftValues[row.key] = val)"
              />
              <Select
                v-else-if="isSelectField(row)"
                :disabled="!props.canManage"
                :class="fieldControlClass"
                :options="selectOptions(row)"
                :show-search="row.key === SITE_TIMEZONE_KEY"
                :filter-option="
                  row.key === SITE_TIMEZONE_KEY ? filterTimezoneOption : undefined
                "
                option-filter-prop="label"
                :value="draftValues[row.key] || undefined"
                @update:value="
                  (val) => (draftValues[row.key] = String(val ?? ''))
                "
              />
              <PictureUploadField
                v-else-if="isPictureUploadField(row.key)"
                accept="image"
                :custom-request="onPictureUpload"
                :disabled="!props.canManage"
                :file-list="getPictureFileList(row.key)"
                :handle-change="onPictureUploadChange"
                :max-count="1"
                @update:file-list="setPictureFileList(row.key, $event)"
              />
              <Input.TextArea
                v-else-if="row.type === 'text' || row.type === 'json'"
                :disabled="!props.canManage"
                :class="fieldControlClass"
                :rows="row.type === 'json' ? 4 : 3"
                :value="draftValues[row.key]"
                @update:value="(val) => (draftValues[row.key] = val)"
              />
              <div
                v-else-if="row.type === 'i18n'"
                :class="fieldControlClass"
              >
                <I18nInput
                  :disabled="!props.canManage"
                  :maxlength="120"
                  :model-value="getI18nDraft(row.key)"
                  :show-required="false"
                  @update:model-value="(val) => setI18nDraft(row.key, val)"
                />
              </div>
              <Input
                v-else
                :disabled="!props.canManage"
                :class="fieldControlClass"
                :value="draftValues[row.key]"
                @update:value="(val) => (draftValues[row.key] = val)"
              />

              <div class="text-muted-foreground mt-1 text-xs">
                {{ row.key }}
              </div>
            </Form.Item>

            <div v-if="props.groupName === 'sms'" class="config-sms-test mt-6">
              <div class="config-sms-test__label mb-2 text-sm font-medium">
                {{ $t('platform.config.smsTest.title') }}
              </div>
              <div class="config-sms-test__actions flex w-full items-center gap-2">
                <Input
                  v-model:value="smsTestMobile"
                  class="config-sms-test__input config-field-control min-w-0 flex-1"
                  :disabled="!props.canManage || smsTesting"
                  :placeholder="$t('platform.config.smsTest.mobilePlaceholder')"
                />
                <Button
                  class="config-sms-test__button shrink-0"
                  :disabled="!props.canManage"
                  :loading="smsTesting"
                  type="primary"
                  @click="onSmsTest"
                >
                  {{ $t('platform.config.smsTest.send') }}
                </Button>
              </div>
            </div>

            <div v-if="props.groupName === 'email'" class="config-mail-test mt-6">
              <div class="config-mail-test__label mb-2 text-sm font-medium">
                {{ $t('platform.config.mailTest.title') }}
              </div>
              <div class="config-mail-test__actions flex w-full items-center gap-2">
                <Input
                  v-model:value="mailTestEmail"
                  class="config-mail-test__input config-field-control min-w-0 flex-1"
                  :disabled="!props.canManage || mailTesting"
                  :placeholder="$t('platform.config.mailTest.emailPlaceholder')"
                />
                <Button
                  class="config-mail-test__button shrink-0"
                  :disabled="!props.canManage"
                  :loading="mailTesting"
                  type="primary"
                  @click="onMailTest"
                >
                  {{ $t('platform.config.mailTest.send') }}
                </Button>
              </div>
            </div>
          </Form>
        </div>
      </Spin>
    </div>
  </div>
</template>

<style scoped>
.config-settings-form :deep(.ant-form-item-label) {
  padding: 0 0 2px;
}

.config-settings-form :deep(.ant-form-item-label > label) {
  font-size: 13.5px;
}

.config-settings-form :deep(.ant-form-item-extra) {
  font-size: 13px;
}

.config-settings-form :deep(.config-field-control),
.config-settings-form :deep(.config-field-control.ant-input-textarea) {
  width: 100%;
  max-width: 28rem;
}

.config-settings-form :deep(.picture-upload-field) {
  width: 100%;
  max-width: 28rem;
}

.config-sms-test {
  width: 100%;
  max-width: 28rem;
}

.config-sms-test__actions :deep(.config-sms-test__input.config-field-control) {
  width: auto;
  max-width: none;
}
</style>
