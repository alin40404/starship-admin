import type { PluginOption } from 'vite';

import fs from 'node:fs';
import fsp from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { readPackageJSON } from '@vben/node-utils';

/**
 * 用于生成将loading样式注入到项目中
 * 为多app提供loading样式，无需在每个 app -> index.html单独引入
 */
async function viteInjectAppLoadingPlugin(
  isBuild: boolean,
  env: Record<string, any> = {},
  loadingTemplate = 'loading.html',
): Promise<PluginOption | undefined> {
  const { version } = await readPackageJSON(process.cwd());
  const envRaw = isBuild ? 'prod' : 'dev';
  const namespace = String(env.VITE_APP_NAMESPACE || '');
  const preferredCacheKey = namespace
    ? `${namespace}-${version}-${envRaw}-preferences-theme`
    : '';
  const preferredPreferencesKey = namespace
    ? `${namespace}-${version}-${envRaw}-preferences`
    : '';

  let loadingHtml = '';
  let projectPrimaryColor = 'hsl(212 100% 45%)';

  // 尽早根据 localStorage 偏好给 <html> 打上 dark，并同步 Loading 主色
  // StorageManager 存的是 JSON：{"value":"dark"|"light"|"auto"}
  const buildInjectScript = (defaultPrimaryColor: string) => `
  <script data-app-loading="inject-js">
  (function () {
    try {
      function readStorage(key, suffix) {
        var raw = key ? localStorage.getItem(key) : null;
        if (!raw && suffix) {
          for (var i = 0; i < localStorage.length; i++) {
            var currentKey = localStorage.key(i);
            if (currentKey && currentKey.slice(-suffix.length) === suffix) {
              raw = localStorage.getItem(currentKey);
              if (raw) break;
            }
          }
        }
        if (!raw) return null;
        try {
          var parsed = JSON.parse(raw);
          if (parsed && typeof parsed === 'object' && 'value' in parsed) {
            return parsed.value;
          }
        } catch (e) {}
        return raw;
      }

      var mode = readStorage(${JSON.stringify(preferredCacheKey)}, '-preferences-theme');
      var isDark = false;
      if (mode === 'dark') {
        isDark = true;
      } else if (mode === 'light') {
        isDark = false;
      } else if (mode === 'auto' || mode == null || mode === '') {
        isDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
      } else if (typeof mode === 'string' && /dark/.test(mode) && !/light/.test(mode)) {
        // 兼容未解析到 value 的旧缓存串
        isDark = true;
      }
      document.documentElement.classList.toggle('dark', isDark);

      var accent = ${JSON.stringify(defaultPrimaryColor)};
      var preferences = readStorage(${JSON.stringify(preferredPreferencesKey)}, '-preferences');
      var cachedPrimary = preferences && preferences.theme && preferences.theme.colorPrimary;
      if (typeof cachedPrimary === 'string' && cachedPrimary.trim()) {
        accent = cachedPrimary.trim();
      }
      if (accent) {
        document.documentElement.style.setProperty('--app-loading-accent', accent);
      }
    } catch (e) {}
  })();
  </script>
`;

  return {
    configResolved: async (config) => {
      loadingHtml = await getLoadingRawByHtmlTemplate(
        loadingTemplate,
        config.root,
      );
      projectPrimaryColor = await readProjectPrimaryColor(config.root);
    },
    enforce: 'pre',
    name: 'vite:inject-app-loading',
    transformIndexHtml: {
      handler(html) {
        if (!loadingHtml) {
          return html;
        }
        // 主题脚本放进 head，尽量赶在首次绘制前；Loading 节点仍注入 body
        let result = html;
        if (result.includes('</head>')) {
          result = result.replace(
            '</head>',
            `${buildInjectScript(projectPrimaryColor)}</head>`,
          );
        }
        const re = /<body\s*>/;
        if (re.test(result)) {
          result = result.replace(re, `<body>${loadingHtml}`);
        }
        return result;
      },
      order: 'pre',
    },
  };
}

/**
 * 读取项目 preferences.ts 中未注释的 colorPrimary。
 * 没有覆盖时回退到底座默认主色。
 */
async function readProjectPrimaryColor(appRoot = process.cwd()) {
  const fallback = 'hsl(212 100% 45%)';
  const preferencesPath = join(appRoot, 'src/preferences.ts');
  if (!fs.existsSync(preferencesPath)) {
    return fallback;
  }

  const source = await fsp.readFile(preferencesPath, 'utf8');
  const match = source.match(/^\s*colorPrimary:\s*['"]([^'"]+)['"]/m);
  const color = match?.[1]?.trim();
  return color || fallback;
}

/**
 * 用于获取loading的html模板
 * 优先读取应用根目录（Vite config.root）下的 loading.html
 */
async function getLoadingRawByHtmlTemplate(
  loadingTemplate: string,
  appRoot = process.cwd(),
) {
  const candidates = [
    join(appRoot, loadingTemplate),
    join(process.cwd(), loadingTemplate),
  ];

  for (const candidate of candidates) {
    if (fs.existsSync(candidate)) {
      return await fsp.readFile(candidate, 'utf8');
    }
  }

  const __dirname = fileURLToPath(new URL('.', import.meta.url));
  return await fsp.readFile(join(__dirname, './default-loading.html'), 'utf8');
}

export { viteInjectAppLoadingPlugin };
