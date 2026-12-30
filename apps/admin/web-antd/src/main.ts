import { initPreferences, updatePreferences } from '@vben/preferences';
import { unmountGlobalLoading } from '@vben/utils';

import { overridesPreferences, preferencesExtension } from './preferences';
import { initTimezone } from './timezone-init';
import { initSystemLanguages } from './composables/use-active-languages';
import { applySiteBranding } from './utils/site-branding';
import {
  applyAdminApiTimeout,
  initAdminRuntimeConfig,
} from './utils/admin-runtime-config';
import {
  ensureBrowserOnInstallPath,
  resolveInstallStatus,
} from './utils/install-status';

/**
 * 应用初始化完成之后再进行页面加载渲染
 */
async function initApplication() {
  // name用于指定项目唯一标识
  // 用于区分不同项目的偏好设置以及存储数据的key前缀以及其他一些需要隔离的数据
  const env = import.meta.env.PROD ? 'prod' : 'dev';
  const appVersion = import.meta.env.VITE_APP_VERSION;
  const namespace = `${import.meta.env.VITE_APP_NAMESPACE}-${appVersion}-${env}`;

  // 先探测安装状态：未安装时优先进入 /install，并跳过依赖库表的启动请求
  const installed = await resolveInstallStatus(true);
  if (installed === false) {
    ensureBrowserOnInstallPath();
  }

  // app偏好设置初始化
  await initPreferences({
    extension: preferencesExtension,
    namespace,
    overrides: overridesPreferences,
  });

  if (installed !== false) {
    await initAdminRuntimeConfig();
  }

  const { requestClient, baseRequestClient } = await import('#/api/request');
  applyAdminApiTimeout(requestClient, baseRequestClient);

  // Vben 会把偏好写入 localStorage；历史缓存可能仍保留旧值（defu 合并不覆盖已存在字段），
  // 启动后强制采用项目约定配置。
  // 注意：不要覆盖 theme.mode，否则用户切换的深/浅色会在刷新后被打回 overrides 默认值。
  updatePreferences({
    app: {
      accessMode: overridesPreferences.app?.accessMode ?? 'backend',
      defaultHomePath: overridesPreferences.app?.defaultHomePath ?? '/dashboard/console',
      defaultAvatar:
        overridesPreferences.app?.defaultAvatar ?? '/default-avatar.png',
    },
    theme: {
      fontSize: overridesPreferences.theme?.fontSize ?? 16,
      radius: overridesPreferences.theme?.radius ?? '0.5',
    },
  });

  if (installed !== false) {
    await Promise.all([applySiteBranding(), initSystemLanguages()]);
  }

  initTimezone();

  // 启动应用并挂载
  // vue应用主要逻辑及视图
  const { bootstrap } = await import('./bootstrap');
  await bootstrap(namespace);

  // 移除并销毁loading
  unmountGlobalLoading();
}

initApplication();
