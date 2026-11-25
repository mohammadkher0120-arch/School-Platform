import { Bell, ClipboardCheck, ClipboardList, ReceiptText, type LucideIcon } from 'lucide-react';
import { api, type Envelope, type Page } from '../../lib/api/client';
import type { AppNotification } from '../../lib/api/types';

export type NotificationFilter = 'all' | 'unread';

export function fetchNotifications(filter: NotificationFilter, afterId: string | null, signal?: AbortSignal) {
  return api.get<Page<AppNotification>>('/api/notifications', { status: filter === 'unread' ? 'unread' : undefined, after_id: afterId ?? undefined }, signal);
}

export function markNotificationRead(id: string) {
  return api.post<Envelope<AppNotification>>(`/api/notifications/${encodeURIComponent(id)}/read`);
}

export function markAllNotificationsRead() {
  return api.post<Envelope<{ marked: number }>>('/api/notifications/read-all');
}

const KIND_ICONS: Record<string, LucideIcon> = {
  'attendance.absence': ClipboardCheck,
  'results.published': ClipboardList,
  'finance.invoice_issued': ReceiptText,
  'finance.invoice_overdue': ReceiptText,
};

export function notificationIcon(kind: string): LucideIcon {
  return KIND_ICONS[kind] ?? Bell;
}
