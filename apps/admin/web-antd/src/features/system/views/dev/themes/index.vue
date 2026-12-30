<script lang="ts" setup>
import type { ThemeRow } from '#/features/system/api/dev-theme';

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { useAccess } from '@vben/access';
import { Page } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { preferences } from '@vben/preferences';

import { Button, Input, message, Modal, Spin } from 'ant-design-vue';

import {
  deleteTheme,
  disableTheme,
  enableTheme,
  fetchThemes,
  installTheme,
  switchTheme,
  uninstallTheme,
} from '#/features/system/api/dev-theme';
import { THEME_PERMISSIONS } from '#/features/system/constants/theme-permissions';
import { $t } from '#/locales';

import DetailDrawer from './modules/detail-drawer.vue';
import FlowView from './modules/flow-view.vue';

const detailDrawerRef = ref<InstanceType<typeof DetailDrawer>>();
const loading = ref(false);
const refreshing = ref(false);
const busyActions = ref<Record<string, string>>({});
let spinTimer: ReturnType<typeof setTimeout> | null = null;
const keyword = ref('');
const allRows = ref<ThemeRow[]>([]);

const { hasAccessByCodes } = useAccess();

const themeAccess = {
  can: (code: string) =>
    hasAccessByCodes([THEME_PERMISSIONS.MANAGE, code]),
};

const filteredRows = computed(() => {
  const key = keyword.value.trim().toLowerCase();
  if (!key) {
    return allRows.value;
  }

  return allRows.value.filter((row) => {
    const haystack = [
      row.slug,
      row.title,
      row.name,
      row.description ?? '',
      row.type,
      row.type_label ?? '',
    ]
      .join(' ')
      .toLowerCase();
    return haystack.includes(key);
  });
});

async function reload() {
  if (spinTimer) {
    clearTimeout(spinTimer);
    spinTimer = null;
  }
  const startedAt = Date.now();
  loading.value = true;
  refreshing.value = true;
  try {
    allRows.value = await fetchThemes();
  } finally {
    loading.value = false;
    const remain = Math.max(0, 320 - (Date.now() - startedAt));
    if (remain > 0) {
      spinTimer = setTimeout(() => {
        refreshing.value = false;
        spinTimer = null;
      }, remain);
    } else {
      refreshing.value = false;
    }
  }
}

async function runAction(
  slug: string,
  code: string,
  action: () => Promise<unknown>,
  successMessage: string,
  options?: { closeDetailSlug?: string; refreshDetailSlug?: string },
) {
  if (busyActions.value[slug]) {
    return;
  }
  busyActions.value = { ...busyActions.value, [slug]: code };
  try {
    await action();
    message.success(successMessage);
    await reload();
    if (options?.closeDetailSlug) {
      detailDrawerRef.value?.closeIfOpen(options.closeDetailSlug);
    } else if (options?.refreshDetailSlug) {
      await detailDrawerRef.value?.refreshIfOpen(options.refreshDetailSlug);
    }
  } finally {
    const next = { ...busyActions.value };
    delete next[slug];
    busyActions.value = next;
  }
}

function confirmAction(
  title: string,
  content: string,
  onOk: () => Promise<void>,
) {
  Modal.confirm({
    title,
    content,
    maskStyle: { backdropFilter: 'blur(6px)' },
    zIndex: 2500,
    okText: $t('common.confirm'),
    cancelText: $t('common.cancel'),
    onOk,
  });
}

function onAction(code: string, row: ThemeRow) {
  if (code === 'detail') {
    detailDrawerRef.value?.open(row);
    return;
  }

  if (code === 'install') {
    void runAction(
      row.slug,
      'install',
      () => installTheme(row.slug),
      $t('dev.shared.installSuccess'),
      { refreshDetailSlug: row.slug },
    );
    return;
  }

  if (code === 'enable') {
    void runAction(
      row.slug,
      'enable',
      () => enableTheme(row.slug),
      $t('dev.themes.enabledSuccess'),
      { refreshDetailSlug: row.slug },
    );
    return;
  }

  if (code === 'switch') {
    confirmAction(
      $t('dev.themes.switchTitle'),
      $t('dev.themes.switchConfirm', [row.title]),
      async () => {
        await runAction(
          row.slug,
          'switch',
          () => switchTheme(row.slug, row.type),
          $t('dev.themes.switchedSuccess'),
          { refreshDetailSlug: row.slug },
        );
      },
    );
    return;
  }

  if (code === 'disable') {
    confirmAction(
      $t('dev.themes.disableTitle'),
      $t('dev.themes.disableConfirm', [row.title]),
      async () => {
        await runAction(
          row.slug,
          'disable',
          () => disableTheme(row.slug),
          $t('dev.themes.disabledSuccess'),
          { refreshDetailSlug: row.slug },
        );
      },
    );
    return;
  }

  if (code === 'uninstall') {
    confirmAction(
      $t('dev.themes.uninstallTitle'),
      $t('dev.themes.uninstallConfirm', [row.title]),
      async () => {
        await runAction(
          row.slug,
          'uninstall',
          () => uninstallTheme(row.slug),
          $t('dev.shared.uninstallSuccess'),
          { refreshDetailSlug: row.slug },
        );
      },
    );
    return;
  }

  if (code === 'delete') {
    confirmAction(
      $t('dev.themes.deleteTitle'),
      $t('dev.themes.deleteConfirm', [row.title]),
      async () => {
        await runAction(
          row.slug,
          'delete',
          () => deleteTheme(row.slug),
          $t('dev.themes.deleteSuccess'),
          { closeDetailSlug: row.slug },
        );
      },
    );
  }
}

onMounted(() => {
  void reload();
});

onBeforeUnmount(() => {
  if (spinTimer) {
    clearTimeout(spinTimer);
    spinTimer = null;
  }
});

watch(
  () => preferences.app.locale,
  () => {
    void reload();
    void detailDrawerRef.value?.refreshIfOpen();
  },
);
</script>

<template>
  <Page auto-content-height>
    <div class="flex h-full min-h-0 flex-col">
      <DetailDrawer
        ref="detailDrawerRef"
        :access="themeAccess"
        :busy-actions="busyActions"
        @action="onAction"
      />

      <div
        class="bg-card flex min-h-0 flex-1 flex-col overflow-hidden rounded-lg border border-border"
      >
        <div
          class="flex shrink-0 items-center justify-between gap-3 border-b border-border px-4 py-3"
        >
          <div class="theme-toolbar-search">
            <Input
              v-model:value="keyword"
              allow-clear
              class="theme-toolbar-search__input"
              :placeholder="$t('dev.themes.searchPlaceholder')"
            >
              <template #prefix>
                <IconifyIcon
                  class="theme-toolbar-search__prefix-icon"
                  icon="lucide:search"
                />
              </template>
            </Input>
            <span class="theme-toolbar-search__total">
              {{ $t('dev.themes.totalCount', [allRows.length]) }}
            </span>
          </div>
          <Button class="refresh-btn" :disabled="loading" @click="reload">
            <IconifyIcon
              class="size-4 shrink-0"
              :class="{ 'refresh-icon--spinning': refreshing }"
              icon="lucide:refresh-cw"
            />
            {{ $t('common.refresh') }}
          </Button>
        </div>

        <div class="relative min-h-0 flex-1 p-4">
          <div
            v-if="loading && allRows.length === 0"
            class="absolute inset-0 z-10 flex items-center justify-center bg-card/60"
          >
            <Spin />
          </div>
          <FlowView
            :access="themeAccess"
            :busy-actions="busyActions"
            :loading="loading && allRows.length === 0"
            :rows="filteredRows"
            @action="onAction"
          />
        </div>
      </div>
    </div>
  </Page>
</template>

<style scoped>
.theme-toolbar-search {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  flex: 1;
}

.theme-toolbar-search__input {
  width: min(280px, 46vw);
}

.theme-toolbar-search__input.ant-input-affix-wrapper {
  height: 32px;
  border-radius: var(--radius);
}

.theme-toolbar-search__prefix-icon {
  width: 0.875rem;
  height: 0.875rem;
  color: hsl(var(--muted-foreground));
}

.theme-toolbar-search__total {
  flex-shrink: 0;
  color: hsl(var(--muted-foreground));
  font-size: 0.875rem;
  line-height: 1.5;
  white-space: nowrap;
}

.refresh-btn {
  display: inline-flex;
  gap: 0;
  align-items: center;
  justify-content: center;
}

.refresh-icon--spinning {
  animation: refresh-spin 0.32s linear infinite;
}

@keyframes refresh-spin {
  from {
    transform: rotate(0deg);
  }

  to {
    transform: rotate(180deg);
  }
}
</style>
