import { api } from './client';
import { getData, getPage, patchData, postData, type FormPayload } from './endpoints';
import type { Course } from './types';

export interface CourseFilters {
  search?: string;
  is_active?: string;
}

/** docs/api/02 — the course catalog. */
export const coursesApi = {
  page: (filters: CourseFilters, afterId: string | null, signal?: AbortSignal) => getPage<Course>('/api/courses', afterId, { ...filters }, signal),
  show: (id: number, signal?: AbortSignal) => getData<Course>(`/api/courses/${id}`, undefined, signal),
  create: (body: FormPayload) => postData<Course>('/api/courses', body),
  update: (id: number, body: FormPayload) => patchData<Course>(`/api/courses/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/courses/${id}`),
};
