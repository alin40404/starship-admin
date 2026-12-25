<script lang="ts" setup>
import type { NotificationCategoryTab, NotificationItem } from '@vben/layouts';

import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';

import { storeToRefs } from 'pinia';

import { message, Modal } from 'ant-design-vue';

import { AuthenticationLoginExpiredModal } from '@vben/common-ui';
import { VBEN_DOC_URL, VBEN_GITHUB_URL } from '@vben/constants';
import { useWatermark } from '@vben/hooks';
import { BookOpenText, CircleHelp, SvgGithubIcon } from '@vben/icons';
import {
  BasicLayout,
  LockScreen,
  Notification,
  TimezoneButton,
  UserDropdown,
} from '@vben/layouts';
import { useAccess } from '@vben/access';
import { preferences } from '@vben/preferences';
import { useAccessStore, useUserStore } from '@vben/stores';
import { formatRelativeTime, openWindow } from '@vben/utils';

import type { InboxCategoryStats, InboxMessageRow } from '#/features/system/api/inbox';
import {
  clearReadInboxMessages,
  deleteInboxMessage,
  markAllInboxMessagesRead,
  markInboxMessageRead,
} from '#/features/system/api/inbox';
import {
  getInboxCategoryMeta,
  getVisibleInboxCategoryOptions,
  INBOX_ALL_CATEGORY_KEY,
  INBOX_ALL_CATEGORY_OPTION,
  INBOX_MENU_PERMISSION,
  resolveInboxCategory,
} from '#/features/system/constants/inbox-permissions';
import { CONFIG_PERMISSIONS } from '#/features/system/constants/config-permissions';
import { $t } from '#/locales';
import { useAuthStore } from '#/store';
import { useInboxStore } from '#/features/system/store/inbox';
import { MONITOR_EXCEPTION_LOG_PERMISSIONS } from '#/features/system/constants/monitor-permissions';
import { refreshExceptionLogMenuBadge } from '#/features/system/utils/exception-log-menu-badge';
import { siteSubtitle } from '#/utils/site-branding';
import LoginForm from '#/views/_core/authentication/login.vue';
import DetailDrawer from '#/features/system/views/inbox/message/modules/detail-drawer.vue';

const inboxStore = useInboxStore();
const {
  activeCategory,
  categoryStats,
  hasMore,
  loading: inboxLoading,
  loadingMore,
  recentMessages,
  unreadCount,
  visibleCategories,
} = storeToRefs(inboxStore);

const detailDrawerRef = ref<InstanceType<typeof DetailDrawer>>();
const notificationRef = ref<InstanceType<typeof Notification>>();

const router = useRouter();
const userStore = useUserStore();
const authStore = useAuthStore();
const accessStore = useAccessStore();
const { hasAccessByCodes } = useAccess();
const canUseInbox = computed(() => hasAccessByCodes([INBOX_MENU_PERMISSION]));
const canUseExceptionLog = computed(() =>
  hasAccessByCodes([
    MONITOR_EXCEPTION_LOG_PERMISSIONS.MANAGE,
    MONITOR_EXCEPTION_LOG_PERMISSIONS.QUERY,
  ]),
);
const canUpdateSiteTimezone = computed(() =>
  hasAccessByCodes([CONFIG_PERMISSIONS.UPDATE]),
);
const { destroyWatermark, updateWatermark } = useWatermark();
const showDot = computed(() => unreadCount.value > 0);
const sidebarBrandTitle = computed(() =>
  siteSubtitle.value
    ? `${preferences.app.name} - ${siteSubtitle.value}`
    : preferences.app.name,
);

const notifications = computed(() =>
  recentMessages.value.map(mapInboxToNotification),
);

function formatCategoryBadge(count: number) {
  if (count <= 0) {
    return undefined;
  }
  return count > 99 ? '99+' : count;
}

function getCategoryCount(key: keyof InboxCategoryStats) {
  return categoryStats.value[key] ?? 0;
}

const notificationCategoryTabs = computed<NotificationCategoryTab[]>(() => [
  {
    badge: formatCategoryBadge(getCategoryCount('all')),
    icon: INBOX_ALL_CATEGORY_OPTION.icon,
    label: $t(INBOX_ALL_CATEGORY_OPTION.labelKey),
    value: INBOX_ALL_CATEGORY_KEY,
  },
  ...getVisibleInboxCategoryOptions(visibleCategories.value).map((item) => ({
    badge: formatCategoryBadge(getCategoryCount(item.value)),
    icon: item.icon,
    label: $t(item.labelKey),
    value: item.value,
  })),
]);

const relativeLocale = computed(() =>
  preferences.app.locale.replace('_', '-').toLowerCase(),
);

function resolveSenderName(row: InboxMessageRow) {
  if (row.sender?.real_name || row.sender?.username) {
    return row.sender.real_name || row.sender.username;
  }
  const category = resolveInboxCategory(row.category, row.type);
  if (category === 'alert' || category === 'notice') {
    return $t('inbox.sender.system');
  }
  return undefined;
}

function mapInboxToNotification(row: InboxMessageRow): NotificationItem {
  const category = resolveInboxCategory(row.category, row.type);
  const meta = getInboxCategoryMeta(category);

  return {
    id: row.id,
    avatar: row.sender?.avatar || preferences.app.defaultAvatar,
    category,
    date: formatRelativeTime(row.created_at, relativeLocale.value),
    icon: meta.icon,
    isRead: row.is_read === 1,
    link: row.link || '/dashboard/inbox',
    message: row.content || row.title,
    priority: row.priority,
    senderName: resolveSenderName(row),
    title: row.title,
  };
}

async function loadInboxNotifications() {
  if (!accessStore.accessToken || !canUseInbox.value) {
    inboxStore.reset();
    return;
  }
  await inboxStore.refresh();
}

async function loadExceptionLogMenuBadge() {
  if (!accessStore.accessToken || !canUseExceptionLog.value) {
    return;
  }
  await refreshExceptionLogMenuBadge((code) => hasAccessByCodes([code]));
}

onMounted(() => {
  loadInboxNotifications();
  loadExceptionLogMenuBadge();
});

watch(
  () => [accessStore.accessToken, canUseInbox.value] as const,
  () => {
    loadInboxNotifications();
  },
);

watch(
  () =>
    [
      accessStore.accessToken,
      canUseExceptionLog.value,
      accessStore.isAccessChecked,
    ] as const,
  () => {
    loadExceptionLogMenuBadge();
  },
);

const menus = computed(() => [
  {
    handler: () => {
      router.push('/profile');
    },
    icon: 'lucide:user',
    text: $t('page.auth.profile'),
  },
  {
    handler: () => {
      openWindow(VBEN_DOC_URL, {
        target: '_blank',
      });
    },
    icon: BookOpenText,
    text: $t('ui.widgets.document'),
  },
  {
    handler: () => {
      openWindow(VBEN_GITHUB_URL, {
        target: '_blank',
      });
    },
    icon: SvgGithubIcon,
    text: 'GitHub',
  },
  {
    handler: () => {
      openWindow(`${VBEN_GITHUB_URL}/issues`, {
        target: '_blank',
      });
    },
    icon: CircleHelp,
    text: $t('ui.widgets.qa'),
  },
]);

const avatar = computed(() => {
  return userStore.userInfo?.avatar ?? preferences.app.defaultAvatar;
});

const userEmail = computed(() => userStore.userInfo?.desc || '');
const userTagText = computed(() => {
  const roles = userStore.userInfo?.roles ?? [];
  if (roles.includes('super_admin')) {
    return 'Super';
  }
  if (!userEmail.value) {
    return 'Incomplete';
  }
  if (roles.length > 0) {
    return 'Admin';
  }
  return undefined;
});

async function handleLogout() {
  await authStore.logout(false);
}

function handleNoticeClear() {
  Modal.confirm({
    cancelText: $t('common.cancel'),
    content: $t('inbox.clearReadConfirm'),
    okText: $t('ui.widgets.clearNotifications'),
    title: $t('common.prompt'),
    async onOk() {
      try {
        await clearReadInboxMessages();
        inboxStore.notifyListChanged();
        await loadInboxNotifications();
      } catch {
        // ignore
      }
    },
  });
}

async function markRead(id: number | string) {
  const item = notifications.value.find((entry) => entry.id === id);
  if (!item || item.isRead) {
    return;
  }
  try {
    await markInboxMessageRead(Number(id));
    await inboxStore.markMessageRead(Number(id));
  } catch {
    // ignore
  }
}

async function remove(id: number | string) {
  try {
    await deleteInboxMessage(Number(id));
    message.success($t('crud.deleted'));
    await inboxStore.removeMessage(Number(id));
  } catch {
    // ignore
  }
}

async function handleMakeAll() {
  try {
    await markAllInboxMessagesRead();
    inboxStore.notifyListChanged();
    await inboxStore.refresh();
  } catch {
    // ignore
  }
}

function markNotificationRowReadIfNeeded(row: InboxMessageRow) {
  if (row.is_read === 0) {
    row.is_read = 1;
    void markInboxMessageRead(row.id).then(() =>
      inboxStore.markMessageRead(row.id),
    );
  }
}

function handleViewNotification(item: NotificationItem) {
  const row = recentMessages.value.find((entry) => entry.id === item.id);
  if (!row) {
    return;
  }

  markNotificationRowReadIfNeeded(row);
  void detailDrawerRef.value?.open(row.id, row, {
    list: recentMessages.value,
    onSelect: markNotificationRowReadIfNeeded,
  });
}

function handleViewAllNotifications() {
  if (activeCategory.value === INBOX_ALL_CATEGORY_KEY) {
    router.push('/dashboard/inbox');
    return;
  }

  router.push({
    path: '/dashboard/inbox',
    query: { category: activeCategory.value },
  });
}

function handleLoadMoreNotifications() {
  void inboxStore.loadMore();
}

function handleNotificationCategoryChange(category: string) {
  void inboxStore.setActiveCategory(category);
}
watch(
  () => ({
    enable: preferences.app.watermark,
    content: preferences.app.watermarkContent,
  }),
  async ({ enable, content }) => {
    if (enable) {
      await updateWatermark({
        content:
          content ||
          `${userStore.userInfo?.username} - ${userStore.userInfo?.realName}`,
      });
    } else {
      destroyWatermark();
    }
  },
  {
    immediate: true,
  },
);
</script>

<template>
  <BasicLayout @clear-preferences-and-logout="handleLogout">
    <template #logo-text>
      <div
        v-if="siteSubtitle"
        class="flex min-w-0 flex-1 flex-col justify-center overflow-hidden"
        :title="sidebarBrandTitle"
      >
        <span
          class="truncate text-[13px] leading-tight font-semibold text-foreground"
        >
          {{ preferences.app.name }}
        </span>
        <span
          class="mt-0.5 truncate text-[10px] leading-tight font-normal text-muted-foreground"
        >
          {{ siteSubtitle }}
        </span>
      </div>
      <span
        v-else
        class="text-foreground truncate font-semibold text-nowrap"
      >
        {{ preferences.app.name }}
      </span>
    </template>
    <template #user-dropdown>
      <UserDropdown
        :avatar
        :menus
        :text="userStore.userInfo?.realName"
        :description="userEmail"
        :tag-text="userTagText"
        @logout="handleLogout"
      />
    </template>
    <template #timezone>
      <TimezoneButton
        v-if="canUpdateSiteTimezone"
        class="mt-0.5 mr-1"
      />
    </template>
    <template v-if="canUseInbox" #notification>
      <Notification
        ref="notificationRef"
        :active-category="activeCategory"
        :category-tabs="notificationCategoryTabs"
        :count="unreadCount"
        :dot="showDot"
        :has-more="hasMore"
        :loading="inboxLoading"
        :loading-more="loadingMore"
        :notifications="notifications"
        @category-change="handleNotificationCategoryChange"
        @clear="handleNoticeClear"
        @load-more="handleLoadMoreNotifications"
        @read="(item) => item.id && markRead(item.id)"
        @remove="(item) => item.id && remove(item.id)"
        @make-all="handleMakeAll"
        @view="handleViewNotification"
        @view-all="handleViewAllNotifications"
      />
    </template>
    <template #extra>
      <DetailDrawer
        v-if="canUseInbox"
        ref="detailDrawerRef"
        @navigate="notificationRef?.close()"
      />
      <AuthenticationLoginExpiredModal
        v-model:open="accessStore.loginExpired"
        :avatar
      >
        <LoginForm />
      </AuthenticationLoginExpiredModal>
    </template>
    <template #lock-screen>
      <LockScreen :avatar @to-login="handleLogout" />
    </template>
  </BasicLayout>
</template>
