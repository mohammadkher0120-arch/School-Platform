import { perspectiveOf } from './auth';
import { visibleNavigation, visibleSections } from './navigation';
import type { CurrentUser } from '../lib/api/types';

const ADMIN = [
  'courses.view', 'courses.manage', 'groups.view', 'groups.manage', 'teachers.manage', 'students.view', 'students.manage',
  'enrollments.manage', 'materials.view', 'materials.manage', 'homework.view', 'homework.manage', 'attendance.view',
  'attendance.manage', 'exams.view', 'exams.manage', 'chat.use', 'chat.moderate', 'finance.manage', 'settings.manage', 'users.manage',
];
const TEACHER = [
  'courses.view', 'groups.view', 'students.view', 'materials.view', 'materials.manage', 'homework.view', 'homework.manage',
  'attendance.view', 'attendance.manage', 'exams.view', 'exams.manage', 'chat.use',
];
const STUDENT = ['courses.view', 'groups.view', 'materials.view', 'homework.view', 'homework.submit', 'attendance.view', 'exams.view', 'exams.take', 'chat.use', 'finance.view_own'];

function user(permissions: string[], links: Partial<Pick<CurrentUser, 'teacher_id' | 'student_id'>> = {}): CurrentUser {
  return { id: 1, name: 'x', email: 'x@example.test', roles: [], permissions, teacher_id: null, student_id: null, ...links };
}

const labels = (current: CurrentUser) => {
  const granted = new Set(current.permissions);
  return visibleNavigation(perspectiveOf(current), (required) => required.some((permission) => granted.has(permission))).map((item) => item.label);
};

describe('visibleNavigation', () => {
  it('gives the administrator eleven screens in six sections', () => {
    expect(labels(user(ADMIN))).toEqual(['لوحة المتابعة', 'الجدول', 'الدورات والمجموعات', 'بنك الأسئلة', 'الطلاب', 'المدرّسون', 'المالية', 'الرسائل', 'الإعلانات', 'الإشعارات', 'الإعدادات']);
    const granted = new Set(ADMIN);
    const sections = visibleSections('admin', (required) => required.some((permission) => granted.has(permission)));
    expect(sections.map((section) => section.title)).toEqual([null, 'الأكاديمية والتدريب', 'المجتمع', 'الإدارة المالية', 'التواصل', 'النظام']);
  });

  it('gives a teacher their groups, students, grading queues and messages', () => {
    expect(labels(user(TEACHER, { teacher_id: 3 }))).toEqual(['لوحة المتابعة', 'الجدول', 'مجموعاتي', 'تصحيح الوظائف', 'تصحيح الامتحانات', 'بنك الأسئلة', 'طلابي', 'الرسائل', 'الإعلانات', 'الإشعارات']);
    expect(labels(user(TEACHER, { teacher_id: 3 }))).not.toContain('المالية');
  });

  it('gives a student their courses, homework, exams, messages and account', () => {
    expect(labels(user(STUDENT, { student_id: 9 }))).toEqual(['لوحة المتابعة', 'الجدول', 'دوراتي', 'وظائفي', 'امتحاناتي', 'كشف الدرجات', 'حسابي المالي', 'الرسائل', 'الإعلانات', 'الإشعارات']);
  });

  it('shows only the dashboard and notifications to an account without a profile', () => {
    expect(labels(user([]))).toEqual(['لوحة المتابعة', 'الإشعارات']);
  });
});
