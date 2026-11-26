import { getData } from './endpoints';
import type { Dashboard } from './types';

/** docs/api/01 — the role-tailored landing figures. */
export const dashboardApi = {
  get: (signal?: AbortSignal) => getData<Dashboard>('/api/dashboard', undefined, signal),
};
