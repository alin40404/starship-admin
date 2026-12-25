/**
 * 个人权限按钮权限，与 modules/System/app/Support/PersonalPermissionPermissions.php 保持一致。
 */
export const PERSONAL_PERMISSION_PERMISSIONS = {
  CONFIG: 'system.personal_permissions.config',
  COPY: 'system.personal_permissions.copy',
  MANAGE: 'system.personal_permissions',
  QUERY: 'system.personal_permissions.query',
} as const;

export type PersonalPermissionCode =
  (typeof PERSONAL_PERMISSION_PERMISSIONS)[keyof typeof PERSONAL_PERMISSION_PERMISSIONS];
