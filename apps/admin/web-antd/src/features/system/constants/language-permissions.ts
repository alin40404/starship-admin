/**
 * 语言管理（/platform/languages）权限码，与后端 LanguagePermissions.php 保持一致。
 */
export const LANGUAGE_PERMISSIONS = {
  BATCH_DELETE: 'system.languages.batch_delete',
  BATCH_STATUS: 'system.languages.batch_status',
  CREATE: 'system.languages.create',
  DELETE: 'system.languages.delete',
  MANAGE: 'system.languages',
  QUERY: 'system.languages.query',
  SORT: 'system.languages.sort',
  STATUS: 'system.languages.status',
  UPDATE: 'system.languages.update',
} as const;
