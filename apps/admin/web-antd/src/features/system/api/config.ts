import { requestClient } from '#/api/request';

export interface ConfigRow {
  id: number;
  group_name: string;
  name: string;
  key: string;
  value: string | null;
  type: string;
  sort: number;
  remark: string | null;
}

export interface ConfigListResult {
  list: ConfigRow[];
  grouped: Record<string, ConfigRow[]>;
  base_version?: string;
}

export interface ConfigUpsertItem {
  key: string;
  value?: string | null;
  name?: string;
  group_name?: string;
  type?: string;
  sort?: number;
  remark?: string | null;
}

export function fetchConfigs(groupName?: string) {
  return requestClient.get<ConfigListResult>('/system/configs', {
    params: groupName ? { group_name: groupName } : undefined,
  });
}

export function batchUpsertConfigs(items: ConfigUpsertItem[]) {
  return requestClient.post('/system/configs', { items });
}

export function deleteConfig(id: number) {
  return requestClient.post(`/system/configs/${id}/delete`);
}

export function batchDeleteConfigs(ids: number[]) {
  return requestClient.post<{ deleted: number }>(
    '/system/configs/batch-destroy',
    { ids },
  );
}

export function testSmsConfig(mobile: string) {
  return requestClient.post<null>('/system/configs/sms-test', { mobile });
}

export function testMailConfig(email: string) {
  return requestClient.post<null>('/system/configs/mail-test', { email });
}
