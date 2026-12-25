<script lang="ts" setup>
import type { ExceptionLogRow } from '#/features/system/api/monitor';

import { computed, ref } from 'vue';

import { useVbenDrawer } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { formatDateTime } from '@vben/utils';

import { message, Spin, Tag } from 'ant-design-vue';

import { fetchExceptionLog } from '#/features/system/api/monitor';
import {
  formatExceptionClassLabel,
  getExceptionTypeColor,
  getMonitorExceptionReadTagOptions,
  MONITOR_HTTP_METHOD_TAG_OPTIONS,
} from '#/features/system/constants/monitor-permissions';
import { $t } from '#/locales';

const emit = defineEmits<{
  read: [];
}>();

function resolveTagOption<
  T extends { color: string; label: string; value: unknown },
>(options: readonly T[], value: unknown): T | null {
  return options.find((item) => item.value === value) ?? null;
}

const loading = ref(false);
const detail = ref<ExceptionLogRow | null>(null);
const copiedKey = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;
let pendingLoad: { id: number; wasUnread: boolean } | null = null;
let activeRequestId = 0;

const exceptionTypeTag = computed(() => {
  const exceptionClass = detail.value?.exception_class;
  if (!exceptionClass) {
    return null;
  }

  return {
    color: getExceptionTypeColor(exceptionClass),
    label: formatExceptionClassLabel(exceptionClass),
  };
});

const readStatusTag = computed(() =>
  detail.value
    ? resolveTagOption(getMonitorExceptionReadTagOptions(), detail.value.is_read)
    : null,
);

const methodTag = computed(() =>
  detail.value?.request_method
    ? resolveTagOption(
        MONITOR_HTTP_METHOD_TAG_OPTIONS,
        detail.value.request_method,
      )
    : null,
);

const fileLocation = computed(() => {
  if (!detail.value?.file) {
    return '';
  }
  return detail.value.line != null
    ? `${detail.value.file}:${detail.value.line}`
    : detail.value.file;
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

async function loadPendingDetail() {
  if (!pendingLoad) {
    return;
  }
  const { id, wasUnread } = pendingLoad;
  pendingLoad = null;
  const reqId = ++activeRequestId;
  try {
    const loaded = await fetchExceptionLog(id);
    if (reqId !== activeRequestId) {
      return;
    }
    detail.value = loaded;
    if (wasUnread) {
      emit('read');
    }
  } finally {
    if (reqId === activeRequestId) {
      loading.value = false;
    }
  }
}

const [Drawer, drawerApi] = useVbenDrawer({
  closeOnClickModal: true,
  showConfirmButton: false,
  onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      activeRequestId++;
      pendingLoad = null;
      loading.value = false;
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
  onOpened() {
    void loadPendingDetail();
  },
});

function show(id: number, preview?: ExceptionLogRow) {
  const hasPreview = preview?.id === id;
  detail.value = hasPreview ? preview : null;
  loading.value = !hasPreview;
  pendingLoad = {
    id,
    wasUnread: !(hasPreview && preview.is_read === 1),
  };
  drawerApi.open();
}

defineExpose({ open: show });
</script>

<template>
  <Drawer
    :title="$t('monitor.exceptionLog.detailTitle')"
    class="max-w-[720px] w-[92vw]"
  >
    <Spin :spinning="loading" wrapper-class-name="w-full">
      <div v-if="detail" class="space-y-4">
        <!-- 顶部核心摘要卡 -->
        <div class="border-border bg-muted/25 rounded border px-4 py-3">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
              <Tag
                v-if="exceptionTypeTag"
                class="m-0 font-medium"
                :color="exceptionTypeTag.color"
              >
                {{ exceptionTypeTag.label }}
              </Tag>
              <span
                v-else
                class="text-foreground text-base font-semibold leading-snug"
              >
                —
              </span>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-1.5">
              <Tag v-if="methodTag" class="m-0" :color="methodTag.color">
                {{ methodTag.label }}
              </Tag>
              <Tag
                v-else-if="detail.request_method"
                class="m-0"
                color="default"
              >
                {{ detail.request_method }}
              </Tag>
              <Tag
                v-if="readStatusTag"
                class="m-0"
                :color="readStatusTag.color"
              >
                {{ readStatusTag.label }}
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

          <div
            v-if="detail.log_hint"
            class="bg-primary/[0.06] text-foreground/75 mt-3 flex items-start gap-1.5 rounded px-2.5 py-1.5 text-xs leading-relaxed"
          >
            <IconifyIcon
              class="text-primary mt-0.5 size-3.5 shrink-0"
              icon="lucide:info"
            />
            <span class="break-all">{{ detail.log_hint }}</span>
          </div>
        </div>

        <!-- 异常消息独立错误区块 -->
        <div
          class="border-destructive/30 bg-background overflow-hidden rounded border"
        >
          <div
            class="border-destructive/20 bg-destructive/[0.06] flex items-center justify-between gap-2 border-b px-3.5 py-2"
          >
            <span
              class="text-destructive inline-flex items-center gap-1.5 text-xs font-medium"
            >
              <IconifyIcon
                class="size-3.5 shrink-0"
                icon="lucide:alert-circle"
              />
              <span>{{ $t('monitor.exceptionLog.columnMessage') }}</span>
            </span>
            <button
              v-if="detail.message"
              class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
              :class="
                copiedKey === 'message'
                  ? 'text-emerald-600 dark:text-emerald-400'
                  : 'text-muted-foreground hover:text-primary'
              "
              type="button"
              @click="copyText(detail.message, 'message')"
            >
              <IconifyIcon
                class="size-3.5"
                :icon="
                  copiedKey === 'message' ? 'lucide:check' : 'lucide:copy'
                "
              />
              <span>{{
                copiedKey === 'message'
                  ? $t('monitor.shared.copied')
                  : $t('monitor.shared.copy')
              }}</span>
            </button>
          </div>
          <pre
            class="bg-destructive/[0.02] text-foreground/90 m-0 max-h-[260px] overflow-auto whitespace-pre-wrap break-all p-3.5 font-mono text-xs leading-6"
          >{{ detail.message || '—' }}</pre>
        </div>

        <!-- 定位与请求信息（2列键值网格） -->
        <div class="border-border bg-background rounded border px-4 py-3">
          <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            <div class="min-w-0 sm:col-span-2">
              <div class="mb-1 flex items-center justify-between gap-2">
                <span class="text-muted-foreground text-xs">Trace ID</span>
                <button
                  v-if="detail.trace_id"
                  class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
                  :class="
                    copiedKey === 'trace_id'
                      ? 'text-emerald-600 dark:text-emerald-400'
                      : 'text-muted-foreground hover:text-primary'
                  "
                  type="button"
                  @click="copyText(detail.trace_id, 'trace_id')"
                >
                  <IconifyIcon
                    class="size-3.5"
                    :icon="
                      copiedKey === 'trace_id' ? 'lucide:check' : 'lucide:copy'
                    "
                  />
                  <span>{{
                    copiedKey === 'trace_id'
                      ? $t('monitor.shared.copied')
                      : $t('monitor.shared.copy')
                  }}</span>
                </button>
              </div>
              <div>
                <Tag
                  v-if="detail.trace_id"
                  class="m-0 max-w-full break-all whitespace-normal font-mono"
                  color="purple"
                >
                  {{ detail.trace_id }}
                </Tag>
                <span v-else class="text-muted-foreground text-sm">—</span>
              </div>
            </div>

            <div class="min-w-0 sm:col-span-2">
              <div class="mb-1 flex items-center justify-between gap-2">
                <span class="text-muted-foreground text-xs">
                  {{ $t('monitor.exceptionLog.columnFile') }} /
                  {{ $t('monitor.exceptionLog.columnLine') }}
                </span>
                <button
                  v-if="fileLocation"
                  class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
                  :class="
                    copiedKey === 'file'
                      ? 'text-emerald-600 dark:text-emerald-400'
                      : 'text-muted-foreground hover:text-primary'
                  "
                  type="button"
                  @click="copyText(fileLocation, 'file')"
                >
                  <IconifyIcon
                    class="size-3.5"
                    :icon="copiedKey === 'file' ? 'lucide:check' : 'lucide:copy'"
                  />
                  <span>{{
                    copiedKey === 'file'
                      ? $t('monitor.shared.copied')
                      : $t('monitor.shared.copy')
                  }}</span>
                </button>
              </div>
              <div
                class="break-all rounded border border-amber-500/30 bg-amber-500/[0.06] px-2.5 py-1.5 font-mono text-xs leading-relaxed text-amber-800 dark:text-amber-300"
              >
                {{ fileLocation || '—' }}
              </div>
            </div>

            <div class="min-w-0 sm:col-span-2">
              <div class="mb-1 flex items-center justify-between gap-2">
                <span class="text-muted-foreground text-xs">
                  {{ $t('monitor.operationLog.requestUrl') }}
                </span>
                <button
                  v-if="detail.request_url"
                  class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
                  :class="
                    copiedKey === 'url'
                      ? 'text-emerald-600 dark:text-emerald-400'
                      : 'text-muted-foreground hover:text-primary'
                  "
                  type="button"
                  @click="copyText(detail.request_url, 'url')"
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
                {{ detail.request_url || '—' }}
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
      </div>
    </Spin>
  </Drawer>
</template>
