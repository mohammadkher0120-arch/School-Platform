import { api } from './client';
import { getData, getPage, patchData, postData, type FormPayload } from './endpoints';
import type { Enrollment, Group, GroupStatus, Weekday } from './types';

export interface GroupFilters {
  search?: string;
  status?: GroupStatus;
  course_id?: number;
  teacher_id?: number;
}

export interface GroupPayload {
  course_id: number;
  teacher_id: number;
  name: string;
  capacity: number;
  start_date: string;
  end_date: string;
  schedule_days: Weekday[];
  start_time: string;
  end_time: string;
  room_name: string | null;
  status: GroupStatus;
}

/** docs/api/02 — groups (scoped by the server to what the caller may open) and their enrollments. */
export const groupsApi = {
  page: (filters: GroupFilters, afterId: string | null, signal?: AbortSignal) => getPage<Group>('/api/groups', afterId, { ...filters }, signal),
  show: (id: number, signal?: AbortSignal) => getData<Group>(`/api/groups/${id}`, undefined, signal),
  create: (body: GroupPayload) => postData<Group>('/api/groups', body),
  update: (id: number, body: Partial<GroupPayload>) => patchData<Group>(`/api/groups/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/groups/${id}`),
};

export const enrollmentsApi = {
  page: (groupId: number, status: string | undefined, afterId: string | null, signal?: AbortSignal) =>
    getPage<Enrollment>(`/api/groups/${groupId}/enrollments`, afterId, { status }, signal),
  enroll: (groupId: number, body: FormPayload) => postData<Enrollment>(`/api/groups/${groupId}/enrollments`, body),
  update: (id: number, body: { status?: 'withdrawn' | 'completed'; withdrawn_at?: string; notes?: string | null }) =>
    patchData<Enrollment>(`/api/enrollments/${id}`, body),
};
