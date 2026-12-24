import {
  defineOverridesPreferences,
  definePreferencesExtension,
} from '@vben/preferences';
import { VBEN_LOGO_URL } from '@vben/constants';

interface WebAntdPreferencesExtension {
  defaultTableSize: number;
  enableFormFullscreen: boolean;
  reportTitle: string;
  tenantMode: 'multi' | 'single';
}

/**
 * @description 项目配置文件
 * 只需要覆盖项目中的一部分配置，不需要的配置不用覆盖，会自动使用默认配置
 * !!! 更改配置后请清空缓存，否则可能不生效
 */
export const overridesPreferences = defineOverridesPreferences({
  // overrides
  app: {
    name: import.meta.env.VITE_APP_TITLE,
    /** 与 Starship 后端菜单、路由一致：由接口返回动态路由 */
    accessMode: 'backend',
    /** 与种子菜单「工作台 / 控制台」路径一致 */
    defaultHomePath: '/dashboard/console',
    /** 本地默认头像（public/default-avatar.png） */
    defaultAvatar: '/default-avatar.png',
  },
  logo: {
    source: VBEN_LOGO_URL,
  },
  copyright: {
    companyName: import.meta.env.VITE_APP_TITLE,
    companySiteLink: '',
    date: String(new Date().getFullYear()),
    enable: true,
    icp: '',
    icpLink: '',
  },
  theme: {
    mode: 'light',
    radius: '0.25',
    fontSize: 16,
    // 项目品牌主色。覆盖后会同步到内置主题「默认」、默认主色和重置结果。
    // colorPrimary: 'hsl(212 100% 45%)',
  },
});

export const preferencesExtension =
  definePreferencesExtension<WebAntdPreferencesExtension>({
    tabLabel: 'preferences.antd.tabLabel',
    title: 'preferences.antd.title',
    fields: [
      {
        component: 'switch',
        defaultValue: true,
        key: 'enableFormFullscreen',
        label: 'preferences.antd.fields.enableFormFullscreen.label',
        tip: 'preferences.antd.fields.enableFormFullscreen.tip',
      },
      {
        component: 'select',
        defaultValue: 'single',
        key: 'tenantMode',
        label: 'preferences.antd.fields.tenantMode.label',
        options: [
          {
            label: 'preferences.antd.fields.tenantMode.options.single.label',
            value: 'single',
          },
          {
            label: 'preferences.antd.fields.tenantMode.options.multi.label',
            value: 'multi',
          },
        ],
      },
      {
        component: 'number',
        componentProps: {
          max: 200,
          min: 10,
          step: 10,
        },
        defaultValue: 20,
        key: 'defaultTableSize',
        label: 'preferences.antd.fields.defaultTableSize.label',
      },
      {
        component: 'input',
        defaultValue: '',
        key: 'reportTitle',
        label: 'preferences.antd.fields.reportTitle.label',
        placeholder: 'preferences.antd.fields.reportTitle.placeholder',
      },
    ],
  });
