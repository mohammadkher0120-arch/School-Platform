import { getData, getPage, patchData, postData, putData, uploadData, type FormPayload } from './endpoints';
import type { InstituteProfile, RoleDefinition, UserAccount } from './types';

/** docs/api/01 — the institute profile, accounts and roles. */
export const settingsApi = {
  profile: (signal?: AbortSignal) => getData<InstituteProfile>('/api/settings/profile', undefined, signal),
  updateProfile: (body: FormPayload) => putData<InstituteProfile>('/api/settings/profile', body),
  uploadLogo: (file: File) => {
    const form = new FormData();
    form.append('logo', file);
    return uploadData<InstituteProfile>('/api/settings/profile/logo', form);
  },
};

export interface UserFilters {
  search?: string;
  role?: string;
  is_active?: string;
}

export const usersApi = {
  page: (filters: UserFilters, afterId: string | null, signal?: AbortSignal) => getPage<UserAccount>('/api/admin/users', afterId, { ...filters }, signal),
  create: (body: FormPayload) => postData<UserAccount>('/api/admin/users', body),
  update: (id: number, body: FormPayload) => patchData<UserAccount>(`/api/admin/users/${id}`, body),
  roles: (signal?: AbortSignal) => getData<RoleDefinition[]>('/api/admin/roles', undefined, signal),
};
