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
