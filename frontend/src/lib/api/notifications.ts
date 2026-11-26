import { getPage, postData } from './endpoints';
import type { AppNotification } from './types';

export type NotificationFilter = 'all' | 'unread';

/** docs/api/01 — the signed-in user's in-app notifications. */
export const notificationsApi = {
  page: (filter: NotificationFilter, afterId: string | null, signal?: AbortSignal) =>
    getPage<AppNotification, { unread_count: number }>('/api/notifications', afterId, { unread: filter === 'unread' ? 'true' : undefined }, signal),
  markRead: (id: number) => postData<AppNotification>(`/api/notifications/${id}/read`),
  markAllRead: () => postData<{ marked: number }>('/api/notifications/read-all'),
};
