<script lang="ts" setup>
import type {
  PersonalPermissionAdminRow,
  PersonalPermissionOptionRow,
} from '#/features/system/api/personal-permission';

import { computed, nextTick, ref } from 'vue';

import { useVbenModal } from '@vben/common-ui';
import { $t } from '@vben/locales';

import { Alert, message, Select, Spin, Tag } from 'ant-design-vue';

import { useVbenForm, z } from '#/adapter/form';
import {
  copyPersonalPermissions,
  fetchPersonalPermissionOptions,
} from '#/features/system/api/personal-permission';

export interface PersonalPermissionCopyModalPayload {
  prefillRows?: PersonalPermissionAdminRow[];
}

const emits = defineEmits<{ success: [] }>();

const sourceAdminId = ref<number | undefined>(undefined);
const targetAdminIds = ref<number[]>([]);

const optionsMap = ref<Map<number, PersonalPermissionOptionRow>>(new Map());
const optionOrder = ref<number[]>([]);
const searchLoading = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | null = null;

function mergeOptions(rows: PersonalPermissionOptionRow[], replaceOrder = false) {
  const nextMap = new Map(optionsMap.value);
  const nextOrder: number[] = [];
  for (const row of rows) {
    nextMap.set(row.id, row);
    nextOrder.push(row.id);
  }
  optionsMap.value = nextMap;
  if (replaceOrder) {
    // 保留已选中项以免下拉展示丢失 label
    const keep = new Set<number>(nextOrder);
    if (sourceAdminId.value && nextMap.has(sourceAdminId.value)) {
      keep.add(sourceAdminId.value);
    }
    for (const id of targetAdminIds.value) {
      if (nextMap.has(id)) {
        keep.add(id);
      }
    }
    optionOrder.value = Array.from(keep);
  } else {
    const merged = new Set<number>([...optionOrder.value, ...nextOrder]);
    optionOrder.value = Array.from(merged);
  }
}

async function loadOptions(keyword = '') {
  searchLoading.value = true;
  try {
    const rows = await fetchPersonalPermissionOptions({
      keyword: keyword.trim() || undefined,
      limit: 30,
    });
    mergeOptions(rows, true);
  } finally {
    searchLoading.value = false;
  }
}

function handleSearch(value: string) {
  if (searchTimer) {
    clearTimeout(searchTimer);
  }
  searchTimer = setTimeout(() => {
    void loadOptions(value);
  }, 250);
}

function formatAdminLabel(row: PersonalPermissionOptionRow): string {
  const display = row.nickname || row.real_name || row.username;
  if (display && display !== row.username) {
    return `${display} (${row.username})`;
  }
  return row.username;
}

const sourceOptions = computed(() =>
  optionOrder.value
    .map((id) => optionsMap.value.get(id))
    .filter((item): item is PersonalPermissionOptionRow => Boolean(item)),
);

const targetOptions = computed(() =>
  sourceOptions.value.filter((item) => item.id !== sourceAdminId.value),
);

const [Form, formApi] = useVbenForm({
  commonConfig: {
    componentProps: {
      class: 'w-full',
    },
    labelClass: 'justify-start',
  },
  layout: 'vertical',
  schema: [
    {
      component: 'Select',
      defaultValue: undefined,
      fieldName: 'source_admin_id',
      label: $t('permission.personalPermission.sourceAdmin'),
      modelPropName: 'modelValue',
      rules: 'selectRequired',
    },
    {
      component: 'Select',
      defaultValue: [],
      fieldName: 'target_admin_ids',
      formItemClass: 'pb-5',
      label: $t('permission.personalPermission.targetAdmins'),
      modelPropName: 'modelValue',
      rules: z
        .array(z.number())
        .min(1, $t('permission.personalPermission.targetRequired')),
    },
  ],
  showDefaultActions: false,
  wrapperClass: 'grid-cols-1',
});

function handleSourceChange(
  value: number | undefined,
  onUpdate?: (val: unknown) => void,
) {
  sourceAdminId.value = value;
  onUpdate?.(value);
  // 切换来源账号时自动从目标账号中排除该来源账号
  if (value && targetAdminIds.value.includes(value)) {
    const nextTargets = targetAdminIds.value.filter((id) => id !== value);
    targetAdminIds.value = nextTargets;
    void formApi.setFieldValue('target_admin_ids', nextTargets);
  }
}

function handleTargetsChange(
  value: number[] | undefined,
  onUpdate?: (val: unknown) => void,
) {
  const next = Array.isArray(value) ? value : [];
  targetAdminIds.value = next;
  onUpdate?.(next);
}

const [Modal, modalApi] = useVbenModal({
  destroyOnClose: true,
  async onConfirm() {
    const { valid } = await formApi.validate();
    if (!valid) {
      return;
    }

    const values = (await formApi.getValues()) as {
      source_admin_id?: number;
      target_admin_ids?: number[];
    };
    const sourceId = values.source_admin_id;
    if (!sourceId) {
      message.warning($t('permission.personalPermission.sourceRequired'));
      return;
    }
    const cleanTargets = (values.target_admin_ids ?? []).filter(
      (id) => id > 0 && id !== sourceId,
    );
    if (cleanTargets.length === 0) {
      message.warning($t('permission.personalPermission.targetRequired'));
      return;
    }

    modalApi.lock();
    try {
      const res = await copyPersonalPermissions({
        source_admin_id: sourceId,
        target_admin_ids: cleanTargets,
      });
      message.success(
        $t('permission.personalPermission.copiedSuccess', [
          res.copied_count ?? cleanTargets.length,
        ]),
      );
      modalApi.close();
      emits('success');
    } finally {
      modalApi.unlock();
    }
  },

  async onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      sourceAdminId.value = undefined;
      targetAdminIds.value = [];
      optionsMap.value = new Map();
      optionOrder.value = [];
      if (searchTimer) {
        clearTimeout(searchTimer);
        searchTimer = null;
      }
      return;
    }

    const payload = modalApi.getData<PersonalPermissionCopyModalPayload>();
    const prefillRows = payload?.prefillRows ?? [];

    if (prefillRows.length > 0) {
      mergeOptions(
        prefillRows.map((row) => ({
          deny_count: row.deny_count ?? 0,
          department: row.department,
          dept_id: row.dept_id,
          grant_count: row.grant_count ?? 0,
          has_personal_override: Boolean(row.has_personal_override),
          id: row.id,
          mobile: row.mobile,
          nickname: row.nickname,
          real_name: row.real_name,
          roles: row.roles,
          status: row.status,
          username: row.username,
        })),
        false,
      );
      sourceAdminId.value = prefillRows[0]?.id;
      targetAdminIds.value = prefillRows.slice(1).map((r) => r.id);
    } else {
      sourceAdminId.value = undefined;
      targetAdminIds.value = [];
    }

    await nextTick();
    await formApi.resetForm();
    await formApi.setValues({
      source_admin_id: sourceAdminId.value,
      target_admin_ids: targetAdminIds.value,
    });

    void loadOptions('');
  },
});
</script>

<template>
  <Modal
    :title="$t('permission.personalPermission.copyModalTitle')"
    class="w-[560px]"
  >
    <div class="copy-perm-wrap">
      <Alert
        :message="$t('permission.personalPermission.copyHint')"
        show-icon
        type="info"
      />

      <Form class="copy-perm-form">
        <template #source_admin_id="slotProps">
          <Select
            allow-clear
            class="w-full"
            :filter-option="false"
            :not-found-content="searchLoading ? undefined : null"
            :placeholder="
              $t('permission.personalPermission.sourceAdminPlaceholder')
            "
            show-search
            :value="(slotProps.modelValue as number | undefined) || undefined"
            @search="handleSearch"
            @update:value="
              (val) =>
                handleSourceChange(
                  val as number | undefined,
                  slotProps['onUpdate:modelValue'],
                )
            "
          >
            <template v-if="searchLoading" #notFoundContent>
              <Spin size="small" />
            </template>
            <Select.Option
              v-for="item in sourceOptions"
              :key="item.id"
              :value="item.id"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="truncate">{{ formatAdminLabel(item) }}</span>
                <span class="inline-flex shrink-0 items-center gap-1">
                  <Tag
                    v-if="item.grant_count > 0"
                    class="m-0"
                    color="warning"
                  >
                    +{{ item.grant_count }}
                  </Tag>
                  <Tag
                    v-if="item.deny_count > 0"
                    class="m-0"
                    color="error"
                  >
                    -{{ item.deny_count }}
                  </Tag>
                </span>
              </div>
            </Select.Option>
          </Select>
        </template>

        <template #target_admin_ids="slotProps">
          <Select
            allow-clear
            class="w-full"
            :filter-option="false"
            mode="multiple"
            :not-found-content="searchLoading ? undefined : null"
            :placeholder="
              $t('permission.personalPermission.targetAdminsPlaceholder')
            "
            show-search
            :value="(slotProps.modelValue as number[] | undefined) ?? []"
            @search="handleSearch"
            @update:value="
              (val) =>
                handleTargetsChange(
                  val as number[] | undefined,
                  slotProps['onUpdate:modelValue'],
                )
            "
          >
            <template v-if="searchLoading" #notFoundContent>
              <Spin size="small" />
            </template>
            <Select.Option
              v-for="item in targetOptions"
              :key="item.id"
              :value="item.id"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="truncate">{{ formatAdminLabel(item) }}</span>
                <span class="inline-flex shrink-0 items-center gap-1">
                  <Tag
                    v-if="item.grant_count > 0"
                    class="m-0"
                    color="warning"
                  >
                    +{{ item.grant_count }}
                  </Tag>
                  <Tag
                    v-if="item.deny_count > 0"
                    class="m-0"
                    color="error"
                  >
                    -{{ item.deny_count }}
                  </Tag>
                </span>
              </div>
            </Select.Option>
          </Select>
        </template>
      </Form>
    </div>
  </Modal>
</template>

<style scoped>
.copy-perm-wrap :deep(.ant-alert) {
  margin-bottom: 10px !important;
}
</style>
