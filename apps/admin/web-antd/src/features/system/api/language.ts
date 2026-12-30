import type {
  ActiveLanguageItem,
  LanguageDirection,
} from '#/composables/use-active-languages';

import { requestClient } from '#/api/request';

export type { ActiveLanguageItem, LanguageDirection };

export interface LanguageRow extends ActiveLanguageItem {
  created_at?: string;
  created_by?: string;
  updated_at?: string;
}

export interface LanguagePageResult {
  current_page: number;
  data: LanguageRow[];
  per_page: number;
  total: number;
}

export interface LanguageQueryParams {
  direction?: LanguageDirection;
  enabled?: 0 | 1;
  keyword?: string;
  page?: number;
  per_page?: number;
  portal_enabled?: 0 | 1;
  sort_field?: string;
  sort_order?: 'asc' | 'desc';
}

export interface LanguagePayload {
  code: string;
  direction?: LanguageDirection;
  enabled?: 0 | 1;
  fallback_code?: null | string;
  is_default?: 0 | 1;
  is_required?: 0 | 1;
  laravel_locale?: null | string;
  lock_version?: number;
  name: string;
  native_name: string;
  portal_enabled?: 0 | 1;
  sort?: number;
}

export function fetchLanguagePage(params: LanguageQueryParams) {
  return requestClient.get<LanguagePageResult>('/system/languages', { params });
}

export function fetchLanguage(id: number) {
  return requestClient.get<LanguageRow>(`/system/languages/${id}`);
}

export interface LanguageOptionItem {
  direction: LanguageDirection;
  enabled?: 0 | 1;
  is_default: 0 | 1;
  is_required: 0 | 1;
  label: string;
  name: string;
  native_name?: string;
  portal_enabled: 0 | 1;
  value: string;
}

export function fetchLanguageOptions(params?: { include_disabled?: 0 | 1 }) {
  return requestClient.get<LanguageOptionItem[]>('/system/language-options', {
    params,
  });
}

export function createLanguage(data: LanguagePayload) {
  return requestClient.post<LanguageRow>('/system/languages', data);
}

export function updateLanguage(id: number, data: Partial<LanguagePayload>) {
  return requestClient.post<LanguageRow>(`/system/languages/${id}`, data);
}

export function updateLanguageStatus(id: number, enabled: 0 | 1) {
  return requestClient.post<LanguageRow>(`/system/languages/${id}/status`, {
    enabled,
  });
}

export function updateLanguagePortalStatus(id: number, portal_enabled: 0 | 1) {
  return requestClient.post<LanguageRow>(
    `/system/languages/${id}/portal-status`,
    { portal_enabled },
  );
}

export function batchUpdateLanguageStatus(ids: number[], enabled: 0 | 1) {
  return requestClient.post<null>('/system/languages/batch-status', {
    enabled,
    ids,
  });
}

export function updateLanguageSort(id: number, sort: number) {
  return requestClient.post<LanguageRow>(`/system/languages/${id}/sort`, {
    sort,
  });
}

export function deleteLanguage(id: number) {
  return requestClient.post<null>(`/system/languages/${id}/delete`);
}

export function batchDeleteLanguages(ids: number[]) {
  return requestClient.post<null>('/system/languages/batch-delete', { ids });
}

export function batchUpdateLanguageFallback(
  ids: number[],
  fallback_code: null | string,
) {
  return requestClient.post<{ updated: number }>(
    '/system/languages/batch-fallback',
    { fallback_code, ids },
  );
}
