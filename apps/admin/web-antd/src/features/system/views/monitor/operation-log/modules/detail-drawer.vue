<script lang="ts" setup>
import type { OperationLogRow } from '#/features/system/api/monitor';

import { computed, ref } from 'vue';

import { useVbenDrawer } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { formatDateTime } from '@vben/utils';

import { message, Spin, Tag } from 'ant-design-vue';

import { fetchOperationLog } from '#/features/system/api/monitor';
import {
  getOperationLogModuleColor,
  getOperationLogStatusCodeColor,
  MONITOR_HTTP_METHOD_TAG_OPTIONS,
} from '#/features/system/constants/monitor-permissions';
import { $t } from '#/locales';

function resolveTagOption<
  T extends { color: string; label: string; value: unknown },
>(options: readonly T[], value: unknown) {
  return options.find((item) => item.value === value);
}

const loading = ref(false);
const detail = ref<OperationLogRow | null>(null);
const copiedKey = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;

const moduleColor = computed(() =>
  detail.value ? getOperationLogModuleColor(detail.value.module) : 'default',
);

const methodTag = computed(() =>
  detail.value
    ? resolveTagOption(MONITOR_HTTP_METHOD_TAG_OPTIONS, detail.value.method)
    : undefined,
);

const statusCodeColor = computed(() =>
  detail.value
    ? getOperationLogStatusCodeColor(detail.value.status_code)
    : 'default',
);

const contentText = computed(() => {
  if (!detail.value?.content) {
    return '';
  }
  if (typeof detail.value.content === 'string') {
    return detail.value.content;
  }
  return JSON.stringify(detail.value.content, null, 2);
});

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

async function show(id: number, preview?: OperationLogRow) {
  detail.value = preview?.id === id ? preview : null;
  loading.value = !detail.value;
  drawerApi.open();
  try {
    detail.value = await fetchOperationLog(id);
  } finally {
    loading.value = false;
  }
}

defineExpose({ open: show });
</script>

<template>
  <Drawer
    :title="$t('monitor.operationLog.detailTitle')"
    class="max-w-[720px] w-[92vw]"
  >
    <Spin :spinning="loading" wrapper-class-name="w-full">
      <div v-if="detail" class="space-y-4">
        <!-- 顶部核心摘要卡 -->
        <div class="border-border bg-muted/25 rounded border px-4 py-3">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="text-foreground min-w-0 flex-1 text-base font-semibold leading-snug">
              {{ detail.title || '—' }}
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-1.5">
              <Tag v-if="methodTag" class="m-0" :color="methodTag.color">
                {{ methodTag.label }}
              </Tag>
              <Tag v-else-if="detail.method" class="m-0" color="default">
                {{ detail.method }}
              </Tag>
              <Tag
                v-if="detail.status_code != null"
                class="m-0"
                :color="statusCodeColor"
              >
                {{ detail.status_code }}
              </Tag>
              <Tag v-if="detail.module" class="m-0" :color="moduleColor">
                {{ detail.module }}
              </Tag>
            </div>
          </div>

          <div
            class="border-border/60 text-muted-foreground mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 border-t pt-2.5 text-xs"
          >
            <span class="inline-flex items-center gap-1.5">
              <IconifyIcon class="size-3.5 shrink-0" icon="lucide:user" />
              <span>{{ detail.admin_name || '—' }}</span>
            </span>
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

        <!-- 请求元信息（2列键值网格） -->
        <div class="border-border bg-background rounded border px-4 py-3">
          <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('monitor.operationLog.columnAction') }}
              </div>
              <div>
                <Tag
                  v-if="detail.action"
                  class="m-0 max-w-full break-all whitespace-normal font-mono"
                  color="purple"
                >
                  {{ detail.action }}
                </Tag>
                <span v-else class="text-muted-foreground text-sm">—</span>
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('monitor.operationLog.columnModule') }}
              </div>
              <div>
                <Tag v-if="detail.module" class="m-0" :color="moduleColor">
                  {{ detail.module }}
                </Tag>
                <span v-else class="text-muted-foreground text-sm">—</span>
              </div>
            </div>

            <div class="min-w-0 sm:col-span-2">
              <div class="mb-1 flex items-center justify-between gap-2">
                <span class="text-muted-foreground text-xs">
                  {{ $t('monitor.operationLog.requestUrl') }}
                </span>
                <button
                  v-if="detail.url"
                  class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
                  :class="
                    copiedKey === 'url'
                      ? 'text-emerald-600 dark:text-emerald-400'
                      : 'text-muted-foreground hover:text-primary'
                  "
                  type="button"
                  @click="copyText(detail.url, 'url')"
                >
                  <IconifyIcon
                    class="size-3.5"
                    :icon="copiedKey === 'url' ? 'lucide:check' : 'lucide:copy'"
                  />
                  <span>{{
                    copiedKey === 'url'
                      ? $t('monitor.shared.copied')
                      : $t('monitor.shared.copy')
                  }}</span>
                </button>
              </div>
              <div
                class="break-all rounded border border-cyan-500/30 bg-cyan-500/[0.06] px-2.5 py-1.5 font-mono text-xs leading-relaxed text-cyan-800 dark:text-cyan-300"
              >
                {{ detail.url || '—' }}
              </div>
            </div>

            <div class="min-w-0 sm:col-span-2">
              <div class="text-muted-foreground mb-1 text-xs">User-Agent</div>
              <div class="text-foreground/80 break-all text-xs leading-relaxed">
                {{ detail.user_agent || '—' }}
              </div>
            </div>
          </div>
        </div>

        <!-- 请求摘要独立代码块 -->
        <div class="border-border bg-background overflow-hidden rounded border">
          <div
            class="border-border/70 bg-muted/30 flex items-center justify-between gap-2 border-b px-3.5 py-2"
          >
            <span
              class="text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
            >
              <IconifyIcon
                class="text-primary size-3.5 shrink-0"
                icon="lucide:file-code"
              />
              <span>{{ $t('monitor.operationLog.requestSummary') }}</span>
            </span>
            <button
              v-if="contentText"
              class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
              :class="
                copiedKey === 'content'
                  ? 'text-emerald-600 dark:text-emerald-400'
                  : 'text-muted-foreground hover:text-primary'
              "
              type="button"
              @click="copyText(contentText, 'content')"
            >
              <IconifyIcon
                class="size-3.5"
                :icon="copiedKey === 'content' ? 'lucide:check' : 'lucide:copy'"
              />
              <span>{{
                copiedKey === 'content'
                  ? $t('monitor.shared.copied')
                  : $t('monitor.shared.copy')
              }}</span>
            </button>
          </div>
          <pre
            v-if="contentText"
            class="bg-muted/15 text-foreground/90 m-0 max-h-[420px] overflow-auto whitespace-pre-wrap break-all p-3.5 font-mono text-xs leading-6"
          >{{ contentText }}</pre>
          <div v-else class="text-muted-foreground px-3.5 py-6 text-center text-xs">
            —
          </div>
        </div>
      </div>
    </Spin>
  </Drawer>
</template>
