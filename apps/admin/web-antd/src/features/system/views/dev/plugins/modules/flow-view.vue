<script lang="ts" setup>
import type { PluginRow } from '#/features/system/api/dev-plugin';

import { IconifyIcon } from '@vben/icons';

import { Button, Popconfirm, Tag } from 'ant-design-vue';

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
  loading?: boolean;
  rows: PluginRow[];
}>();

const emit = defineEmits<{
  action: [code: string, row: PluginRow];
}>();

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

function iconGlyph(row: PluginRow) {
  const source = row.name || row.slug || '?';
  return source.slice(0, 1).toUpperCase();
}

function isActionLoading(row: PluginRow, code: string) {
  return props.busyActions?.[row.slug] === code;
}

function isCardBusyOther(row: PluginRow, code: string) {
  return Boolean(
    props.busyActions?.[row.slug] && props.busyActions[row.slug] !== code,
  );
}

function isCardBusy(row: PluginRow) {
  return Boolean(props.busyActions?.[row.slug]);
}
</script>

<template>
  <div class="plugin-flow">
    <div v-if="loading" class="plugin-flow__empty text-muted-foreground">
      {{ $t('common.loading') }}
    </div>
    <div v-else-if="rows.length === 0" class="plugin-flow__empty">
      {{ $t('dev.plugins.empty') }}
    </div>
    <div v-else class="plugin-flow__grid">
      <article
        v-for="row in rows"
        :key="row.slug"
        class="plugin-card"
        :class="{ 'is-enabled': row.status === PLUGIN_STATUS.ENABLED }"
      >
        <div class="plugin-card__main">
          <button
            class="plugin-card__icon"
            type="button"
            @click="emit('action', 'detail', row)"
          >
            <PluginCover
              :cover-url="row.cover_url"
              :fallback-glyph="iconGlyph(row)"
              :slug="row.slug"
              :title="row.title || row.name"
            />
            <IconifyIcon
              v-if="!row.cover_url"
              class="plugin-card__icon-mark"
              icon="lucide:puzzle"
            />
          </button>

          <div class="plugin-card__content">
            <div class="plugin-card__title-row">
              <h3
                class="plugin-card__title"
                :title="row.title || row.name"
                @click="emit('action', 'detail', row)"
              >
                {{ row.title || row.name }}
              </h3>
              <Tag
                :color="getPluginStatusTagColor(row.status)"
                class="!m-0 shrink-0"
              >
                {{ getPluginStatusLabel(row.status) }}
              </Tag>
            </div>
            <p class="plugin-card__meta">
              <Tag
                v-if="row.type"
                class="plugin-card__type-tag"
                :color="getPluginTypeTagColor(row.type)"
              >
                {{ row.type_label || row.type }}
              </Tag>
            </p>
          </div>
        </div>

        <p class="plugin-card__desc" :title="row.description || undefined">
          {{ row.description || $t('dev.themes.noDescription') }}
        </p>

        <div class="plugin-card__footer">
          <Tag class="plugin-card__version-tag">v{{ row.version }}</Tag>

          <div class="plugin-card__actions">
            <Button
              v-if="canInstall(row)"
              class="plugin-card__btn"
              :disabled="isCardBusyOther(row, 'install')"
              :loading="isActionLoading(row, 'install')"
              size="small"
              type="primary"
              @click="emit('action', 'install', row)"
            >
              {{ $t('dev.shared.install') }}
            </Button>
            <Button
              v-if="canEnable(row)"
              class="plugin-card__btn plugin-card__btn--success"
              :disabled="isCardBusyOther(row, 'enable')"
              :loading="isActionLoading(row, 'enable')"
              size="small"
              type="primary"
              @click="emit('action', 'enable', row)"
            >
              {{ $t('dev.shared.enable') }}
            </Button>
            <Button
              v-if="canConfig(row)"
              class="plugin-card__btn"
              :disabled="isCardBusy(row)"
              size="small"
              :type="
                row.status === PLUGIN_STATUS.ENABLED ? 'primary' : 'default'
              "
              @click="emit('action', 'config', row)"
            >
              {{ $t('dev.shared.config') }}
            </Button>
            <Button
              v-if="canDisable(row)"
              class="plugin-card__btn plugin-card__btn--warning"
              :disabled="isCardBusyOther(row, 'disable')"
              :loading="isActionLoading(row, 'disable')"
              size="small"
              type="primary"
              @click="emit('action', 'disable', row)"
            >
              {{ $t('dev.shared.disable') }}
            </Button>
            <Button
              v-if="canUninstall(row)"
              class="plugin-card__btn"
              danger
              :disabled="isCardBusyOther(row, 'uninstall')"
              :loading="isActionLoading(row, 'uninstall')"
              size="small"
              @click="emit('action', 'uninstall', row)"
            >
              {{ $t('dev.shared.uninstall') }}
            </Button>
            <Popconfirm
              v-if="canDelete(row)"
              :cancel-text="$t('common.cancel')"
              :description="
                $t('dev.plugins.deleteConfirm', [row.title || row.name])
              "
              :disabled="
                isCardBusyOther(row, 'delete') || isActionLoading(row, 'delete')
              "
              :ok-text="$t('common.delete')"
              ok-type="danger"
              :overlay-style="{ maxWidth: '300px' }"
              placement="topRight"
              :title="$t('dev.plugins.deleteTitle')"
              @confirm="emit('action', 'delete', row)"
            >
              <Button
                class="plugin-card__btn"
                danger
                :disabled="isCardBusyOther(row, 'delete')"
                :loading="isActionLoading(row, 'delete')"
                size="small"
              >
                {{ $t('dev.plugins.delete') }}
              </Button>
            </Popconfirm>
          </div>
        </div>
      </article>
    </div>
  </div>
</template>

<style scoped>
.plugin-flow {
  height: 100%;
  min-height: 0;
  overflow: auto;
  padding: 4px 2px 16px;
}

.plugin-flow__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 240px;
  color: hsl(var(--muted-foreground));
  font-size: 0.875rem;
}

.plugin-flow__grid {
  display: grid;
  /* min(100%, 340px) 避免窄屏下强制 340px 横向溢出 */
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr));
  gap: 20px;
}

.plugin-card {
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  min-height: 200px;
  padding: 20px 22px;
  border: 1px solid hsl(var(--border));
  border-radius: calc(var(--radius) + 2px);
  background: hsl(var(--card));
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease,
    transform 0.2s ease;
}

.plugin-card:hover {
  border-color: hsl(var(--primary) / 0.45);
  box-shadow: 0 10px 28px hsl(var(--foreground) / 0.1);
  transform: translateY(-3px);
}

.plugin-card.is-enabled {
  border-color: hsl(142 71% 45% / 0.5);
  box-shadow: 0 0 0 1px hsl(142 71% 45% / 0.14);
}

.plugin-card.is-enabled:hover {
  border-color: hsl(142 71% 42% / 0.75);
  box-shadow:
    0 0 0 1px hsl(142 71% 42% / 0.22),
    0 10px 28px hsl(142 71% 35% / 0.16);
  transform: translateY(-3px);
}

.plugin-card__main {
  display: flex;
  gap: 16px;
  min-width: 0;
}

.plugin-card__icon {
  position: relative;
  display: flex;
  flex: 0 0 64px;
  align-items: center;
  justify-content: center;
  width: 64px;
  height: 64px;
  padding: 0;
  overflow: hidden;
  border: 1px solid hsl(var(--border));
  border-radius: var(--radius);
  background: hsl(var(--muted) / 0.45);
  cursor: pointer;
}

.plugin-card__icon :deep(.plugin-cover) {
  position: absolute;
  inset: 0;
}

.plugin-card__icon :deep(.plugin-cover__img) {
  transition: transform 0.25s ease;
}

.plugin-card:hover .plugin-card__icon :deep(.plugin-cover__img) {
  transform: scale(1.04);
}

.plugin-card__icon:hover {
  border-color: hsl(var(--primary) / 0.4);
}

.plugin-card__icon-mark {
  position: absolute;
  right: 4px;
  bottom: 4px;
  width: 12px;
  height: 12px;
  color: hsl(var(--muted-foreground));
  opacity: 0.7;
}

.plugin-card__content {
  display: flex;
  min-width: 0;
  flex: 1;
  flex-direction: column;
  justify-content: center;
  gap: 6px;
}

.plugin-card__title-row {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  min-width: 0;
}

.plugin-card__title {
  margin: 0;
  min-width: 0;
  overflow: hidden;
  color: hsl(var(--foreground));
  font-size: 1.125rem;
  font-weight: 600;
  line-height: 1.35;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}

.plugin-card__title:hover {
  color: hsl(var(--primary));
}

.plugin-card__meta {
  display: flex;
  gap: 6px;
  align-items: center;
  margin: 0;
  min-width: 0;
  overflow: hidden;
  color: hsl(var(--muted-foreground));
  font-size: var(--admin-font-search-sm, calc(var(--font-size-base, 16px) * 12 / 16));
  line-height: 1.4;
  white-space: nowrap;
}

.plugin-card__type-tag.ant-tag {
  margin: 0 !important;
  font-size: var(--admin-font-search-xs, calc(var(--font-size-base, 16px) * 11 / 16)) !important;
  line-height: 1.5;
}

.plugin-card__version-tag.ant-tag {
  margin: 0 !important;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: var(--admin-font-search-xs, calc(var(--font-size-base, 16px) * 11 / 16)) !important;
  line-height: 1.5;
}

.plugin-card__desc {
  flex: 1;
  margin: 0;
  overflow: hidden;
  color: hsl(var(--muted-foreground));
  font-size: calc(var(--font-size-base, 16px) * 14 / 16);
  line-height: 1.55;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.plugin-card__footer {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
  justify-content: space-between;
  margin-top: auto;
  padding-top: 14px;
  border-top: 1px solid hsl(var(--border));
}

.plugin-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
}

.plugin-card__btn.ant-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: auto;
  min-height: 26px;
  padding: 2px 10px;
  border-radius: var(--radius);
  font-size: var(--admin-font-search-sm, calc(var(--font-size-base, 16px) * 12 / 16)) !important;
  line-height: 1.5;
  box-shadow: none;
  transition:
    color 0.2s ease,
    background-color 0.2s ease,
    border-color 0.2s ease,
    box-shadow 0.2s ease,
    transform 0.15s ease;
}

.plugin-card__btn.ant-btn:not(:disabled):active {
  transform: scale(0.96);
}

.plugin-card__btn--success.ant-btn {
  border-color: hsl(142 71% 40%);
  background: hsl(142 71% 40%);
  color: #fff;
}

.plugin-card__btn--success.ant-btn:not(:disabled):hover,
.plugin-card__btn--success.ant-btn:not(:disabled):focus {
  border-color: hsl(142 71% 35%);
  background: hsl(142 71% 35%);
  color: #fff;
}

.plugin-card__btn--success.ant-btn:disabled {
  opacity: 0.6;
}

.plugin-card__btn--warning.ant-btn {
  border-color: hsl(32 95% 44%);
  background: hsl(32 95% 44%);
  color: #fff;
}

.plugin-card__btn--warning.ant-btn:not(:disabled):hover,
.plugin-card__btn--warning.ant-btn:not(:disabled):focus {
  border-color: hsl(32 95% 38%);
  background: hsl(32 95% 38%);
  color: #fff;
}

.plugin-card__btn--warning.ant-btn:disabled {
  opacity: 0.6;
}

@media (max-width: 768px) {
  .plugin-flow {
    padding: 4px 0 12px;
  }

  .plugin-flow__grid {
    grid-template-columns: 1fr;
    gap: 12px;
  }

  .plugin-card {
    min-height: 0;
    padding: 16px;
  }

  .plugin-card__icon {
    flex: 0 0 52px;
    width: 52px;
    height: 52px;
  }

  .plugin-card__icon-glyph {
    font-size: 1.25rem;
  }

  .plugin-card__title {
    font-size: 1rem;
  }

  .plugin-card__footer {
    gap: 8px;
  }
}
</style>
