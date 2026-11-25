import { visibleNavigation } from './navigation';

const make = (permissions: string[]) => (required: readonly string[]) => required.some((permission) => permissions.includes(permission));

describe('visibleNavigation', () => {
  it('keeps the constitution order for an administrator', () => {
    const labels = visibleNavigation(() => true).map((item) => item.label);
    expect(labels).toEqual([
      'نظرة عامة',
      'الطلاب',
      'المعلمون والموظفون',
      'البنية الأكاديمية',
      'الجدول الدراسي',
      'الحضور والغياب',
      'الاختبارات والنتائج',
      'المالية والرسوم',
      'الإعلانات',
      'التقارير والتصدير',
      'الإعدادات والصلاحيات',
    ]);
  });

  it('reduces the teacher menu to the teacher template permissions', () => {
    const teacher = make([
      'academic.sections.view',
      'academic.subjects.view',
      'academic.holidays.view',
      'academic.timetables.view_own',
      'academic.attendance.view_own',
      'academic.attendance.manage_own',
      'academic.daily_attendance.view_own',
      'academic.assessments.view_own',
      'academic.marks.view_own',
    ]);
    expect(visibleNavigation(teacher).map((item) => item.label)).toEqual(['نظرة عامة', 'الجدول الدراسي', 'الحضور والغياب', 'الاختبارات والنتائج', 'الإعلانات']);
  });

  it('shows guardians and students only what needs no permission', () => {
    expect(visibleNavigation(make([])).map((item) => item.label)).toEqual(['نظرة عامة', 'الإعلانات']);
  });
});
