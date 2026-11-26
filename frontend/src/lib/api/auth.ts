import { api, ensureCsrfCookie } from './client';
import { getData, patchData, postData } from './endpoints';
import type { CurrentUser } from './types';

/** docs/api/01 — authentication and the signed-in account. */
export const authApi = {
  me: (signal?: AbortSignal) => getData<CurrentUser>('/api/auth/me', undefined, signal),
  async login(email: string, password: string): Promise<CurrentUser> {
    await ensureCsrfCookie();
    return postData<CurrentUser>('/api/auth/login', { email, password });
  },
  logout: () => api.post<void>('/api/auth/logout'),
  forgotPassword: (email: string) => api.post<{ message: string }>('/api/auth/forgot-password', { email }),
  resetPassword: (body: { email: string; token: string; password: string }) => api.post<{ message: string }>('/api/auth/reset-password', body),
  changePassword: (body: { current_password: string; password: string }) => patchData<void>('/api/auth/password', body),
};
