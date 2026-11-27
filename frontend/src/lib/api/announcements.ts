import { api } from './client';
import { getPage, patchData, postData } from './endpoints';
import type { Announcement } from './types';

export interface AnnouncementInput {
  title: string;
  body: string;
  /** null: the whole institute (administration only). */
  group_id: number | null;
  is_pinned: boolean;
}

/** docs/api/01 — announcements to the institute or to a group. */
export const announcementsApi = {
  page: (groupId: number | undefined, afterId: string | null, signal?: AbortSignal) => getPage<Announcement>('/api/announcements', afterId, { group_id: groupId }, signal),
  create: (body: AnnouncementInput) => postData<Announcement>('/api/announcements', body),
  update: (id: number, body: Partial<Omit<AnnouncementInput, 'group_id'>>) => patchData<Announcement>(`/api/announcements/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/announcements/${id}`),
};
