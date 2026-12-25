import type { LaravelPaginate } from './types';

import { requestClient } from '#/api/request';

export interface PersonalPermissionAdminRow {
  id: number;
  username: string;
  nickname: string | null;
  real_name: string | null;
  avatar: string | null;
  email: string | null;
  mobile: string | null;
  dept_id: number | null;
  status: number;
  is_super: number;
  updated_at: string;
  department?: { id: number; name: string } | null;
  roles?: { id: number; name: string; code?: string }[];
  grant_count: number;
  deny_count: number;
  has_personal_override: boolean;
}

export interface PersonalPermissionOptionRow {
  id: number;
  username: string;
  nickname: string | null;
  real_name: string | null;
  mobile: string | null;
  dept_id: number | null;
  status: number;
  department?: { id: number; name: string } | null;
  roles?: { id: number; name: string }[];
  grant_count: number;
  deny_count: number;
  has_personal_override: boolean;
}

export interface PersonalPermissionMenuNode {
  id: number;
  parent_id: number;
  /** 1目录 2菜单 3按钮 4内嵌 5外链 */
  type: number;
  name: string;
  title: string | null;
  permission: string | null;
  icon: string | null;
  sort: number;
  status: number;
  module: {
    name: string;
    title: string;
    enabled: boolean;
    dev_only: boolean;
  } | null;
  children: PersonalPermissionMenuNode[];
}

export interface PersonalPermissionDetail {
  admin: {
    id: number;
    username: string;
    nickname: string | null;
    real_name: string | null;
    mobile: string | null;
    email: string | null;
    avatar: string | null;
    department: { id: number; name: string } | null;
    roles: { id: number; name: string; code: string }[];
  };
  role_menu_ids: number[];
  grant_menu_ids: number[];
  deny_menu_ids: number[];
  grant_count: number;
  deny_count: number;
  menu_tree: PersonalPermissionMenuNode[];
}

export interface PersonalPermissionPageQuery {
  page: number;
  per_page: number;
  keyword?: string;
  username?: string;
  name?: string;
  mobile?: string;
  dept_id?: number;
  has_override?: '0' | '1';
  sort_field?: string;
  sort_order?: 'asc' | 'desc';
}

export interface PersonalPermissionSavePayload {
  grant_menu_ids: number[];
  deny_menu_ids: number[];
}

export interface PersonalPermissionSaveResult {
  grant_menu_ids: number[];
  deny_menu_ids: number[];
  grant_count: number;
  deny_count: number;
  changed: boolean;
}

export interface PersonalPermissionCopyPayload {
  source_admin_id: number;
  target_admin_ids: number[];
}

export function fetchPersonalPermissionPage(
  params: PersonalPermissionPageQuery,
) {
  return requestClient.get<LaravelPaginate<PersonalPermissionAdminRow>>(
    '/system/personal-permissions',
    { params },
  );
}

export function fetchPersonalPermissionOptions(params?: {
  keyword?: string;
  ids?: number[];
  limit?: number;
}) {
  return requestClient.get<PersonalPermissionOptionRow[]>(
    '/system/personal-permissions/options',
    { params },
  );
}

export function fetchPersonalPermissionDetail(adminId: number) {
  return requestClient.get<PersonalPermissionDetail>(
    `/system/personal-permissions/${adminId}`,
  );
}

export function savePersonalPermissions(
  adminId: number,
  data: PersonalPermissionSavePayload,
) {
  return requestClient.post<PersonalPermissionSaveResult>(
    `/system/personal-permissions/${adminId}`,
    data,
  );
}

export function copyPersonalPermissions(data: PersonalPermissionCopyPayload) {
  return requestClient.post<{ copied_count: number }>(
    '/system/personal-permissions/copy',
    data,
  );
}
