import { getData, getPage, patchData, postData, type FormPayload } from './endpoints';
import type { Student, StudentStatus, Teacher } from './types';

export interface TeacherFilters {
  search?: string;
  is_active?: string;
}

export interface StudentFilters {
  search?: string;
  status?: StudentStatus;
  group_id?: number;
}

/** docs/api/02 — teacher and student profiles (an optional login is created with the profile). */
export const teachersApi = {
  page: (filters: TeacherFilters, afterId: string | null, signal?: AbortSignal) => getPage<Teacher>('/api/teachers', afterId, { ...filters }, signal),
  show: (id: number, signal?: AbortSignal) => getData<Teacher>(`/api/teachers/${id}`, undefined, signal),
  create: (body: FormPayload) => postData<Teacher>('/api/teachers', body),
  update: (id: number, body: FormPayload) => patchData<Teacher>(`/api/teachers/${id}`, body),
};

export const studentsApi = {
  page: (filters: StudentFilters, afterId: string | null, signal?: AbortSignal) => getPage<Student>('/api/students', afterId, { ...filters }, signal),
  show: (id: number, signal?: AbortSignal) => getData<Student>(`/api/students/${id}`, undefined, signal),
  create: (body: FormPayload) => postData<Student>('/api/students', body),
  update: (id: number, body: FormPayload) => patchData<Student>(`/api/students/${id}`, body),
  archive: (id: number) => postData<Student>(`/api/students/${id}/archive`),
};
