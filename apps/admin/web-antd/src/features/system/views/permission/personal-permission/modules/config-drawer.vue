<script lang="ts" setup>
import type { PersonalPermissionDetail } from '#/features/system/api/personal-permission';

import { computed, ref } from 'vue';

import { useAccess } from '@vben/access';
import { useVbenDrawer } from '@vben/common-ui';
import { $t } from '@vben/locales';

import { Alert, Descriptions, message, Spin, TabPane, Tabs, Tag } from 'ant-design-vue';

import {
  fetchPersonalPermissionDetail,
  savePersonalPermissions,
} from '#/features/system/api/personal-permission';
import { PERSONAL_PERMISSION_PERMISSIONS } from '#/features/system/constants/personal-permission-permissions';

import PermissionTree from './permission-tree.vue';

export interface PersonalPermissionDrawerPayload {
  adminId: number;
  adminName?: string;
}

const emits = defineEmits<{ success: [] }>();

const { hasAccessByCodes } = useAccess();

const loading = ref(false);
const activeTab = ref<'deny' | 'grant'>('grant');
const targetAdminId = ref<number | null>(null);
const targetAdminName = ref('');
const detail = ref<PersonalPermissionDetail | null>(null);

const grantMenuIds = ref<number[]>([]);
const denyMenuIds = ref<number[]>([]);

const canConfig = computed(() =>
  hasAccessByCodes([PERSONAL_PERMISSION_PERMISSIONS.CONFIG]),
);

const drawerTitle = computed(() =>
  targetAdminName.value
    ? $t('permission.personalPermission.configTitleWithName', [
        targetAdminName.value,
      ])
    : $t('permission.personalPermission.configTitle'),
);

const adminDisplayLabel = computed(() => {
  const admin = detail.value?.admin;
  if (!admin) {
    return targetAdminName.value || '-';
  }
  const name = admin.nickname || admin.real_name || admin.username;
  return `${name}（${admin.username}，ID: ${admin.id}）`;
});

async function loadDetail(adminId: number) {
  loading.value = true;
  try {
    const res = await fetchPersonalPermissionDetail(adminId);
    detail.value = res;
    grantMenuIds.value = [...res.grant_menu_ids];
    denyMenuIds.value = [...res.deny_menu_ids];
    const displayName =
      res.admin.nickname || res.admin.real_name || res.admin.username;
    if (displayName) {
      targetAdminName.value = displayName;
    }
  } catch {
    drawerApi.close();
  } finally {
    loading.value = false;
  }
}

const [Drawer, drawerApi] = useVbenDrawer({
  async onConfirm() {
    if (!canConfig.value || !targetAdminId.value) {
      drawerApi.close();
      return;
    }
    drawerApi.lock();
    try {
      await savePersonalPermissions(targetAdminId.value, {
        deny_menu_ids: denyMenuIds.value,
        grant_menu_ids: grantMenuIds.value,
      });
      message.success($t('permission.personalPermission.savedSuccess'));
      drawerApi.close();
      emits('success');
    } finally {
      drawerApi.unlock();
    }
  },

  onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      detail.value = null;
      grantMenuIds.value = [];
      denyMenuIds.value = [];
      activeTab.value = 'grant';
      targetAdminId.value = null;
      targetAdminName.value = '';
      loading.value = false;
      drawerApi.setState({
        cancelText: undefined,
        showConfirmButton: true,
      });
      return;
    }

    const payload = drawerApi.getData<PersonalPermissionDrawerPayload>();
    targetAdminId.value = payload?.adminId ?? null;
    targetAdminName.value = payload?.adminName ?? '';
    activeTab.value = 'grant';

    drawerApi.setState({
      cancelText: canConfig.value ? undefined : $t('system.shared.close'),
      showConfirmButton: canConfig.value,
    });
  },

  onOpened() {
    if (targetAdminId.value) {
      void loadDetail(targetAdminId.value);
    }
  },
});
</script>

<template>
  <Drawer :title="drawerTitle" class="max-w-[780px] w-[94vw]">
    <Spin :spinning="loading" wrapper-class-name="w-full">
      <div class="space-y-4">
        <!-- 只读管理员与角色信息 -->
        <Descriptions
          bordered
          :column="{ xs: 1, sm: 2 }"
          size="small"
        >
          <Descriptions.Item
            :label="$t('permission.personalPermission.adminInfo')"
          >
            {{ adminDisplayLabel }}
          </Descriptions.Item>
          <Descriptions.Item
            :label="$t('permission.personalPermission.deptInfo')"
          >
            {{ detail?.admin.department?.name || $t('system.shared.none') }}
          </Descriptions.Item>
          <Descriptions.Item
            :label="$t('permission.personalPermission.rolesInfo')"
            :span="2"
          >
            <div
              v-if="detail?.admin.roles?.length"
              class="flex flex-wrap items-center gap-1.5"
            >
              <Tag
                v-for="role in detail.admin.roles"
                :key="role.id"
                color="processing"
              >
                {{ role.name }}
              </Tag>
            </div>
            <span v-else class="text-muted-foreground">
              {{ $t('system.shared.none') }}
            </span>
          </Descriptions.Item>
        </Descriptions>

        <!-- 生效公式与当前调整统计 -->
        <Alert show-icon type="info">
          <template #message>
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span>{{ $t('permission.personalPermission.formulaHint') }}</span>
              <div class="flex items-center gap-1.5">
                <Tag color="warning">
                  {{
                    $t('permission.personalPermission.grantCountBadge', [
                      grantMenuIds.length,
                    ])
                  }}
                </Tag>
                <Tag color="error">
                  {{
                    $t('permission.personalPermission.denyCountBadge', [
                      denyMenuIds.length,
                    ])
                  }}
                </Tag>
              </div>
            </div>
          </template>
        </Alert>

        <!-- 个人追加 / 个人收回双 Tab -->
        <Tabs v-model:active-key="activeTab">
          <TabPane key="grant">
            <template #tab>
              <span class="inline-flex items-center gap-1.5">
                <span>{{ $t('permission.personalPermission.tabGrant') }}</span>
                <Tag
                  v-if="grantMenuIds.length > 0"
                  class="m-0"
                  color="warning"
                >
                  +{{ grantMenuIds.length }}
                </Tag>
              </span>
            </template>
            <p class="text-muted-foreground mb-2 text-xs">
              {{ $t('permission.personalPermission.grantHint') }}
            </p>
            <PermissionTree
              v-model="grantMenuIds"
              :disabled="!canConfig"
              mode="grant"
              :nodes="detail?.menu_tree ?? []"
              :role-menu-ids="detail?.role_menu_ids ?? []"
            />
          </TabPane>

          <TabPane key="deny">
            <template #tab>
              <span class="inline-flex items-center gap-1.5">
                <span>{{ $t('permission.personalPermission.tabDeny') }}</span>
                <Tag
                  v-if="denyMenuIds.length > 0"
                  class="m-0"
                  color="error"
                >
                  -{{ denyMenuIds.length }}
                </Tag>
              </span>
            </template>
            <p class="text-muted-foreground mb-2 text-xs">
              {{ $t('permission.personalPermission.denyHint') }}
            </p>
            <PermissionTree
              v-model="denyMenuIds"
              :disabled="!canConfig"
              mode="deny"
              :nodes="detail?.menu_tree ?? []"
              :role-menu-ids="detail?.role_menu_ids ?? []"
            />
          </TabPane>
        </Tabs>
      </div>
    </Spin>
  </Drawer>
</template>
