import { requestClient } from '#/api/request';

export interface DevModuleRow {
  name: string;
  title: string;
  i18n?: {
    title?: Record<string, string>;
  };
  version: string | null;
  icon?: null | string;
  icon_color?: null | string;
  enabled: boolean;
  directory: string;
  providers: string[];
  seeders: string[];
  providers_count: number;
  seeders_count: number;
  dev_only: boolean;
}

export interface DevModuleDetail extends DevModuleRow {
  manifest: Record<string, unknown>;
  manifest_path: string;
}

export function fetchDevModules() {
  return requestClient.get<DevModuleRow[]>('/dev/modules');
}

export function fetchDevModule(name: string) {
  return requestClient.get<DevModuleDetail>(`/dev/modules/${name}`);
}

export function updateDevModuleStatus(name: string, enabled: boolean) {
  return requestClient.post<DevModuleRow>(`/dev/modules/${name}/status`, { enabled });
}
