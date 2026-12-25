<script lang="ts" setup>
import type { PersonalPermissionDetail } from '#/features/system/api/personal-permission';

import { computed, ref } from 'vue';

import { useAccess } from '@vben/access';
import { useVbenDrawer } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { $t } from '@vben/locales';

import { message, TabPane, Tabs, Tag } from 'ant-design-vue';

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

const activeTab = ref<'deny' | 'grant'>('grant');
const targetAdminId = ref<number | null>(null);
const targetAdminName = ref('');
const detail = ref<PersonalPermissionDetail | null>(null);
let activeRequestId = 0;

const grantMenuIds = ref<number[]>([]);
const denyMenuIds = ref<number[]>([]);

const currentMenuIds = computed<number[]>({
  get: () =>
    activeTab.value === 'grant' ? grantMenuIds.value : denyMenuIds.value,
  set: (val) => {
    if (activeTab.value === 'grant') {
      grantMenuIds.value = val;
    } else {
      denyMenuIds.value = val;
    }
  },
});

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

const adminDisplayName = computed(() => {
  const admin = detail.value?.admin;
  if (!admin) {
    return targetAdminName.value || '-';
  }
  return admin.nickname || admin.real_name || admin.username;
});

const adminMetaSuffix = computed(() => {
  const admin = detail.value?.admin;
  if (!admin) {
    return '';
  }
  return `${admin.username} · ID ${admin.id}`;
});

async function loadDetail(adminId: number) {
  const reqId = ++activeRequestId;
  drawerApi.setState({ loading: true });
  try {
    const res = await fetchPersonalPermissionDetail(adminId);
    if (reqId !== activeRequestId) {
      return;
    }
    detail.value = res;
    grantMenuIds.value = [...res.grant_menu_ids];
    denyMenuIds.value = [...res.deny_menu_ids];
    const displayName =
      res.admin.nickname || res.admin.real_name || res.admin.username;
    if (displayName) {
      targetAdminName.value = displayName;
    }
  } catch {
    if (reqId === activeRequestId) {
      drawerApi.close();
    }
  } finally {
    if (reqId === activeRequestId) {
      drawerApi.setState({ loading: false });
    }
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
      activeRequestId++;
      detail.value = null;
      grantMenuIds.value = [];
      denyMenuIds.value = [];
      activeTab.value = 'grant';
      targetAdminId.value = null;
      targetAdminName.value = '';
      drawerApi.setState({
        cancelText: undefined,
        loading: false,
        showConfirmButton: true,
      });
      return;
    }

    const payload = drawerApi.getData<PersonalPermissionDrawerPayload>();
    targetAdminId.value = payload?.adminId ?? null;
    targetAdminName.value = payload?.adminName ?? '';
    detail.value = null;
    activeTab.value = 'grant';

    drawerApi.setState({
      cancelText: canConfig.value ? undefined : $t('system.shared.close'),
      loading: Boolean(targetAdminId.value),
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
  <Drawer :title="drawerTitle" class="max-w-[720px] w-[92vw]">
    <div v-if="detail" class="personal-perm-drawer space-y-4">
        <!-- 管理员与角色信息概览（对齐本地表单垂直标签风格） -->
        <div
          class="border-border bg-muted/25 rounded border px-4 py-3"
        >
          <div class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-3">
            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('permission.personalPermission.adminInfo') }}
              </div>
              <div class="flex flex-wrap items-baseline gap-1.5">
                <span class="text-foreground text-sm font-medium">
                  {{ adminDisplayName }}
                </span>
                <span
                  v-if="adminMetaSuffix"
                  class="text-muted-foreground text-xs"
                >
                  {{ adminMetaSuffix }}
                </span>
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('permission.personalPermission.deptInfo') }}
              </div>
              <div class="text-foreground text-sm">
                {{ detail?.admin.department?.name || $t('system.shared.none') }}
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('permission.personalPermission.rolesInfo') }}
              </div>
              <div
                v-if="detail?.admin.roles?.length"
                class="flex flex-wrap items-center gap-1.5"
              >
                <Tag
                  v-for="role in detail.admin.roles"
                  :key="role.id"
                  class="m-0"
                  color="processing"
                >
                  {{ role.name }}
                </Tag>
              </div>
              <span v-else class="text-muted-foreground text-sm">
                {{ $t('system.shared.none') }}
              </span>
            </div>
          </div>

          <div
            class="bg-primary/[0.06] text-foreground/75 mt-3 flex items-center gap-1.5 rounded px-2.5 py-1.5 text-xs leading-relaxed"
          >
            <IconifyIcon
              class="text-primary size-3.5 shrink-0"
              icon="lucide:info"
            />
            <span>{{ $t('permission.personalPermission.formulaHint') }}</span>
          </div>
        </div>

        <!-- 个人追加 / 个人收回（顶部 Tab + 提示 + 权限树工具栏随滚动吸顶） -->
        <PermissionTree
          v-model="currentMenuIds"
          :disabled="!canConfig"
          :mode="activeTab"
          :nodes="detail?.menu_tree ?? []"
          :role-menu-ids="detail?.role_menu_ids ?? []"
        >
          <template #sticky-top>
            <Tabs v-model:active-key="activeTab" class="personal-perm-tabs">
              <template #rightExtra>
                <div class="flex items-center gap-1.5">
                  <Tag class="m-0" color="warning">
                    {{
                      $t('permission.personalPermission.grantCountBadge', [
                        grantMenuIds.length,
                      ])
                    }}
                  </Tag>
                  <Tag class="m-0" color="error">
                    {{
                      $t('permission.personalPermission.denyCountBadge', [
                        denyMenuIds.length,
                      ])
                    }}
                  </Tag>
                </div>
              </template>

              <TabPane key="grant">
                <template #tab>
                  <span class="inline-flex items-center gap-1.5">
                    <span>{{
                      $t('permission.personalPermission.tabGrant')
                    }}</span>
                    <span
                      v-if="grantMenuIds.length > 0"
                      class="rounded bg-amber-500/15 px-1.5 text-[11px] font-medium leading-4 text-amber-600 dark:text-amber-400"
                    >
                      +{{ grantMenuIds.length }}
                    </span>
                  </span>
                </template>
              </TabPane>

              <TabPane key="deny">
                <template #tab>
                  <span class="inline-flex items-center gap-1.5">
                    <span>{{
                      $t('permission.personalPermission.tabDeny')
                    }}</span>
                    <span
                      v-if="denyMenuIds.length > 0"
                      class="bg-destructive/15 text-destructive rounded px-1.5 text-[11px] font-medium leading-4"
                    >
                      -{{ denyMenuIds.length }}
                    </span>
                  </span>
                </template>
              </TabPane>
            </Tabs>

            <p
              v-if="activeTab === 'grant'"
              class="text-foreground/70 mb-2.5 rounded-r border-l-2 border-amber-500/60 bg-amber-500/[0.05] px-2.5 py-1.5 text-xs leading-relaxed"
            >
              {{ $t('permission.personalPermission.grantHint') }}
            </p>
            <p
              v-else
              class="border-destructive/50 bg-destructive/[0.05] text-foreground/70 mb-2.5 rounded-r border-l-2 px-2.5 py-1.5 text-xs leading-relaxed"
            >
              {{ $t('permission.personalPermission.denyHint') }}
            </p>
          </template>
        </PermissionTree>
    </div>
  </Drawer>
</template>

<style scoped>
.personal-perm-tabs :deep(.ant-tabs-nav) {
  margin-bottom: 0.75rem;
}

.personal-perm-tabs :deep(.ant-tabs-content-holder) {
  display: none;
}
</style>
