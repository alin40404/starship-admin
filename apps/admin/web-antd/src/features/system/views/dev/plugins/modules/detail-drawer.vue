<script lang="ts" setup>
import type { PluginDetail, PluginRow } from '#/features/system/api/dev-plugin';

import { computed, ref } from 'vue';

import { useVbenModal } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';
import { formatDateTime } from '@vben/utils';

import { Button, message, Popconfirm, Tag } from 'ant-design-vue';

import { fetchPlugin } from '#/features/system/api/dev-plugin';
import {
  getPluginStatusLabel,
  getPluginStatusTagColor,
  getPluginTypeTagColor,
  PLUGIN_PERMISSIONS,
  PLUGIN_STATUS,
} from '#/features/system/constants/plugin-permissions';
import { $t } from '#/locales';

import type { PluginAccessChecker } from '../data';

import PluginCover from './plugin-cover.vue';

const props = defineProps<{
  access: PluginAccessChecker;
  busyActions?: Record<string, string>;
}>();

const emit = defineEmits<{
  action: [code: string, row: PluginRow];
}>();

const isOpen = ref(false);
const detail = ref<PluginDetail | null>(null);

const drawerTitle = computed(() =>
  detail.value
    ? $t('dev.plugins.detailTitle') +
      $t('dev.shared.detailTitleSuffix', [detail.value.title || detail.value.name])
    : $t('dev.plugins.detailTitle'),
);

const [DetailModal, modalApi] = useVbenModal({
  centered: true,
  class: 'w-[min(92vw,760px)]',
  closeOnClickModal: true,
  footer: true,
  footerClass: 'px-5 py-3',
  fullscreenButton: true,
  onOpenChange: (open: boolean) => {
    isOpen.value = open;
  },
  overlayBlur: 6,
  showCancelButton: false,
  showConfirmButton: false,
});

function canInstall(row: PluginRow) {
  return (
    props.access.can(PLUGIN_PERMISSIONS.INSTALL) &&
    row.status === PLUGIN_STATUS.DISCOVERED
  );
}

function canConfig(row: PluginRow) {
  return (
    props.access.can(PLUGIN_PERMISSIONS.CONFIG) &&
    row.has_config &&
    row.installed
  );
}

function canUninstall(row: PluginRow) {
  return (
    props.access.can(PLUGIN_PERMISSIONS.UNINSTALL) &&
    (row.status === PLUGIN_STATUS.INSTALLED ||
      row.status === PLUGIN_STATUS.DISABLED)
  );
}

function canDelete(row: PluginRow) {
  if (!props.access.can(PLUGIN_PERMISSIONS.DELETE)) {
    return false;
  }
  if (row.status !== PLUGIN_STATUS.DISCOVERED) {
    return false;
  }
  if (typeof row.deletable === 'boolean') {
    return row.deletable;
  }
  return true;
}

function canEnable(row: PluginRow) {
  return (
    props.access.can(PLUGIN_PERMISSIONS.ENABLE) &&
    (row.status === PLUGIN_STATUS.INSTALLED ||
      row.status === PLUGIN_STATUS.DISABLED)
  );
}

function canDisable(row: PluginRow) {
  return (
    props.access.can(PLUGIN_PERMISSIONS.DISABLE) &&
    row.status === PLUGIN_STATUS.ENABLED
  );
}

function isActionLoading(code: string) {
  return Boolean(
    detail.value && props.busyActions?.[detail.value.slug] === code,
  );
}

function isOtherActionBusy(code: string) {
  return Boolean(
    detail.value &&
      props.busyActions?.[detail.value.slug] &&
      props.busyActions[detail.value.slug] !== code,
  );
}

function isAnyBusy() {
  return Boolean(detail.value && props.busyActions?.[detail.value.slug]);
}

function getPopconfirmContainer(trigger: HTMLElement) {
  return (
    (trigger.closest('[data-dismissable-layer]') as HTMLElement | null) ??
    trigger.parentElement ??
    document.body
  );
}

function emitAction(code: string) {
  if (!detail.value) return;
  emit('action', code, detail.value);
}

const manifestText = computed(() =>
  detail.value?.manifest
    ? JSON.stringify(detail.value.manifest, null, 2)
    : '',
);

function formatTime(value: string | null) {
  return value ? formatDateTime(value) : '—';
}

async function copyManifest() {
  if (!manifestText.value) return;
  try {
    await navigator.clipboard.writeText(manifestText.value);
    message.success($t('dev.shared.copied'));
  } catch {
    // 剪贴板不可用时静默忽略
  }
}

function buildPluginPreview(row: PluginRow): PluginDetail {
  return {
    ...row,
    config: {},
    config_schema: [],
    manifest: {},
    manifest_path: '',
  };
}

async function loadDetail(slug: string, preview?: PluginRow) {
  if (!preview) {
    modalApi.setState({ loading: true });
    detail.value = null;
  }
  try {
    detail.value = await fetchPlugin(slug);
  } finally {
    modalApi.setState({ loading: false });
  }
}

async function show(row: PluginRow) {
  detail.value = buildPluginPreview(row);
  modalApi.setState({ fullscreen: false, loading: false });
  modalApi.open();
  await loadDetail(row.slug, row);
}

function close() {
  modalApi.close();
}

async function refreshIfOpen(slug?: string) {
  if (!isOpen.value || !detail.value) return;
  if (slug && detail.value.slug !== slug) return;
  await loadDetail(detail.value.slug, detail.value);
}

function closeIfOpen(slug?: string) {
  if (!isOpen.value || !detail.value) return;
  if (slug && detail.value.slug !== slug) return;
  modalApi.close();
}

defineExpose({ close, closeIfOpen, open: show, refreshIfOpen });
</script>

<template>
  <DetailModal :title="drawerTitle">
    <div v-if="detail" class="detail-stack">
      <section class="plugin-hero">
        <div class="plugin-hero__cover">
          <PluginCover
            :cover-url="detail.cover_url"
            :fallback-glyph="
              (detail.title || detail.name || detail.slug || '?')
                .slice(0, 1)
                .toUpperCase()
            "
            :slug="detail.slug"
            :title="detail.title || detail.name"
          />
        </div>

        <div class="plugin-hero__body">
          <div class="plugin-hero__title-row">
            <h2 class="plugin-hero__title">{{ detail.title || detail.name }}</h2>
            <Tag :color="getPluginStatusTagColor(detail.status)" class="!m-0 shrink-0">
              {{ getPluginStatusLabel(detail.status) }}
            </Tag>
          </div>

          <div class="plugin-hero__tags">
            <Tag
              v-if="detail.type"
              class="detail-compact-tag"
              :color="getPluginTypeTagColor(detail.type)"
            >
              {{ detail.type_label || detail.type }}
            </Tag>
            <Tag class="detail-mono-tag">v{{ detail.version }}</Tag>
          </div>

          <div class="plugin-hero__meta">
            {{ $t('dev.shared.author') }}：{{ detail.author || '—' }}
          </div>

          <p class="plugin-hero__desc">
            {{ detail.description || $t('dev.themes.noDescription') }}
          </p>
        </div>
      </section>

      <section class="detail-card">
        <div class="detail-card__header">{{ $t('dev.shared.techInfo') }}</div>
        <dl class="detail-kv-grid">
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.plugins.columnSlug') }}</dt>
            <dd class="detail-kv-value">
              <span class="font-mono text-xs">{{ detail.slug }}</span>
            </dd>
          </div>
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.shared.directory') }}</dt>
            <dd class="detail-kv-value">
              <span class="font-mono text-xs">{{ detail.directory }}</span>
            </dd>
          </div>
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.shared.name') }}</dt>
            <dd class="detail-kv-value">{{ detail.name }}</dd>
          </div>
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.shared.namespace') }}</dt>
            <dd class="detail-kv-value">
              <span class="break-all font-mono text-xs">{{
                detail.namespace || '—'
              }}</span>
            </dd>
          </div>
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.shared.installedAt') }}</dt>
            <dd class="detail-kv-value">{{ formatTime(detail.installed_at) }}</dd>
          </div>
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.shared.enabledAt') }}</dt>
            <dd class="detail-kv-value">{{ formatTime(detail.enabled_at) }}</dd>
          </div>
          <div class="detail-kv-item detail-kv-item--full">
            <dt class="detail-kv-label">ServiceProvider</dt>
            <dd class="detail-kv-value">
              <div v-if="detail.providers.length > 0" class="space-y-1">
                <div
                  v-for="item in detail.providers"
                  :key="item"
                  class="break-all font-mono text-xs"
                >
                  {{ item }}
                </div>
              </div>
              <span v-else class="text-muted-foreground">—</span>
            </dd>
          </div>
          <div class="detail-kv-item detail-kv-item--full">
            <dt class="detail-kv-label">{{ $t('dev.shared.manifestPath') }}</dt>
            <dd class="detail-kv-value">
              <span class="break-all font-mono text-xs">{{
                detail.manifest_path || '—'
              }}</span>
            </dd>
          </div>
        </dl>
      </section>

      <section class="manifest-section">
        <details class="manifest-collapse">
          <summary class="manifest-collapse__summary">
            <span class="manifest-collapse__title">
              <IconifyIcon
                class="manifest-collapse__chevron"
                icon="lucide:chevron-right"
              />
              <span>{{ $t('dev.shared.rawManifest') }} · plugin.json</span>
            </span>
            <Button
              class="shrink-0"
              size="small"
              type="link"
              @click.prevent.stop="copyManifest"
            >
              {{ $t('dev.shared.copyJson') }}
            </Button>
          </summary>
          <pre class="manifest-collapse__pre">{{ manifestText }}</pre>
        </details>
      </section>
    </div>
    <template #footer>
      <div class="detail-footer">
        <Button @click="close">{{ $t('common.close') }}</Button>
        <div v-if="detail" class="detail-footer__actions">
          <Popconfirm
            v-if="canDelete(detail)"
            :cancel-text="$t('common.cancel')"
            :description="
              $t('dev.plugins.deleteConfirm', [detail.title || detail.name])
            "
            :disabled="isOtherActionBusy('delete') || isActionLoading('delete')"
            :get-popup-container="getPopconfirmContainer"
            :ok-text="$t('common.delete')"
            ok-type="danger"
            :overlay-style="{ maxWidth: '300px', zIndex: 2500 }"
            placement="topRight"
            :title="$t('dev.plugins.deleteTitle')"
            @confirm="emitAction('delete')"
          >
            <Button
              danger
              :disabled="isOtherActionBusy('delete')"
              :loading="isActionLoading('delete')"
            >
              {{ $t('dev.plugins.delete') }}
            </Button>
          </Popconfirm>
          <Button
            v-if="canUninstall(detail)"
            danger
            :disabled="isOtherActionBusy('uninstall')"
            :loading="isActionLoading('uninstall')"
            @click="emitAction('uninstall')"
          >
            {{ $t('dev.shared.uninstall') }}
          </Button>
          <Button
            v-if="canDisable(detail)"
            class="detail-btn--warning"
            :disabled="isOtherActionBusy('disable')"
            :loading="isActionLoading('disable')"
            @click="emitAction('disable')"
          >
            {{ $t('dev.shared.disable') }}
          </Button>
          <Button
            v-if="canConfig(detail)"
            :disabled="isAnyBusy()"
            :type="detail.status === PLUGIN_STATUS.ENABLED ? 'primary' : 'default'"
            @click="emitAction('config')"
          >
            {{ $t('dev.shared.config') }}
          </Button>
          <Button
            v-if="canEnable(detail)"
            class="detail-btn--success"
            :disabled="isOtherActionBusy('enable')"
            :loading="isActionLoading('enable')"
            type="primary"
            @click="emitAction('enable')"
          >
            {{ $t('dev.shared.enable') }}
          </Button>
          <Button
            v-if="canInstall(detail)"
            :disabled="isOtherActionBusy('install')"
            :loading="isActionLoading('install')"
            type="primary"
            @click="emitAction('install')"
          >
            {{ $t('dev.shared.install') }}
          </Button>
        </div>
      </div>
    </template>
  </DetailModal>
</template>

<style scoped>
.detail-stack {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.plugin-hero {
  display: flex;
  gap: 16px;
  align-items: flex-start;
  padding: 16px;
  border: 1px solid hsl(var(--border));
  border-radius: calc(var(--radius) + 2px);
  background: hsl(var(--muted) / 0.25);
}

.plugin-hero__cover {
  position: relative;
  flex: 0 0 96px;
  width: 96px;
  height: 96px;
  overflow: hidden;
  border: 1px solid hsl(var(--border));
  border-radius: var(--radius);
  background: hsl(var(--card));
  box-shadow: 0 4px 14px hsl(var(--foreground) / 0.06);
}

.plugin-hero__cover :deep(.plugin-cover) {
  position: absolute;
  inset: 0;
}

.plugin-hero__cover :deep(.plugin-cover__glyph) {
  font-size: 2rem;
}

.plugin-hero__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

.plugin-hero__title-row {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.plugin-hero__title {
  margin: 0;
  overflow: hidden;
  color: hsl(var(--foreground));
  font-size: 1.125rem;
  font-weight: 600;
  line-height: 1.35;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.plugin-hero__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.detail-mono-tag.ant-tag {
  margin: 0 !important;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: var(--admin-font-search-xs, calc(var(--font-size-base, 16px) * 11 / 16)) !important;
  line-height: 1.5;
}

.detail-compact-tag.ant-tag {
  margin: 0 !important;
  font-size: var(--admin-font-search-xs, calc(var(--font-size-base, 16px) * 11 / 16)) !important;
  line-height: 1.5;
}

.plugin-hero__desc {
  margin: 0;
  color: hsl(var(--muted-foreground));
  font-size: 0.875rem;
  line-height: 1.6;
}

.plugin-hero__meta {
  color: hsl(var(--muted-foreground));
  font-size: var(--admin-font-search-sm, calc(var(--font-size-base, 16px) * 12 / 16));
}

.detail-card {
  overflow: hidden;
  border: 1px solid hsl(var(--border));
  border-radius: calc(var(--radius) + 2px);
  background: hsl(var(--card));
}

.detail-card__header {
  padding: 11px 16px;
  border-bottom: 1px solid hsl(var(--border));
  background: hsl(var(--muted) / 0.25);
  color: hsl(var(--foreground));
  font-size: 0.875rem;
  font-weight: 600;
}

.detail-kv-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px 20px;
  margin: 0;
  padding: 14px 16px;
}

.detail-kv-item {
  min-width: 0;
}

.detail-kv-item--full {
  grid-column: 1 / -1;
}

.detail-kv-label {
  margin-bottom: 4px;
  color: hsl(var(--muted-foreground));
  font-size: var(--admin-font-search-sm, calc(var(--font-size-base, 16px) * 12 / 16));
  line-height: 1.4;
}

.detail-kv-value {
  margin: 0;
  color: hsl(var(--foreground));
  font-size: calc(var(--font-size-base, 16px) * 13.5 / 16);
  line-height: 1.5;
  word-break: break-word;
}

.manifest-collapse {
  overflow: hidden;
  border: 1px solid hsl(var(--border));
  border-radius: calc(var(--radius) + 2px);
  background: hsl(var(--card));
}

.manifest-collapse__summary {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  padding: 8px 12px;
  color: hsl(var(--foreground));
  font-size: 0.875rem;
  font-weight: 500;
  list-style: none;
  cursor: pointer;
  user-select: none;
}

.manifest-collapse__summary::-webkit-details-marker {
  display: none;
}

.manifest-collapse__title {
  display: inline-flex;
  gap: 6px;
  align-items: center;
}

.manifest-collapse__chevron {
  flex-shrink: 0;
  width: 1rem;
  height: 1rem;
  color: hsl(var(--muted-foreground));
  transition: transform 0.15s ease;
}

.manifest-collapse[open] .manifest-collapse__chevron {
  transform: rotate(90deg);
}

.manifest-collapse__pre {
  max-height: 320px;
  margin: 0;
  padding: 12px;
  overflow: auto;
  border-top: 1px solid hsl(var(--border));
  background: hsl(var(--muted) / 0.35);
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: var(--admin-font-search-sm, calc(var(--font-size-base, 16px) * 12 / 16));
  line-height: 1.6;
}

.detail-footer {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
  width: 100%;
}

.detail-footer__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: flex-end;
}

.detail-btn--warning.ant-btn {
  border-color: hsl(32 95% 44%);
  background: hsl(32 95% 44%);
  color: #fff;
}

.detail-btn--warning.ant-btn:not(:disabled):hover,
.detail-btn--warning.ant-btn:not(:disabled):focus {
  border-color: hsl(32 95% 38%);
  background: hsl(32 95% 38%);
  color: #fff;
}

.detail-btn--warning.ant-btn:disabled {
  opacity: 0.6;
}

.detail-btn--success.ant-btn {
  border-color: hsl(142 71% 40%);
  background: hsl(142 71% 40%);
  color: #fff;
}

.detail-btn--success.ant-btn:not(:disabled):hover,
.detail-btn--success.ant-btn:not(:disabled):focus {
  border-color: hsl(142 71% 35%);
  background: hsl(142 71% 35%);
  color: #fff;
}

.detail-btn--success.ant-btn:disabled {
  opacity: 0.6;
}

@media (max-width: 768px) {
  .detail-kv-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
