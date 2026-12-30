import { $te } from '@vben/locales';
import { preferences } from '@vben/preferences';

import {
  resolveI18nText,
  useActiveLanguages,
} from '#/composables/use-active-languages';
import { $t } from '#/locales';

export const DICT_TYPE_CODE = {
  attachmentCategory: 'attachment_category',
  categoryType: 'category_type',
  siteTimezone: 'site_timezone',
  sysStatus: 'sys_status',
} as const;

export function dictItemLocaleKey(typeCode: string, value: string): string {
  return `dict.items.${typeCode}.${value}.label`;
}

export function dictTypeLocaleKey(typeCode: string): string {
  return `dict.types.${typeCode}.name`;
}

function resolveExactOrFallbackDynamic(
  i18n: Record<string, string> | null | undefined,
): string {
  if (!i18n || typeof i18n !== 'object') {
    return '';
  }
  const currentLocale = String(preferences.app.locale || 'zh-CN');
  const { activeLanguages } = useActiveLanguages();
  const currentItem = activeLanguages.value.find(
    (item) => item.code === currentLocale,
  );
  const candidates = [currentLocale, currentItem?.fallback_code || ''].filter(
    Boolean,
  );

  for (const code of candidates) {
    const val = i18n[code];
    if (typeof val === 'string' && val.trim() !== '') {
      return val.trim();
    }
  }
  return '';
}

export function dictItemLabel(
  typeCode: string,
  item: {
    i18n?: Record<string, string> | null;
    label: string;
    value: string;
  },
): string {
  const dynamicExact = resolveExactOrFallbackDynamic(item.i18n);
  if (dynamicExact) {
    return dynamicExact;
  }
  const localeKey = dictItemLocaleKey(typeCode, item.value);
  if ($te(localeKey)) {
    return $t(localeKey);
  }
  return resolveI18nText(item.i18n ?? undefined, item.label);
}

export function dictTypeName(type: {
  code: string;
  i18n?: Record<string, string> | null;
  name: string;
}): string {
  const dynamicExact = resolveExactOrFallbackDynamic(type.i18n);
  if (dynamicExact) {
    return dynamicExact;
  }
  const localeKey = dictTypeLocaleKey(type.code);
  if ($te(localeKey)) {
    return $t(localeKey);
  }
  return resolveI18nText(type.i18n ?? undefined, type.name);
}

export function mapDictItemOptions<
  T extends {
    i18n?: Record<string, string> | null;
    label: string;
    value: string;
  },
>(typeCode: string, items: T[]): T[] {
  return items.map((item) => ({
    ...item,
    label: dictItemLabel(typeCode, item),
  }));
}

function resolveTypeCode(typeCode: string | (() => string)): string {
  return typeof typeCode === 'function' ? typeCode() : typeCode;
}

export function resolveDictItemLabel(
  typeCode: string | (() => string),
  item: {
    i18n?: Record<string, string> | null;
    label: string;
    value: string;
  },
): string {
  return dictItemLabel(resolveTypeCode(typeCode), item);
}

/** 字典项语义预设色（兼作 Tag 颜色名与 Icon 色值映射） */
export const DICT_COLOR_SWATCH: Record<string, string> = {
  blue: '#2563eb',
  cyan: '#0891b2',
  default: '#64748b',
  geekblue: '#4f46e5',
  gold: '#d97706',
  green: '#16a34a',
  lime: '#65a30d',
  magenta: '#db2777',
  orange: '#ea580c',
  purple: '#9333ea',
  red: '#dc2626',
  volcano: '#e11d48',
};

const DICT_FALLBACK_TAG_COLORS = [
  'blue',
  'cyan',
  'geekblue',
  'purple',
  'magenta',
  'volcano',
  'orange',
  'gold',
  'lime',
  'green',
] as const;

const DICT_FALLBACK_ICON_COLORS = [
  '#0891b2',
  '#4f46e5',
  '#d97706',
  '#0d9488',
  '#dc2626',
  '#64748b',
] as const;

export const DICT_COLOR_KEYS = [
  'blue',
  'green',
  'purple',
  'magenta',
  'orange',
  'cyan',
  'geekblue',
  'gold',
  'red',
  'volcano',
  'lime',
  'default',
] as const;

export function getDictColorOptions() {
  return DICT_COLOR_KEYS.map((value) => ({
    label: $t(`platform.dict.colors.${value}`),
    swatch: DICT_COLOR_SWATCH[value] ?? '#64748b',
    value,
  }));
}

export function resolveDictIconColor(
  color?: null | string,
  fallbackIndex?: number,
): string {
  const raw = color?.trim() ?? '';
  if (raw) {
    const preset = DICT_COLOR_SWATCH[raw.toLowerCase()];
    if (preset) {
      return preset;
    }
    if (raw.startsWith('#') || raw.startsWith('rgb') || raw.startsWith('hsl')) {
      return raw;
    }
  }
  if (typeof fallbackIndex === 'number') {
    return DICT_FALLBACK_ICON_COLORS[
      Math.abs(fallbackIndex) % DICT_FALLBACK_ICON_COLORS.length
    ]!;
  }
  return '#64748b';
}

export function resolveDictTagColor(
  color?: null | string,
  fallbackIndex = 0,
): string {
  const raw = color?.trim() ?? '';
  if (raw) {
    return raw;
  }
  return DICT_FALLBACK_TAG_COLORS[
    Math.abs(fallbackIndex) % DICT_FALLBACK_TAG_COLORS.length
  ]!;
}
