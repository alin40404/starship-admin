<script lang="ts" setup>
import type {
  PersonalPermissionAdminRow,
  PersonalPermissionOptionRow,
} from '#/features/system/api/personal-permission';

import { computed, ref, watch } from 'vue';

import { useVbenModal } from '@vben/common-ui';
import { $t } from '@vben/locales';

import { Alert, Form, message, Select, Spin, Tag } from 'ant-design-vue';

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

// 切换来源账号时自动从目标账号中排除该来源账号
watch(sourceAdminId, (nextSource) => {
  if (nextSource && targetAdminIds.value.includes(nextSource)) {
    targetAdminIds.value = targetAdminIds.value.filter(
      (id) => id !== nextSource,
    );
  }
});

const [Modal, modalApi] = useVbenModal({
  destroyOnClose: true,
  async onConfirm() {
    if (!sourceAdminId.value) {
      message.warning($t('permission.personalPermission.sourceRequired'));
      return;
    }
    const cleanTargets = targetAdminIds.value.filter(
      (id) => id > 0 && id !== sourceAdminId.value,
    );
    if (cleanTargets.length === 0) {
      message.warning($t('permission.personalPermission.targetRequired'));
      return;
    }

    modalApi.lock();
    try {
      const res = await copyPersonalPermissions({
        source_admin_id: sourceAdminId.value,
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

  onOpenChange(isOpen: boolean) {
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

      <Form class="plugin-form copy-perm-form" layout="vertical">
        <Form.Item
          :label="$t('permission.personalPermission.sourceAdmin')"
          required
        >
          <Select
            v-model:value="sourceAdminId"
            allow-clear
            class="w-full"
            :filter-option="false"
            :not-found-content="searchLoading ? undefined : null"
            :placeholder="
              $t('permission.personalPermission.sourceAdminPlaceholder')
            "
            show-search
            @search="handleSearch"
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
        </Form.Item>

        <Form.Item
          class="mb-0"
          :label="$t('permission.personalPermission.targetAdmins')"
          required
        >
          <Select
            v-model:value="targetAdminIds"
            allow-clear
            class="w-full"
            :filter-option="false"
            mode="multiple"
            :not-found-content="searchLoading ? undefined : null"
            :placeholder="
              $t('permission.personalPermission.targetAdminsPlaceholder')
            "
            show-search
            @search="handleSearch"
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
        </Form.Item>
      </Form>
    </div>
  </Modal>
</template>

<style scoped>
.copy-perm-wrap :deep(.ant-alert) {
  margin-bottom: 16px !important;
}

.copy-perm-wrap :deep(.ant-form-item) {
  margin-bottom: 16px !important;
}

.copy-perm-wrap :deep(.ant-form-item:last-child) {
  margin-bottom: 0 !important;
}

.copy-perm-wrap :deep(.ant-form-item-label) {
  padding: 0 0 4px !important;
}
</style>
