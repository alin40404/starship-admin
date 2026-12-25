# Changelog

本文件记录 **Starship Admin** 底座的版本变更。版本号遵循 [SemVer](https://semver.org/lang/zh-CN/)。

## [1.3.2] — 2026-12-25

### Added

- 补齐会员中心管理端中英文多语言（新增 `member.json` 语言包、`MemberCenter` / `MemberList` 菜单翻译，替换列表、表单与弹窗硬编码中文）
- 新增 `.cursor/rules/admin-i18n.mdc` 后台与模块多语言开发规范

## [1.3.1] — 2026-12-25

### Changed

- 复制个人权限弹窗改用 `useVbenForm` 与具名插槽，统一必填星号、间距及字段级校验提示
- 为原生 Ant Design `plugin-form` 表单补充必填星号统一样式兜底，避免回退为 `SimSun` 宋体星号

### Added

- 新增 `.cursor/rules/admin-form-standard.mdc` 后台表单与必填星号开发规范

## [1.3.0] — 2026-12-25

### Added

- 权限中心新增管理员个人权限配置与批量复制功能（支持角色权限基础上个人追加与收回）
- 角色权限树新增关键词搜索筛选与顶部吸顶工具栏
- 操作日志、登录日志、异常日志列表首列支持点击查看详情，并高亮未读异常 Trace ID

### Changed

- 按统一卡片风格重构操作日志、登录日志、异常日志详情抽屉，新增一键复制与点击蒙层关闭
- 异常日志列表附带 `log_hint` 并将详情延迟至抽屉展开后加载，避免高度跳动并优化批量已读/未读配色
- 个人权限配置抽屉改用内置 `loading` 消除空态闪烁，优化移动端列表上下分隔线与确认弹窗动态字号
- 新增 `.cursor/rules/admin-popup-loading.mdc` 弹窗/抽屉加载态规范

### Fixed

- 修复角色权限树搜索筛选未隐藏及首项目录间距问题
- 修复个人权限树移动端按钮复选框未左对齐问题

## [1.2.15] — 2026-12-24

### Changed

- Popconfirm 气泡确认框标题与描述字号统一调整为 `14px`

## [1.2.14] — 2026-12-24

### Fixed

- 主按钮底部投影调整为 `1px`

## [1.2.13] — 2026-12-24

### Added

- 管理端页面加载动画与启动页进度条颜色跟随项目主题主色

### Changed

- 底座版本号统一收敛至 `modules/System/config/system.php` 单一配置项

## [1.2.12] — 2026-12-24

### Added

- 支持通过项目主色配置覆盖管理端内置默认主题

## [1.2.11] — 2026-12-24

### Fixed

- 优化只读与禁用态表单控件的虚线边框及文本对比度样式

## [1.2.10] — 2026-12-24

### Fixed

- 未启用前端主题时自动回退到系统默认首页

## [1.2.9] — 2026-12-24

### Added

- Web 安装向导支持预填当前 `.env` 中的数据库和站点配置

### Changed

- 精简管理端工作区，移除 `backend-mock`、`playground` 及 Vben `docs` 目录
- 更正 README 安装步骤为先执行 `php artisan starship:install`

### Fixed

- 修复干净安装后管理端生产构建失败的问题

## [1.2.8] — 2026-11-27

### Added

- 底座版本号正式写入 `modules/System/config/system.php` 配置文件
- 统一管理端表单控件的只读 / 禁用态样式
