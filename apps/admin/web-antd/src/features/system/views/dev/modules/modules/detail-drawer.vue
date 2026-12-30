<script lang="ts" setup>
import type { DevModuleDetail, DevModuleRow } from '#/features/system/api/dev-module';

import { computed, ref } from 'vue';

import { useVbenModal } from '@vben/common-ui';
import { IconifyIcon } from '@vben/icons';

import { Button, message, Tag, Tooltip } from 'ant-design-vue';

import { fetchDevModule, updateDevModuleStatus } from '#/features/system/api/dev-module';
import {
  devOnlyModuleTagColor,
  devOnlyModuleTooltipKey,
  isDevOnlyModuleUnavailable,
} from '#/features/system/utils/dev-only-module';
import { $t } from '#/locales';

import { resolveModuleIconMeta } from '../data';

const props = withDefaults(
  defineProps<{
    canUpdate?: boolean;
  }>(),
  { canUpdate: false },
);

const emit = defineEmits<{ success: [] }>();

const isOpen = ref(false);
const submitting = ref(false);
const detail = ref<DevModuleDetail | null>(null);

const drawerTitle = computed(() =>
  detail.value
    ? $t('dev.modules.detailTitle') +
      $t('dev.shared.detailTitleSuffix', [detail.value.title])
    : $t('dev.modules.detailTitle'),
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

const manifestText = computed(() =>
  detail.value?.manifest
    ? JSON.stringify(detail.value.manifest, null, 2)
    : '',
);

const canToggle = computed(
  () =>
    props.canUpdate &&
    detail.value?.name.toLowerCase() !== 'system' &&
    !isDevOnlyModuleUnavailable(detail.value),
);

const moduleIconMeta = computed(() => resolveModuleIconMeta(detail.value));

async function copyManifest() {
  if (!manifestText.value) return;
  try {
    await navigator.clipboard.writeText(manifestText.value);
    message.success($t('dev.shared.copied'));
  } catch {
    // 剪贴板不可用时静默忽略
  }
}

async function show(row: DevModuleRow) {
  detail.value = {
    ...row,
    manifest: {},
    manifest_path: '',
  };
  modalApi.setState({ fullscreen: false, loading: false });
  modalApi.open();
  try {
    detail.value = await fetchDevModule(row.name);
  } catch {
    // 保留列表行预览数据
  }
}

function close() {
  modalApi.close();
}

async function refreshIfOpen() {
  if (!isOpen.value || !detail.value) {
    return;
  }
  try {
    detail.value = await fetchDevModule(detail.value.name);
  } catch {
    // 保留现有详情数据
  }
}

async function onToggleEnabled(nextEnabled: boolean) {
  if (!detail.value || submitting.value) {
    return;
  }
  submitting.value = true;
  try {
    const updated = await updateDevModuleStatus(detail.value.name, nextEnabled);
    detail.value = {
      ...detail.value,
      ...updated,
      enabled: updated.enabled,
      manifest: {
        ...detail.value.manifest,
        enabled: updated.enabled,
      },
    };
    message.success($t('dev.shared.updatedRestart'));
    emit('success');
  } finally {
    submitting.value = false;
  }
}

defineExpose({ close, open: show, refreshIfOpen });
</script>

<template>
  <DetailModal :title="drawerTitle">
    <div v-if="detail" class="detail-stack">
      <section class="module-hero">
        <div
          class="module-hero__icon"
          :style="{
            color: moduleIconMeta.color,
            borderColor: `color-mix(in srgb, ${moduleIconMeta.color} 28%, transparent)`,
            background: `color-mix(in srgb, ${moduleIconMeta.color} 10%, transparent)`,
          }"
        >
          <IconifyIcon class="size-8" :icon="moduleIconMeta.icon" />
        </div>

        <div class="module-hero__body">
          <div class="module-hero__title-row">
            <h2 class="module-hero__title">{{ detail.title }}</h2>
            <Tag
              class="!m-0 shrink-0"
              :color="detail.enabled ? 'success' : 'error'"
            >
              {{
                detail.enabled
                  ? $t('dev.modules.statusEnabled')
                  : $t('dev.modules.statusDisabled')
              }}
            </Tag>
          </div>

          <div class="module-hero__tags">
            <Tag v-if="detail.version" class="detail-mono-tag">
              v{{ detail.version }}
            </Tag>
            <Tooltip
              v-if="detail.dev_only"
              :title="$t(devOnlyModuleTooltipKey(detail))"
            >
              <Tag
                class="detail-compact-tag"
                :color="devOnlyModuleTagColor(detail)"
              >
                {{
                  isDevOnlyModuleUnavailable(detail)
                    ? $t('dev.shared.devOnlyUnavailableTag')
                    : $t('dev.shared.devOnlyTag')
                }}
              </Tag>
            </Tooltip>
          </div>

          <p class="module-hero__hint">
            {{ $t('dev.modules.toggleStatusHint') }}
          </p>
        </div>
      </section>

      <section class="detail-card">
        <div class="detail-card__header">{{ $t('dev.shared.techInfo') }}</div>
        <dl class="detail-kv-grid">
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.modules.columnName') }}</dt>
            <dd class="detail-kv-value">
              <span class="font-mono text-xs">{{ detail.name }}</span>
            </dd>
          </div>
          <div class="detail-kv-item">
            <dt class="detail-kv-label">{{ $t('dev.shared.directory') }}</dt>
            <dd class="detail-kv-value">
              <span class="font-mono text-xs">{{ detail.directory }}</span>
            </dd>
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
            <dt class="detail-kv-label">Seeder</dt>
            <dd class="detail-kv-value">
              <div v-if="detail.seeders.length > 0" class="space-y-1">
                <div
                  v-for="item in detail.seeders"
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
              <span>{{ $t('dev.shared.rawManifest') }} · module.json</span>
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
        <div v-if="detail && canToggle" class="detail-footer__actions">
          <Button
            v-if="detail.enabled"
            class="detail-btn--warning"
            :loading="submitting"
            type="primary"
            @click="onToggleEnabled(false)"
          >
            {{ $t('dev.shared.disable') }}
          </Button>
          <Button
            v-else
            class="detail-btn--success"
            :loading="submitting"
            type="primary"
            @click="onToggleEnabled(true)"
          >
            {{ $t('dev.shared.enable') }}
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

.module-hero {
  display: flex;
  gap: 16px;
  align-items: flex-start;
  padding: 16px;
  border: 1px solid hsl(var(--border));
  border-radius: calc(var(--radius) + 2px);
  background: hsl(var(--muted) / 0.25);
}

.module-hero__icon {
  display: flex;
  flex: 0 0 64px;
  align-items: center;
  justify-content: center;
  width: 64px;
  height: 64px;
  border: 1px solid hsl(var(--border));
  border-radius: var(--radius);
  box-shadow: 0 4px 14px hsl(var(--foreground) / 0.06);
}

.module-hero__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

.module-hero__title-row {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.module-hero__title {
  margin: 0;
  overflow: hidden;
  color: hsl(var(--foreground));
  font-size: 1.125rem;
  font-weight: 600;
  line-height: 1.35;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.module-hero__tags {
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

.module-hero__hint {
  margin: 0;
  color: hsl(var(--muted-foreground));
  font-size: 0.875rem;
  line-height: 1.6;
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
