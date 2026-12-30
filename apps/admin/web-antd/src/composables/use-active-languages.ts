import type { AdminLanguageOption, SupportedLanguagesType } from '@vben/locales';

import { ref } from 'vue';

import { useAppConfig } from '@vben/hooks';
import {
  loadLocaleMessages,
  setAvailableAdminLanguages,
} from '@vben/locales';
import { preferences, updatePreferences } from '@vben/preferences';

import { getBuiltinUiLocales } from '#/locales';

export type LanguageDirection = 'ltr' | 'rtl';

export interface ActiveLanguageItem {
  code: string;
  direction: LanguageDirection;
  enabled: 0 | 1;
  fallback_code?: null | string;
  id: number;
  is_default: 0 | 1;
  is_required: 0 | 1;
  laravel_locale?: string;
  lock_version: number;
  name: string;
  native_name: string;
  portal_enabled: 0 | 1;
  sort: number;
}

const activeLanguages = ref<ActiveLanguageItem[]>([]);
const loaded = ref(false);
let inflight: null | Promise<ActiveLanguageItem[]> = null;

function applyAdminLanguages(list: ActiveLanguageItem[]) {
  const builtin = new Set(getBuiltinUiLocales());
  const options: AdminLanguageOption[] = list
    .filter((item) => item.enabled === 1)
    .map((item) => ({
      direction: item.direction,
      fallbackCode: item.fallback_code ?? null,
      label: item.native_name || item.name || item.code,
      value: item.code,
    }));

  if (options.length === 0) {
    return;
  }

  setAvailableAdminLanguages(options);

  // 若当前偏好语言已不在启用列表内，平滑切回默认启用语言（或第一项）
  const current = preferences.app.locale;
  if (!options.some((item) => item.value === current)) {
    const defaultItem = list.find(
      (item) => item.enabled === 1 && item.is_default === 1,
    );
    const nextLocale = (defaultItem?.code ||
      options[0]?.value ||
      'zh-CN') as SupportedLanguagesType;
    updatePreferences({ app: { locale: nextLocale } });
    void loadLocaleMessages(nextLocale, true);
    return;
  }

  // 若当前语言无完整内置 UI 包，拉回最新 fallbackCode / direction 后重载一次 UI 回退文案
  if (!builtin.has(current)) {
    void loadLocaleMessages(current, true);
  }
}

async function fetchPublicActiveLanguages(): Promise<ActiveLanguageItem[]> {
  const { apiURL } = useAppConfig(import.meta.env, import.meta.env.PROD);
  const response = await fetch(`${apiURL}/system/languages/active`, {
    headers: { Accept: 'application/json' },
  });
  if (!response.ok) {
    return [];
  }
  const payload = await response.json();
  if (payload?.code !== 0 || !Array.isArray(payload?.data)) {
    return [];
  }
  return payload.data as ActiveLanguageItem[];
}

export function invalidateActiveLanguagesCache() {
  loaded.value = false;
  inflight = null;
}

export async function ensureActiveLanguages(
  force = false,
): Promise<ActiveLanguageItem[]> {
  if (force) {
    invalidateActiveLanguagesCache();
  }
  if (loaded.value && activeLanguages.value.length > 0) {
    return activeLanguages.value;
  }
  if (inflight) {
    return inflight;
  }

  inflight = fetchPublicActiveLanguages()
    .then((list) => {
      activeLanguages.value = list;
      loaded.value = list.length > 0;
      if (list.length > 0) {
        applyAdminLanguages(list);
      }
      return list;
    })
    .catch(() => activeLanguages.value)
    .finally(() => {
      inflight = null;
    });

  return inflight;
}

/** 启动阶段调用（与 applySiteBranding 同一阶段，失败不阻断应用渲染） */
export async function initSystemLanguages(): Promise<void> {
  await ensureActiveLanguages();
}

export function useActiveLanguages() {
  if (!loaded.value && !inflight) {
    void ensureActiveLanguages();
  }
  return {
    activeLanguages,
    ensureActiveLanguages,
    invalidateActiveLanguagesCache,
    loaded,
  };
}

/**
 * 根据当前界面语言自动回退取值：current -> fallback_code -> default -> en-US -> zh-CN -> 首个非空值。
 */
export function resolveI18nText(
  map: Record<string, string> | undefined,
  fallback = '',
): string {
  if (!map || typeof map !== 'object') {
    return fallback;
  }
  const currentLocale = String(preferences.app.locale || 'zh-CN');
  const currentItem = activeLanguages.value.find(
    (item) => item.code === currentLocale,
  );
  const defaultCode =
    activeLanguages.value.find((item) => item.is_default === 1)?.code ||
    'zh-CN';
  const candidates = [
    currentLocale,
    currentItem?.fallback_code || '',
    defaultCode,
    'en-US',
    'zh-CN',
  ].filter(Boolean);

  for (const code of candidates) {
    const val = map[code];
    if (typeof val === 'string' && val.trim() !== '') {
      return val.trim();
    }
  }

  const prefix = currentLocale.split('-')[0]?.toLowerCase() || '';
  if (prefix) {
    for (const [key, val] of Object.entries(map)) {
      if (
        key.toLowerCase().startsWith(prefix) &&
        typeof val === 'string' &&
        val.trim() !== ''
      ) {
        return val.trim();
      }
    }
  }

  for (const val of Object.values(map)) {
    if (typeof val === 'string' && val.trim() !== '') {
      return val.trim();
    }
  }

  return fallback;
}

/**
 * 返回缺失的必填语言名称列表；为空数组表示校验通过。
 */
export function getMissingRequiredLanguages(
  value: Record<string, string> | undefined,
): string[] {
  const langs = activeLanguages.value;
  if (langs.length === 0) {
    return [];
  }
  const map = value && typeof value === 'object' ? value : {};
  const missing: string[] = [];

  for (const lang of langs) {
    if (lang.is_required === 1) {
      const val = map[lang.code];
      if (typeof val !== 'string' || val.trim() === '') {
        missing.push(lang.native_name || lang.name || lang.code);
      }
    }
  }
  return missing;
}
