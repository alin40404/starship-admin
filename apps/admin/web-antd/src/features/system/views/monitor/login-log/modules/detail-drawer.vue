<script lang="ts" setup>
import type { LoginLogRow } from '#/features/system/api/monitor';

import { computed, ref } from 'vue';

import { useVbenDrawer } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { formatDateTime } from '@vben/utils';

import { message, Spin, Tag } from 'ant-design-vue';

import { fetchLoginLog } from '#/features/system/api/monitor';
import {
  getMonitorLoginActionTagOptions,
  getMonitorLoginStatusTagOptions,
} from '#/features/system/constants/monitor-permissions';
import { $t } from '#/locales';

function resolveTagOption<
  T extends { color: string; label: string; value: unknown },
>(options: readonly T[], value: unknown) {
  return options.find((item) => item.value === value);
}

const loading = ref(false);
const detail = ref<LoginLogRow | null>(null);
const copiedKey = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;

const actionTag = computed(() =>
  detail.value
    ? resolveTagOption(getMonitorLoginActionTagOptions(), detail.value.action)
    : undefined,
);

const statusTag = computed(() =>
  detail.value
    ? resolveTagOption(getMonitorLoginStatusTagOptions(), detail.value.status)
    : undefined,
);

async function copyText(text: string, key: string) {
  if (!text) return;
  try {
    await navigator.clipboard.writeText(text);
    copiedKey.value = key;
    if (copiedTimer) clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => {
      copiedKey.value = null;
    }, 1500);
    message.success($t('monitor.shared.copied'));
  } catch {
    message.error($t('monitor.shared.copyFailed'));
  }
}

const [Drawer, drawerApi] = useVbenDrawer({
  closeOnClickModal: true,
  showConfirmButton: false,
  onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      copiedKey.value = null;
      if (copiedTimer) {
        clearTimeout(copiedTimer);
        copiedTimer = null;
      }
      return;
    }
    drawerApi.setState({
      cancelText: $t('system.shared.close'),
      showConfirmButton: false,
    });
  },
});

async function show(id: number, preview?: LoginLogRow) {
  detail.value = preview?.id === id ? preview : null;
  loading.value = !detail.value;
  drawerApi.open();
  try {
    detail.value = await fetchLoginLog(id);
  } finally {
    loading.value = false;
  }
}

defineExpose({ open: show });
</script>

<template>
  <Drawer
    :title="$t('monitor.loginLog.detailTitle')"
    class="max-w-[560px] w-[92vw]"
  >
    <Spin :spinning="loading" wrapper-class-name="w-full">
      <div v-if="detail" class="space-y-4">
        <!-- 顶部核心摘要卡 -->
        <div class="border-border bg-muted/25 rounded border px-4 py-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="text-foreground min-w-0 flex-1 text-base font-semibold leading-snug">
              {{ detail.username || '—' }}
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-1.5">
              <Tag v-if="actionTag" class="m-0" :color="actionTag.color">
                {{ actionTag.label }}
              </Tag>
              <Tag v-if="statusTag" class="m-0" :color="statusTag.color">
                {{ statusTag.label }}
              </Tag>
            </div>
          </div>

          <div
            class="border-border/60 text-muted-foreground mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 border-t pt-2.5 text-xs"
          >
            <span class="inline-flex items-center gap-1.5 font-mono">
              <IconifyIcon class="size-3.5 shrink-0" icon="lucide:globe" />
              <span>{{ detail.ip || '—' }}</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
              <IconifyIcon class="size-3.5 shrink-0" icon="lucide:clock" />
              <span>
                {{ detail.created_at ? formatDateTime(detail.created_at) : '—' }}
              </span>
            </span>
          </div>
        </div>

        <!-- 登录元信息（2列键值网格） -->
        <div class="border-border bg-background rounded border px-4 py-3">
          <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('monitor.shared.action') }}
              </div>
              <div>
                <Tag v-if="actionTag" class="m-0" :color="actionTag.color">
                  {{ actionTag.label }}
                </Tag>
                <span v-else class="text-muted-foreground text-sm">—</span>
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('monitor.shared.status') }}
              </div>
              <div>
                <Tag v-if="statusTag" class="m-0" :color="statusTag.color">
                  {{ statusTag.label }}
                </Tag>
                <span v-else class="text-muted-foreground text-sm">—</span>
              </div>
            </div>

            <div class="min-w-0 sm:col-span-2">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('monitor.shared.message') }}
              </div>
              <div
                class="border-border bg-muted/30 text-foreground rounded border px-2.5 py-1.5 text-sm leading-relaxed"
              >
                {{ detail.message || '—' }}
              </div>
            </div>

            <div class="min-w-0 sm:col-span-2">
              <div class="mb-1 flex items-center justify-between gap-2">
                <span class="text-muted-foreground text-xs">User-Agent</span>
                <button
                  v-if="detail.user_agent"
                  class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
                  :class="
                    copiedKey === 'ua'
                      ? 'text-emerald-600 dark:text-emerald-400'
                      : 'text-muted-foreground hover:text-primary'
                  "
                  type="button"
                  @click="copyText(detail.user_agent, 'ua')"
                >
                  <IconifyIcon
                    class="size-3.5"
                    :icon="copiedKey === 'ua' ? 'lucide:check' : 'lucide:copy'"
                  />
                  <span>{{
                    copiedKey === 'ua'
                      ? $t('monitor.shared.copied')
                      : $t('monitor.shared.copy')
                  }}</span>
                </button>
              </div>
              <div class="text-foreground/80 break-all text-xs leading-relaxed">
                {{ detail.user_agent || '—' }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </Spin>
  </Drawer>
</template>
