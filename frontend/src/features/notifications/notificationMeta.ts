import { Award, Bell, BookOpen, ClipboardCheck, ClipboardList, FileCheck2, FilePen, Inbox, Megaphone, ReceiptText, UserPlus, type LucideIcon } from 'lucide-react';
import type { AppNotification, NotificationType } from '../../lib/api/types';

const TYPE_ICONS: Record<NotificationType, LucideIcon> = {
  material_published: BookOpen,
  homework_assigned: ClipboardList,
  homework_submitted: Inbox,
  homework_graded: FileCheck2,
  attendance_absent: ClipboardCheck,
  exam_scheduled: FilePen,
  exam_submitted: Inbox,
  exam_graded: FileCheck2,
  invoice_issued: ReceiptText,
  announcement: Megaphone,
  enrollment_created: UserPlus,
  course_completed: Award,
};

export function notificationIcon(type: NotificationType): LucideIcon {
  return TYPE_ICONS[type] ?? Bell;
}

/** Where a notification leads: the group tab or screen of the record it announces, or null. */
export function notificationTarget(notification: AppNotification): string | null {
  const { group_id: groupId, invoice_id: invoiceId, exam_id: examId, enrollment_id: enrollmentId } = notification.data;
  switch (notification.type) {
    case 'material_published':
      return groupId ? `/groups/${groupId}?tab=materials` : null;
    case 'homework_assigned':
      return groupId ? `/groups/${groupId}?tab=homework` : '/homework';
    case 'homework_submitted':
      return groupId ? `/groups/${groupId}?tab=homework` : '/homework';
    case 'homework_graded':
      return groupId ? `/groups/${groupId}?tab=homework` : '/homework';
    case 'attendance_absent':
      return groupId ? `/groups/${groupId}?tab=attendance` : null;
    case 'exam_scheduled':
      return examId ? `/exams/${examId}` : '/exams';
    case 'exam_submitted':
      return '/exams';
    case 'exam_graded':
      return examId ? `/exams/${examId}` : groupId ? `/groups/${groupId}?tab=exams` : null;
    case 'invoice_issued':
      return invoiceId ? '/my-finance' : null;
    case 'announcement':
      return '/announcements';
    case 'enrollment_created':
      return groupId ? `/groups/${groupId}` : '/groups';
    case 'course_completed':
      return enrollmentId ? `/certificates/${enrollmentId}` : '/transcript';
    default:
      return null;
  }
}
