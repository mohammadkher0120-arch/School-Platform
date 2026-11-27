import { BookOpen, CalendarDays, ClipboardList, ContactRound, FilePen, LayoutDashboard, Library, Megaphone, MessagesSquare, ScrollText, Settings, UsersRound, Wallet, type LucideIcon } from 'lucide-react';
import type { Perspective } from './auth';

export interface NavItem {
  key: string;
  label: string;
  icon: LucideIcon;
  to: string;
  /** Kept for the sidebar contract; the institute menus have no sub-items. */
  children?: Array<{ label: string; to: string }>;
}

interface NavDefinition {
  key: string;
  icon: LucideIcon;
  to: string;
  /** The label per perspective; a perspective without a label does not see the item. */
  labels: Partial<Record<Perspective, string>>;
  /** Any one of these permissions is also required. */
  anyOf: string[];
}

/*
 * The screens, in menu order (the timetable follows the dashboard for every role):
 * - administrator: dashboard, courses and groups, students, teachers, question bank, messages, finance, settings
 * - teacher: dashboard, my groups, my students, homework (grading queue), exams (online exams to grade), question bank,
 *   messages
 * - student: dashboard, my courses, my homework, my exams, transcript, messages, my account
 * Notifications live in the top bar; a group opens its hub page from the groups list.
 */
const DEFINITIONS: NavDefinition[] = [
  { key: 'dashboard', icon: LayoutDashboard, to: '/', anyOf: [], labels: { admin: 'لوحة المتابعة', teacher: 'لوحة المتابعة', student: 'لوحة المتابعة', none: 'لوحة المتابعة' } },
  { key: 'timetable', icon: CalendarDays, to: '/timetable', anyOf: ['groups.view'], labels: { admin: 'الجدول', teacher: 'الجدول', student: 'الجدول' } },
  { key: 'groups', icon: BookOpen, to: '/groups', anyOf: ['groups.view'], labels: { admin: 'الدورات والمجموعات', teacher: 'مجموعاتي', student: 'دوراتي' } },
  { key: 'students', icon: UsersRound, to: '/students', anyOf: ['students.view'], labels: { admin: 'الطلاب', teacher: 'طلابي' } },
  { key: 'teachers', icon: ContactRound, to: '/teachers', anyOf: ['teachers.manage'], labels: { admin: 'الأساتذة' } },
  { key: 'homework', icon: ClipboardList, to: '/homework', anyOf: ['homework.manage', 'homework.submit'], labels: { teacher: 'الوظائف', student: 'وظائفي' } },
  { key: 'exams', icon: FilePen, to: '/exams', anyOf: ['exams.manage', 'exams.take'], labels: { teacher: 'الامتحانات', student: 'امتحاناتي' } },
  { key: 'question-bank', icon: Library, to: '/question-bank', anyOf: ['exams.manage'], labels: { admin: 'بنك الأسئلة', teacher: 'بنك الأسئلة' } },
  { key: 'transcript', icon: ScrollText, to: '/transcript', anyOf: ['homework.submit'], labels: { student: 'كشف الدرجات' } },
  { key: 'announcements', icon: Megaphone, to: '/announcements', anyOf: [], labels: { admin: 'الإعلانات', teacher: 'الإعلانات', student: 'الإعلانات' } },
  { key: 'messages', icon: MessagesSquare, to: '/messages', anyOf: ['chat.use'], labels: { admin: 'الرسائل', teacher: 'الرسائل', student: 'الرسائل' } },
  { key: 'finance', icon: Wallet, to: '/finance', anyOf: ['finance.manage'], labels: { admin: 'المالية' } },
  { key: 'my-finance', icon: Wallet, to: '/my-finance', anyOf: ['finance.view_own'], labels: { student: 'حسابي المالي' } },
  { key: 'settings', icon: Settings, to: '/settings', anyOf: ['settings.manage', 'users.manage'], labels: { admin: 'الإعدادات' } },
];

export function visibleNavigation(perspective: Perspective, canAny: (permissions: readonly string[]) => boolean): NavItem[] {
  return DEFINITIONS.flatMap((definition) => {
    const label = definition.labels[perspective];
    if (!label || (definition.anyOf.length > 0 && !canAny(definition.anyOf))) return [];
    return [{ key: definition.key, label, icon: definition.icon, to: definition.to }];
  });
}
