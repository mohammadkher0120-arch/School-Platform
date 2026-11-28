import {
  Bell,
  BookOpen,
  CalendarDays,
  ClipboardCheck,
  ContactRound,
  FilePen,
  LayoutDashboard,
  Library,
  Megaphone,
  MessagesSquare,
  ScrollText,
  Settings,
  UsersRound,
  Wallet,
  type LucideIcon,
} from 'lucide-react';
import type { Perspective } from './auth';

export interface NavItem {
  key: string;
  label: string;
  icon: LucideIcon;
  to: string;
  /** Kept for the sidebar contract; the institute menus have no sub-items. */
  children?: Array<{ label: string; to: string }>;
}

export interface NavSection {
  key: string;
  /** Shown above the section in the expanded sidebar; the first section of every menu has none. */
  title: string | null;
  items: NavItem[];
}

interface Entry {
  key: string;
  label: string;
  icon: LucideIcon;
  to: string;
  /** Any one of these permissions is required; empty = everyone in the perspective. */
  anyOf: string[];
}

interface SectionDefinition {
  key: string;
  title: string | null;
  entries: Entry[];
}

const dashboard: Entry = { key: 'dashboard', label: 'لوحة المتابعة', icon: LayoutDashboard, to: '/', anyOf: [] };
const timetable: Entry = { key: 'timetable', label: 'الجدول', icon: CalendarDays, to: '/timetable', anyOf: ['groups.view'] };
const announcements: Entry = { key: 'announcements', label: 'الإعلانات', icon: Megaphone, to: '/announcements', anyOf: [] };
const messages: Entry = { key: 'messages', label: 'الرسائل', icon: MessagesSquare, to: '/messages', anyOf: ['chat.use'] };
const notifications: Entry = { key: 'notifications', label: 'الإشعارات', icon: Bell, to: '/notifications', anyOf: [] };
const questionBank: Entry = { key: 'question-bank', label: 'بنك الأسئلة', icon: Library, to: '/question-bank', anyOf: ['exams.manage'] };

/*
 * The menus, by perspective and in order (docs/design/AUDIT.md, CLAUDE.md navigation):
 * - administrator: home · academic and training · community · finance · communication · system
 * - teacher: home · teaching · follow-up and assessment · communication — never administrative or financial screens
 * - student: home · learning and assessment · account and communication
 * The routes are unchanged; only their grouping and order are decided here. A group opens its hub from the groups list.
 */
const MENUS: Record<Perspective, SectionDefinition[]> = {
  admin: [
    { key: 'home', title: null, entries: [dashboard, timetable] },
    {
      key: 'academic',
      title: 'الأكاديمية والتدريب',
      entries: [{ key: 'groups', label: 'الدورات والمجموعات', icon: BookOpen, to: '/groups', anyOf: ['groups.view'] }, questionBank],
    },
    {
      key: 'community',
      title: 'المجتمع',
      entries: [
        { key: 'students', label: 'الطلاب', icon: UsersRound, to: '/students', anyOf: ['students.view'] },
        { key: 'teachers', label: 'المدرّسون', icon: ContactRound, to: '/teachers', anyOf: ['teachers.manage'] },
      ],
    },
    { key: 'finance', title: 'الإدارة المالية', entries: [{ key: 'finance', label: 'المالية', icon: Wallet, to: '/finance', anyOf: ['finance.manage'] }] },
    { key: 'communication', title: 'التواصل', entries: [messages, announcements, notifications] },
    {
      key: 'system',
      title: 'النظام',
      entries: [{ key: 'settings', label: 'الإعدادات', icon: Settings, to: '/settings', anyOf: ['settings.manage', 'users.manage'] }],
    },
  ],
  teacher: [
    { key: 'home', title: null, entries: [dashboard, timetable] },
    { key: 'teaching', title: 'التدريس', entries: [{ key: 'groups', label: 'مجموعاتي', icon: BookOpen, to: '/groups', anyOf: ['groups.view'] }] },
    {
      key: 'assessment',
      title: 'المتابعة والتقييم',
      entries: [
        { key: 'homework', label: 'تصحيح الوظائف', icon: ClipboardCheck, to: '/homework', anyOf: ['homework.manage'] },
        { key: 'exams', label: 'تصحيح الامتحانات', icon: FilePen, to: '/exams', anyOf: ['exams.manage'] },
        questionBank,
        { key: 'students', label: 'طلابي', icon: UsersRound, to: '/students', anyOf: ['students.view'] },
      ],
    },
    { key: 'communication', title: 'التواصل', entries: [messages, announcements, notifications] },
  ],
  student: [
    { key: 'home', title: null, entries: [dashboard, timetable] },
    {
      key: 'learning',
      title: 'التعلّم والتقييم',
      entries: [
        { key: 'groups', label: 'دوراتي', icon: BookOpen, to: '/groups', anyOf: ['groups.view'] },
        { key: 'homework', label: 'وظائفي', icon: ClipboardCheck, to: '/homework', anyOf: ['homework.submit'] },
        { key: 'exams', label: 'امتحاناتي', icon: FilePen, to: '/exams', anyOf: ['exams.take'] },
        { key: 'transcript', label: 'كشف الدرجات', icon: ScrollText, to: '/transcript', anyOf: ['homework.submit'] },
      ],
    },
    {
      key: 'account',
      title: 'الحساب والتواصل',
      entries: [{ key: 'my-finance', label: 'حسابي المالي', icon: Wallet, to: '/my-finance', anyOf: ['finance.view_own'] }, messages, announcements, notifications],
    },
  ],
  none: [{ key: 'home', title: null, entries: [dashboard, notifications] }],
};

/** The menu of a perspective, keeping only what the account may open and dropping sections left empty. */
export function visibleSections(perspective: Perspective, canAny: (permissions: readonly string[]) => boolean): NavSection[] {
  return MENUS[perspective].flatMap((section) => {
    const items = section.entries
      .filter((entry) => entry.anyOf.length === 0 || canAny(entry.anyOf))
      .map(({ key, label, icon, to }) => ({ key, label, icon, to }));
    return items.length === 0 ? [] : [{ key: section.key, title: section.title, items }];
  });
}

/** The same menu without its sections, in order. */
export function visibleNavigation(perspective: Perspective, canAny: (permissions: readonly string[]) => boolean): NavItem[] {
  return visibleSections(perspective, canAny).flatMap((section) => section.items);
}
