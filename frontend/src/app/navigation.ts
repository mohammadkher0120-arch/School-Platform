import {
  CalendarDays,
  ChartNoAxesCombined,
  ClipboardCheck,
  ClipboardList,
  ContactRound,
  Layers,
  LayoutDashboard,
  Megaphone,
  Settings,
  UsersRound,
  Wallet,
  type LucideIcon,
} from 'lucide-react';

export interface NavChild {
  label: string;
  to: string;
  /** Any one of these permissions shows the item. */
  anyOf: string[];
}

export interface NavItem {
  key: string;
  label: string;
  icon: LucideIcon;
  to: string;
  /** Empty = every signed-in user. */
  anyOf: string[];
  children?: NavChild[];
}

/** Menu order is fixed by the constitution (§7); visibility follows the effective permissions from `auth/me`. */
export const NAVIGATION: NavItem[] = [
  { key: 'overview', label: 'نظرة عامة', icon: LayoutDashboard, to: '/', anyOf: [] },
  {
    key: 'students',
    label: 'الطلاب',
    icon: UsersRound,
    to: '/students',
    anyOf: ['academic.students.view', 'academic.admissions.view', 'academic.guardians.view'],
    children: [
      { label: 'قائمة الطلاب', to: '/students', anyOf: ['academic.students.view'] },
      { label: 'طلبات القبول', to: '/admissions', anyOf: ['academic.admissions.view'] },
      { label: 'أولياء الأمور', to: '/guardians', anyOf: ['academic.guardians.view'] },
    ],
  },
  {
    key: 'people',
    label: 'المعلمون والموظفون',
    icon: ContactRound,
    to: '/teachers',
    anyOf: ['academic.teachers.view', 'academic.staff.view'],
    children: [
      { label: 'المعلمون', to: '/teachers', anyOf: ['academic.teachers.view'] },
      { label: 'الموظفون', to: '/staff', anyOf: ['academic.staff.view'] },
    ],
  },
  {
    key: 'structure',
    label: 'البنية الأكاديمية',
    icon: Layers,
    to: '/academic-years',
    anyOf: ['academic.years.view', 'academic.stages.view'],
    children: [
      { label: 'السنوات والفصول الدراسية', to: '/academic-years', anyOf: ['academic.years.view'] },
      { label: 'المراحل والصفوف والشعب', to: '/academic-structure', anyOf: ['academic.stages.view'] },
    ],
  },
  { key: 'timetable', label: 'الجدول الدراسي', icon: CalendarDays, to: '/timetable', anyOf: ['academic.timetables.view', 'academic.timetables.view_own'] },
  {
    key: 'attendance',
    label: 'الحضور والغياب',
    icon: ClipboardCheck,
    to: '/attendance',
    anyOf: [
      'academic.attendance.view',
      'academic.attendance.view_own',
      'academic.daily_attendance.view',
      'academic.daily_attendance.view_own',
      'academic.staff_attendance.view',
    ],
  },
  {
    key: 'assessments',
    label: 'الاختبارات والنتائج',
    icon: ClipboardList,
    to: '/assessments',
    anyOf: ['academic.assessments.view', 'academic.assessments.view_own', 'academic.marks.view', 'academic.marks.view_own', 'academic.results.view', 'academic.grading.view'],
  },
  {
    key: 'finance',
    label: 'المالية والرسوم',
    icon: Wallet,
    to: '/finance',
    anyOf: ['finance.fees.view', 'finance.discounts.view', 'finance.invoices.view', 'finance.payments.view', 'finance.accounts.view'],
  },
  { key: 'announcements', label: 'الإعلانات', icon: Megaphone, to: '/announcements', anyOf: [] },
  { key: 'reports', label: 'التقارير والتصدير', icon: ChartNoAxesCombined, to: '/reports', anyOf: ['reports.academic.export', 'reports.finance.export'] },
  {
    key: 'settings',
    label: 'الإعدادات والصلاحيات',
    icon: Settings,
    to: '/settings',
    anyOf: ['school.profile.view', 'school.settings.view', 'admin.users.view', 'admin.roles.view', 'admin.audit_logs.view'],
  },
];

export function visibleNavigation(canAny: (permissions: readonly string[]) => boolean): NavItem[] {
  return NAVIGATION.filter((item) => item.anyOf.length === 0 || canAny(item.anyOf)).map((item) => ({
    ...item,
    children: item.children?.filter((child) => canAny(child.anyOf)),
  }));
}

/** Modules whose screens are not built yet: they open a neutral placeholder page, never fake data. */
export const PENDING_MODULES: Array<{ path: string; title: string; anyOf: string[] }> = [
  { path: '/academic-structure', title: 'المراحل والصفوف والشعب', anyOf: ['academic.stages.view'] },
  ...NAVIGATION.filter((item) => !['overview', 'students', 'people', 'structure', 'announcements'].includes(item.key)).map((item) => ({
    path: item.to,
    title: item.label,
    anyOf: item.anyOf,
  })),
];
