import type { Locale } from 'ant-design-vue/es/locale';

import type { App } from 'vue';

import type { LocaleSetupOptions, SupportedLanguagesType } from '@vben/locales';

import { ref } from 'vue';

import {
  $t,
  setupI18n as coreSetup,
  loadLocalesMapFromDir,
  resolveUiFallbackLocale,
} from '@vben/locales';
import { preferences } from '@vben/preferences';

import antdEnLocale from 'ant-design-vue/es/locale/en_US';
import antdDefaultLocale from 'ant-design-vue/es/locale/zh_CN';
import dayjs from 'dayjs';

const antdLocale = ref<Locale>(antdDefaultLocale);

const shellModules = import.meta.glob('./langs/**/*.json');
const featureModules = import.meta.glob('../features/*/locales/**/*.json');
const pluginModules = import.meta.glob('../plugins/*/locales/**/*.json');

const shellLocalesMap = loadLocalesMapFromDir(
  /\.\/langs\/([^/]+)\/(.*)\.json$/,
  shellModules,
);

const featureLocalesMap = loadLocalesMapFromDir(
  /\/features\/[^/]+\/locales\/([^/]+)\/(.*)\.json$/,
  featureModules,
);

const pluginLocalesMap = loadLocalesMapFromDir(
  /\/plugins\/[^/]+\/locales\/([^/]+)\/(.*)\.json$/,
  pluginModules,
);

function deepMergeMessages(
  target: Record<string, unknown>,
  source: Record<string, unknown>,
): Record<string, unknown> {
  const result: Record<string, unknown> = { ...target };
  for (const [key, value] of Object.entries(source)) {
    const existing = result[key];
    if (
      existing &&
      typeof existing === 'object' &&
      !Array.isArray(existing) &&
      value &&
      typeof value === 'object' &&
      !Array.isArray(value)
    ) {
      result[key] = deepMergeMessages(
        existing as Record<string, unknown>,
        value as Record<string, unknown>,
      );
    } else {
      result[key] = value;
    }
  }
  return result;
}

async function loadAppBucket(lang: string): Promise<Record<string, unknown>> {
  const [shellLocale, featureLocale, pluginLocale] = await Promise.all([
    shellLocalesMap[lang]?.(),
    featureLocalesMap[lang]?.(),
    pluginLocalesMap[lang]?.(),
  ]);

  const shellMessages = (shellLocale?.default ?? {}) as Record<string, unknown>;
  const featureMessages = (featureLocale?.default ?? {}) as Record<
    string,
    unknown
  >;
  const pluginMessages = (pluginLocale?.default ?? {}) as Record<
    string,
    unknown
  >;

  return deepMergeMessages(
    deepMergeMessages(shellMessages, featureMessages),
    pluginMessages,
  );
}

/**
 * 加载应用特有的语言包（壳 + features + src/plugins locales），
 * 若当前语言未内置完整语言包，则先加载 fallback 语言包再合并覆盖。
 */
async function loadMessages(lang: SupportedLanguagesType) {
  const fallbackLang = resolveUiFallbackLocale(
    lang,
    Object.keys(shellLocalesMap),
  );

  if (fallbackLang !== lang) {
    const [fallbackMsgs, exactMsgs] = await Promise.all([
      loadAppBucket(fallbackLang),
      loadAppBucket(lang),
      loadThirdPartyMessage(lang, fallbackLang),
    ]);
    return deepMergeMessages(fallbackMsgs, exactMsgs) as Record<string, string>;
  }

  const [exactMsgs] = await Promise.all([
    loadAppBucket(lang),
    loadThirdPartyMessage(lang, lang),
  ]);
  return exactMsgs as Record<string, string>;
}

/**
 * 加载第三方组件库的语言包
 * @param lang
 * @param fallbackLang
 */
async function loadThirdPartyMessage(
  lang: SupportedLanguagesType,
  fallbackLang: string,
) {
  await Promise.all([
    loadAntdLocale(lang, fallbackLang),
    loadDayjsLocale(lang, fallbackLang),
  ]);
}

/**
 * 加载dayjs的语言包
 * @param lang
 * @param fallbackLang
 */
async function loadDayjsLocale(
  lang: SupportedLanguagesType,
  fallbackLang: string,
) {
  const effective =
    lang === 'zh-CN' || lang === 'en-US' ? lang : fallbackLang;
  let locale;
  switch (effective) {
    case 'en-US': {
      locale = await import('dayjs/locale/en');
      break;
    }
    case 'zh-CN': {
      locale = await import('dayjs/locale/zh-cn');
      break;
    }
    // 默认使用英语
    default: {
      locale = await import('dayjs/locale/en');
    }
  }
  if (locale) {
    dayjs.locale(locale);
  } else {
    console.error(`Failed to load dayjs locale for ${lang}`);
  }
}

/**
 * 加载antd的语言包
 * @param lang
 * @param fallbackLang
 */
async function loadAntdLocale(
  lang: SupportedLanguagesType,
  fallbackLang: string,
) {
  const effective =
    lang === 'zh-CN' || lang === 'en-US' ? lang : fallbackLang;
  switch (effective) {
    case 'en-US': {
      antdLocale.value = antdEnLocale;
      break;
    }
    case 'zh-CN': {
      antdLocale.value = antdDefaultLocale;
      break;
    }
    default: {
      antdLocale.value = antdDefaultLocale;
    }
  }
}

async function setupI18n(app: App, options: LocaleSetupOptions = {}) {
  await coreSetup(app, {
    defaultLocale: preferences.app.locale,
    loadMessages,
    missingWarn: !import.meta.env.PROD,
    ...options,
  });
}

/**
 * 返回前端已内置完整 UI 语言包（shell/langs）的语言码列表，
 * 用于与后端已启用语言取交集，避免管理端切出残缺页面。
 */
function getBuiltinUiLocales(): string[] {
  return Object.keys(shellLocalesMap);
}

export { $t, antdLocale, getBuiltinUiLocales, setupI18n };
