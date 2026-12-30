<script lang="ts" setup>
import type { ThemeRow } from '#/features/system/api/dev-theme';

import { Button, Popconfirm, Tag } from 'ant-design-vue';

import {
  getThemeStatusLabel,
  getThemeStatusTagColor,
  THEME_PERMISSIONS,
  THEME_STATUS,
} from '#/features/system/constants/theme-permissions';
import { $t } from '#/locales';

import ThemeCover from './theme-cover.vue';

export type ThemeAccessChecker = {
  can: (code: string) => boolean;
};

const props = defineProps<{
  access: ThemeAccessChecker;
  busyActions?: Record<string, string>;
  loading?: boolean;
  rows: ThemeRow[];
}>();

const emit = defineEmits<{
  action: [code: string, row: ThemeRow];
}>();

function canInstall(row: ThemeRow) {
  return (
    props.access.can(THEME_PERMISSIONS.INSTALL) &&
    row.status === THEME_STATUS.DISCOVERED
  );
}

function canEnable(row: ThemeRow) {
  return (
    props.access.can(THEME_PERMISSIONS.ENABLE) &&
    [THEME_STATUS.INSTALLED, THEME_STATUS.DISABLED].includes(row.status)
  );
}

function canDisable(row: ThemeRow) {
  return (
    props.access.can(THEME_PERMISSIONS.DISABLE) &&
    row.status === THEME_STATUS.ENABLED
  );
}

function canUninstall(row: ThemeRow) {
  return (
    props.access.can(THEME_PERMISSIONS.UNINSTALL) &&
    [THEME_STATUS.INSTALLED, THEME_STATUS.DISABLED].includes(row.status)
  );
}

function canDelete(row: ThemeRow) {
  if (!props.access.can(THEME_PERMISSIONS.DELETE)) {
    return false;
  }
  // 仅「未安装」可删：须先卸载；启用态/当前激活不可删
  if (row.status !== THEME_STATUS.DISCOVERED || row.is_active) {
    return false;
  }
  if (typeof row.deletable === 'boolean') {
    return row.deletable;
  }
  return true;
}

function canSwitch(row: ThemeRow) {
  return (
    props.access.can(THEME_PERMISSIONS.SWITCH) &&
    row.status === THEME_STATUS.ENABLED &&
    !row.is_active
  );
}

function isActionLoading(row: ThemeRow, code: string) {
  return props.busyActions?.[row.slug] === code;
}

function isCardBusyOther(row: ThemeRow, code: string) {
  return Boolean(
    props.busyActions?.[row.slug] && props.busyActions[row.slug] !== code,
  );
}
</script>

<template>
  <div class="theme-flow">
    <div v-if="loading" class="theme-flow__empty text-muted-foreground">
      {{ $t('common.loading') }}
    </div>
    <div v-else-if="rows.length === 0" class="theme-flow__empty">
      {{ $t('dev.themes.empty') }}
    </div>
    <div v-else class="theme-flow__grid">
      <article
        v-for="row in rows"
        :key="row.slug"
        class="theme-card"
        :class="{
          'is-enabled': row.status === THEME_STATUS.ENABLED,
          'is-active': row.is_active,
        }"
      >
        <div class="theme-card__cover" @click="emit('action', 'detail', row)">
          <ThemeCover
            :cover-url="row.cover_url"
            :slug="row.slug"
            :title="row.title"
          />
          <div v-if="row.is_active" class="theme-card__badge">
            {{ $t('dev.themes.activeBadge') }}
          </div>
        </div>

        <div class="theme-card__body">
          <div class="theme-card__title-row">
            <h3
              class="theme-card__title"
              :title="row.title"
              @click="emit('action', 'detail', row)"
            >
              {{ row.title }}
            </h3>
            <Tag :color="getThemeStatusTagColor(row.status)" class="!m-0 shrink-0">
              {{ getThemeStatusLabel(row.status) }}
            </Tag>
          </div>
          <p class="theme-card__desc" :title="row.description || undefined">
            {{ row.description || $t('dev.themes.noDescription') }}
          </p>

          <div class="theme-card__footer">
            <Tag class="theme-card__version-tag">v{{ row.version }}</Tag>
            <div class="theme-card__actions">
              <Button
                v-if="canInstall(row)"
                class="theme-card__btn"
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
                class="theme-card__btn theme-card__btn--success"
                :disabled="isCardBusyOther(row, 'enable')"
                :loading="isActionLoading(row, 'enable')"
                size="small"
                type="primary"
                @click="emit('action', 'enable', row)"
              >
                {{ $t('dev.shared.enable') }}
              </Button>
              <Button
                v-if="canSwitch(row)"
                class="theme-card__btn"
                :disabled="isCardBusyOther(row, 'switch')"
                :loading="isActionLoading(row, 'switch')"
                size="small"
                type="primary"
                @click="emit('action', 'switch', row)"
              >
                {{ $t('dev.themes.switch') }}
              </Button>
              <Button
                v-if="canDisable(row)"
                class="theme-card__btn theme-card__btn--warning"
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
                class="theme-card__btn"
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
                :description="$t('dev.themes.deleteConfirm', [row.title])"
                :disabled="
                  isCardBusyOther(row, 'delete') ||
                  isActionLoading(row, 'delete')
                "
                :ok-text="$t('common.delete')"
                ok-type="danger"
                :overlay-style="{ maxWidth: '300px' }"
                placement="topRight"
                :title="$t('dev.themes.deleteTitle')"
                @confirm="emit('action', 'delete', row)"
              >
                <Button
                  class="theme-card__btn"
                  danger
                  :disabled="isCardBusyOther(row, 'delete')"
                  :loading="isActionLoading(row, 'delete')"
                  size="small"
                >
                  {{ $t('dev.themes.delete') }}
                </Button>
              </Popconfirm>
            </div>
          </div>
        </div>
      </article>
    </div>
  </div>
</template>

<style scoped>
.theme-flow {
  height: 100%;
  min-height: 0;
  overflow: auto;
  padding: 4px 2px 16px;
}

.theme-flow__empty {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 240px;
  color: hsl(var(--muted-foreground));
  font-size: 0.875rem;
}

.theme-flow__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 16px;
}

.theme-card {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid hsl(var(--border));
  border-radius: calc(var(--radius) + 2px);
  background: hsl(var(--card));
  transition:
    border-color 0.2s ease,
    box-shadow 0.2s ease,
    transform 0.2s ease;
}

.theme-card:hover {
  border-color: hsl(var(--primary) / 0.45);
  box-shadow: 0 10px 28px hsl(var(--foreground) / 0.1);
  transform: translateY(-3px);
}

.theme-card.is-enabled {
  border-color: hsl(142 71% 45% / 0.5);
  box-shadow: 0 0 0 1px hsl(142 71% 45% / 0.14);
}

.theme-card.is-enabled:hover {
  border-color: hsl(142 71% 42% / 0.75);
  box-shadow:
    0 0 0 1px hsl(142 71% 42% / 0.22),
    0 10px 28px hsl(142 71% 35% / 0.16);
  transform: translateY(-3px);
}

.theme-card.is-active {
  border-color: hsl(142 71% 42% / 0.75);
  box-shadow:
    0 0 0 1px hsl(142 71% 42% / 0.28),
    0 8px 20px hsl(142 71% 35% / 0.12);
}

.theme-card.is-active:hover {
  border-color: hsl(142 71% 38% / 0.9);
  box-shadow:
    0 0 0 1px hsl(142 71% 38% / 0.36),
    0 12px 30px hsl(142 71% 35% / 0.2);
  transform: translateY(-3px);
}

.theme-card__cover {
  position: relative;
  cursor: pointer;
  overflow: hidden;
  border-bottom: 1px solid hsl(var(--border));
}

.theme-card__cover :deep(.theme-cover__img) {
  transition: transform 0.25s ease;
}

.theme-card:hover .theme-card__cover :deep(.theme-cover__img) {
  transform: scale(1.04);
}

.theme-card__badge {
  position: absolute;
  top: 10px;
  left: 10px;
  padding: 3px 10px;
  border-radius: 999px;
  background: hsl(142 71% 35%);
  color: #fff;
  font-size: var(--admin-font-search-sm, calc(var(--font-size-base, 16px) * 12 / 16));
  font-weight: 600;
  line-height: 1.5;
  letter-spacing: 0.02em;
}

.theme-card__body {
  display: flex;
  flex: 1;
  flex-direction: column;
  gap: 8px;
  padding: 14px 14px 12px;
}

.theme-card__title-row {
  display: flex;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
}

.theme-card__title {
  margin: 0;
  min-width: 0;
  flex: 1;
  overflow: hidden;
  color: hsl(var(--foreground));
  font-size: 1rem;
  font-weight: 600;
  line-height: 1.35;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}

.theme-card__title:hover {
  color: hsl(var(--primary));
}

.theme-card__desc {
  display: -webkit-box;
  flex: 1;
  min-height: 39px;
  margin: 0;
  overflow: hidden;
  color: hsl(var(--muted-foreground));
  font-size: var(--admin-font-control, calc(var(--font-size-base, 16px) * 13 / 16));
  line-height: 1.5;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
}

.theme-card__footer {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  align-items: center;
  justify-content: space-between;
  margin-top: auto;
  padding-top: 12px;
  border-top: 1px solid hsl(var(--border));
}

.theme-card__version-tag.ant-tag {
  margin: 0 !important;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: var(--admin-font-search-xs, calc(var(--font-size-base, 16px) * 11 / 16)) !important;
  line-height: 1.5;
}

.theme-card__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  justify-content: flex-end;
  margin-top: 0;
}

.theme-card__btn.ant-btn {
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

.theme-card__btn.ant-btn:not(:disabled):active {
  transform: scale(0.96);
}

.theme-card__btn--success.ant-btn {
  border-color: hsl(142 71% 40%);
  background: hsl(142 71% 40%);
  color: #fff;
}

.theme-card__btn--success.ant-btn:not(:disabled):hover,
.theme-card__btn--success.ant-btn:not(:disabled):focus {
  border-color: hsl(142 71% 35%);
  background: hsl(142 71% 35%);
  color: #fff;
}

.theme-card__btn--success.ant-btn:disabled {
  opacity: 0.6;
}

.theme-card__btn--warning.ant-btn {
  border-color: hsl(32 95% 44%);
  background: hsl(32 95% 44%);
  color: #fff;
}

.theme-card__btn--warning.ant-btn:not(:disabled):hover,
.theme-card__btn--warning.ant-btn:not(:disabled):focus {
  border-color: hsl(32 95% 38%);
  background: hsl(32 95% 38%);
  color: #fff;
}

.theme-card__btn--warning.ant-btn:disabled {
  opacity: 0.6;
}
</style>
