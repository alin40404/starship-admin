/**
 * 语言管理（/platform/languages）权限码，与后端 LanguagePermissions.php 保持一致。
 */
export const LANGUAGE_PERMISSIONS = {
  BATCH_STATUS: 'system.languages.batch_status',
  CREATE: 'system.languages.create',
  MANAGE: 'system.languages',
  QUERY: 'system.languages.query',
  STATUS: 'system.languages.status',
  UPDATE: 'system.languages.update',
} as const;
