<script lang="ts" setup>
import type { InboxMessageRow } from '#/features/system/api/inbox';

import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';

import { useVbenDrawer } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { formatDateTime } from '@vben/utils';

import { Button, message, Spin, Tag } from 'ant-design-vue';

import { fetchInboxMessage } from '#/features/system/api/inbox';
import {
  INBOX_CATEGORY_OPTIONS,
  INBOX_MESSAGE_TYPE_OPTIONS,
  INBOX_PRIORITY_OPTIONS,
  resolveInboxCategory,
} from '#/features/system/constants/inbox-permissions';
import { $t } from '#/locales';

export interface InboxDetailOpenOptions {
  /** 是否从右上角通知盒子打开（展示「返回通知」按钮） */
  fromNotification?: boolean;
  /** 当前列表上下文，用于支持「上一条 / 下一条」连续翻阅 */
  list?: InboxMessageRow[];
  /** 切换条目时的回调（如自动标为已读） */
  onSelect?: (row: InboxMessageRow) => void;
}

const emit = defineEmits<{
  dismissAll: [];
  returnToList: [];
}>();

const router = useRouter();

const loading = ref(false);
const detail = ref<InboxMessageRow | null>(null);
const copied = ref(false);
const contextList = ref<InboxMessageRow[]>([]);
const fromNotification = ref(false);
let onSelectCallback: ((row: InboxMessageRow) => void) | undefined;
let copiedTimer: ReturnType<typeof setTimeout> | null = null;
let closingMode: 'dismiss' | 'return' | null = null;
let fetchSeq = 0;

const currentIndex = computed(() => {
  if (!detail.value || contextList.value.length === 0) {
    return -1;
  }
  return contextList.value.findIndex((item) => item.id === detail.value?.id);
});

const hasPrev = computed(() => currentIndex.value > 0);
const hasNext = computed(
  () =>
    currentIndex.value >= 0 &&
    currentIndex.value < contextList.value.length - 1,
);
const showPager = computed(
  () => contextList.value.length > 1 && currentIndex.value >= 0,
);

function typeLabel(type: string) {
  const option = INBOX_MESSAGE_TYPE_OPTIONS.find((item) => item.value === type);
  return option ? $t(option.labelKey) : type;
}

function categoryLabel(item: InboxMessageRow) {
  const category = resolveInboxCategory(item.category, item.type);
  const option = INBOX_CATEGORY_OPTIONS.find((o) => o.value === category);
  return option ? $t(option.labelKey) : category;
}

function priorityLabel(priority: string) {
  const option = INBOX_PRIORITY_OPTIONS.find((item) => item.value === priority);
  return option ? $t(option.labelKey) : priority;
}

function categoryColor(item: InboxMessageRow) {
  const category = resolveInboxCategory(item.category, item.type);
  return (
    INBOX_CATEGORY_OPTIONS.find((o) => o.value === category)?.color ?? 'default'
  );
}

function typeColor(type: string) {
  return (
    INBOX_MESSAGE_TYPE_OPTIONS.find((item) => item.value === type)?.color ??
    'default'
  );
}

function priorityColor(priority: string) {
  return (
    INBOX_PRIORITY_OPTIONS.find((item) => item.value === priority)?.color ??
    'default'
  );
}

function senderLabel(item: InboxMessageRow) {
  if (item.sender?.real_name || item.sender?.username) {
    return item.sender.real_name || item.sender.username;
  }
  return $t('inbox.sender.system');
}

function isExternalLink(link: string) {
  return /^https?:\/\//i.test(link);
}

async function copyContent() {
  const text = detail.value?.content;
  if (!text) return;
  try {
    await navigator.clipboard.writeText(text);
    copied.value = true;
    if (copiedTimer) clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => {
      copied.value = false;
    }, 1500);
    message.success($t('inbox.detail.copied'));
  } catch {
    message.error($t('inbox.detail.copyFailed'));
  }
}

async function loadMessage(id: number, preview?: InboxMessageRow) {
  const seq = ++fetchSeq;
  copied.value = false;
  detail.value = preview?.id === id ? preview : null;
  loading.value = !detail.value;

  try {
    const fresh = await fetchInboxMessage(id);
    if (seq === fetchSeq) {
      detail.value = fresh;
    }
  } finally {
    if (seq === fetchSeq) {
      loading.value = false;
    }
  }
}

function navigateSibling(offset: -1 | 1) {
  const targetIndex = currentIndex.value + offset;
  const target = contextList.value[targetIndex];
  if (!target) {
    return;
  }
  onSelectCallback?.(target);
  void loadMessage(target.id, target);
}

function handleReturnToList() {
  closingMode = 'return';
  drawerApi.close();
}

function handleClose() {
  closingMode = 'dismiss';
  drawerApi.close();
}

function handleOpenLink() {
  const link = detail.value?.link;
  if (!link) return;
  if (isExternalLink(link)) {
    window.open(link, '_blank', 'noopener,noreferrer');
    return;
  }
  closingMode = 'dismiss';
  drawerApi.close();
  void router.push(link);
}

const [Drawer, drawerApi] = useVbenDrawer({
  closeOnClickModal: true,
  showCancelButton: false,
  showConfirmButton: false,
  zIndex: 2100,
  onOpenChange(isOpen: boolean) {
    if (!isOpen) {
      copied.value = false;
      if (copiedTimer) {
        clearTimeout(copiedTimer);
        copiedTimer = null;
      }
      const mode = closingMode;
      closingMode = null;
      if (fromNotification.value) {
        if (mode === 'return') {
          emit('returnToList');
        } else {
          emit('dismissAll');
        }
      }
    }
  },
});

async function show(
  id: number,
  preview?: InboxMessageRow,
  options?: InboxDetailOpenOptions,
) {
  closingMode = null;
  fromNotification.value = Boolean(options?.fromNotification);
  contextList.value = options?.list ? [...options.list] : [];
  onSelectCallback = options?.onSelect;

  drawerApi.open();
  await loadMessage(id, preview);
}

defineExpose({ open: show });
</script>

<template>
  <Drawer
    :title="$t('inbox.detail.title')"
    class="inbox-detail-drawer max-w-[560px] w-[92vw]"
  >
    <Spin :spinning="loading" wrapper-class-name="w-full">
      <div v-if="detail" class="space-y-4">
        <!-- 顶部核心摘要卡 -->
        <div class="border-border bg-muted/25 rounded border px-4 py-3">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div
              class="text-foreground min-w-0 flex-1 text-base font-semibold leading-snug"
            >
              {{ detail.title || '—' }}
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-1.5">
              <Tag class="m-0" :color="categoryColor(detail)">
                {{ categoryLabel(detail) }}
              </Tag>
              <Tag class="m-0" :color="priorityColor(detail.priority)">
                {{ priorityLabel(detail.priority) }}
              </Tag>
            </div>
          </div>

          <div
            class="border-border/60 text-muted-foreground mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 border-t pt-2.5 text-xs"
          >
            <span class="inline-flex items-center gap-1.5">
              <IconifyIcon class="size-3.5 shrink-0" icon="lucide:user" />
              <span>{{ senderLabel(detail) }}</span>
            </span>
            <span class="inline-flex items-center gap-1.5">
              <IconifyIcon class="size-3.5 shrink-0" icon="lucide:clock" />
              <span>
                {{ detail.created_at ? formatDateTime(detail.created_at) : '—' }}
              </span>
            </span>
          </div>
        </div>

        <!-- 消息元信息（2列键值网格） -->
        <div class="border-border bg-background rounded border px-4 py-3">
          <div class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('inbox.columns.category') }}
              </div>
              <div>
                <Tag class="m-0" :color="categoryColor(detail)">
                  {{ categoryLabel(detail) }}
                </Tag>
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('inbox.columns.type') }}
              </div>
              <div>
                <Tag class="m-0" :color="typeColor(detail.type)">
                  {{ typeLabel(detail.type) }}
                </Tag>
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('inbox.columns.priority') }}
              </div>
              <div>
                <Tag class="m-0" :color="priorityColor(detail.priority)">
                  {{ priorityLabel(detail.priority) }}
                </Tag>
              </div>
            </div>

            <div class="min-w-0">
              <div class="text-muted-foreground mb-1 text-xs">
                {{ $t('inbox.columns.status') }}
              </div>
              <div>
                <Tag
                  class="m-0"
                  :color="detail.is_read === 1 ? 'default' : 'blue'"
                >
                  {{
                    detail.is_read === 1
                      ? $t('inbox.readStatus.read')
                      : $t('inbox.readStatus.unread')
                  }}
                </Tag>
              </div>
            </div>
          </div>
        </div>

        <!-- 消息内容独立卡片 -->
        <div class="border-border bg-background overflow-hidden rounded border">
          <div
            class="border-border/70 bg-muted/30 flex items-center justify-between gap-2 border-b px-3.5 py-2"
          >
            <span
              class="text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
            >
              <IconifyIcon
                class="text-primary size-3.5 shrink-0"
                icon="lucide:file-text"
              />
              <span>{{ $t('inbox.detail.content') }}</span>
            </span>
            <button
              v-if="detail.content"
              class="inline-flex cursor-pointer items-center gap-1 text-xs transition"
              :class="
                copied
                  ? 'text-emerald-600 dark:text-emerald-400'
                  : 'text-muted-foreground hover:text-primary'
              "
              type="button"
              @click="copyContent"
            >
              <IconifyIcon
                class="size-3.5"
                :icon="copied ? 'lucide:check' : 'lucide:copy'"
              />
              <span>{{
                copied ? $t('inbox.detail.copied') : $t('inbox.detail.copy')
              }}</span>
            </button>
          </div>
          <div
            class="text-foreground whitespace-pre-wrap break-words px-4 py-3 text-sm leading-relaxed"
          >
            {{ detail.content || '—' }}
          </div>
        </div>

        <!-- 快捷入口卡片 -->
        <div
          v-if="detail.link"
          class="border-border bg-background flex items-center justify-between gap-3 rounded border px-4 py-3"
        >
          <div class="min-w-0 flex-1">
            <div class="text-muted-foreground mb-0.5 text-xs">
              {{ $t('inbox.detail.link') }}
            </div>
            <div class="text-foreground/80 truncate font-mono text-xs">
              {{ detail.link }}
            </div>
          </div>
          <Button
            class="group inline-flex shrink-0 items-center gap-1 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md active:translate-y-0"
            size="small"
            type="primary"
            @click="handleOpenLink"
          >
            <span>{{ $t('inbox.detail.openLink') }}</span>
            <IconifyIcon
              class="size-3.5 transition-transform duration-200"
              :class="
                isExternalLink(detail.link)
                  ? 'group-hover:translate-x-0.5 group-hover:-translate-y-0.5'
                  : 'group-hover:translate-x-1'
              "
              :icon="
                isExternalLink(detail.link)
                  ? 'lucide:external-link'
                  : 'lucide:arrow-right'
              "
            />
          </Button>
        </div>
      </div>
    </Spin>

    <template #footer>
      <div class="flex w-full items-center justify-between gap-2">
        <div v-if="showPager" class="flex items-center gap-2">
          <Button
            class="inline-flex items-center gap-1"
            :disabled="!hasPrev"
            @click="navigateSibling(-1)"
          >
            <IconifyIcon class="size-3.5 shrink-0" icon="lucide:chevron-left" />
            <span>{{ $t('inbox.detail.prev') }}</span>
          </Button>
          <span class="text-muted-foreground min-w-10 text-center font-mono text-xs">
            {{ currentIndex + 1 }} / {{ contextList.length }}
          </span>
          <Button
            class="inline-flex items-center gap-1"
            :disabled="!hasNext"
            @click="navigateSibling(1)"
          >
            <span>{{ $t('inbox.detail.next') }}</span>
            <IconifyIcon class="size-3.5 shrink-0" icon="lucide:chevron-right" />
          </Button>
        </div>
        <div v-else />

        <div class="flex items-center gap-2">
          <Button
            v-if="fromNotification"
            class="inline-flex items-center gap-1.5 !border-primary/35 !bg-primary/10 !text-primary transition-colors hover:!border-primary/60 hover:!bg-primary/15"
            @click="handleReturnToList"
          >
            <IconifyIcon class="size-3.5 shrink-0" icon="lucide:undo-2" />
            <span>{{ $t('inbox.detail.backToNotifications') }}</span>
          </Button>
          <Button @click="handleClose">
            {{ $t('system.shared.close') }}
          </Button>
        </div>
      </div>
    </template>
  </Drawer>
</template>
