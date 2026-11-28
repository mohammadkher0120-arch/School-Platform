import type { StatusTone } from '../components/ui/Display';
import type { AttemptStatus, AttendanceStatus, EnrollmentStatus, ExamMode, GroupStatus, HomeworkState, InvoiceStatus, LedgerEntryType, MaterialType, PaymentMethod, QuestionKind, StudentStatus, Weekday } from './api/types';

/** Arabic wording and chip tone of every status the API returns, in one place. */
export interface StatusLabel {
  label: string;
  tone: StatusTone;
}

export const GROUP_STATUS: Record<GroupStatus, StatusLabel> = {
  planned: { label: 'مخطّطة', tone: 'neutral' },
  active: { label: 'جارية', tone: 'success' },
  completed: { label: 'مكتملة', tone: 'neutral' },
  cancelled: { label: 'ملغاة', tone: 'error' },
};

export const STUDENT_STATUS: Record<StudentStatus, StatusLabel> = {
  active: { label: 'نشط', tone: 'success' },
  inactive: { label: 'غير نشط', tone: 'warning' },
  archived: { label: 'مؤرشف', tone: 'neutral' },
};

export const ENROLLMENT_STATUS: Record<EnrollmentStatus, StatusLabel> = {
  active: { label: 'فعّال', tone: 'success' },
  withdrawn: { label: 'منسحب', tone: 'warning' },
  completed: { label: 'مكتمل', tone: 'neutral' },
};

export const ATTENDANCE_STATUS: Record<AttendanceStatus, StatusLabel> = {
  present: { label: 'حاضر', tone: 'success' },
  late: { label: 'متأخر', tone: 'warning' },
  absent: { label: 'غائب', tone: 'error' },
  excused: { label: 'معذور', tone: 'neutral' },
};

export const HOMEWORK_STATE: Record<HomeworkState, StatusLabel> = {
  pending: { label: 'بانتظار التسليم', tone: 'warning' },
  submitted: { label: 'مُسلّمة', tone: 'neutral' },
  graded: { label: 'مصحّحة', tone: 'success' },
  missed: { label: 'فائتة', tone: 'error' },
};

export const EXAM_MODE: Record<ExamMode, string> = {
  offline: 'حضوري',
  online: 'إلكتروني',
};

export const QUESTION_KIND: Record<QuestionKind, string> = {
  single: 'اختيار إجابة واحدة',
  multiple: 'اختيار عدة إجابات',
  text: 'إجابة مكتوبة',
};

export const ATTEMPT_STATUS: Record<AttemptStatus, StatusLabel> = {
  in_progress: { label: 'قيد الحل', tone: 'warning' },
  submitted: { label: 'بانتظار التصحيح', tone: 'neutral' },
  graded: { label: 'مصحّح', tone: 'success' },
};

export const INVOICE_STATUS: Record<InvoiceStatus, StatusLabel> = {
  issued: { label: 'غير مدفوعة', tone: 'warning' },
  partially_paid: { label: 'مدفوعة جزئياً', tone: 'warning' },
  paid: { label: 'مدفوعة', tone: 'success' },
  void: { label: 'ملغاة', tone: 'neutral' },
};

export const PAYMENT_METHOD: Record<PaymentMethod, string> = {
  cash: 'نقداً',
  bank_transfer: 'تحويل بنكي',
  card: 'بطاقة',
  cheque: 'شيك',
  other: 'أخرى',
};

export const LEDGER_ENTRY: Record<LedgerEntryType, string> = {
  invoice: 'فاتورة',
  invoice_void: 'إلغاء فاتورة',
  payment: 'دفعة',
  refund: 'استرداد',
};

export const MATERIAL_TYPE: Record<MaterialType, string> = {
  pdf: 'ملف PDF',
  video: 'فيديو',
  file: 'ملف',
  link: 'رابط خارجي',
};

export const WEEKDAYS: ReadonlyArray<{ value: Weekday; label: string }> = [
  { value: 'sun', label: 'الأحد' },
  { value: 'mon', label: 'الاثنين' },
  { value: 'tue', label: 'الثلاثاء' },
  { value: 'wed', label: 'الأربعاء' },
  { value: 'thu', label: 'الخميس' },
  { value: 'fri', label: 'الجمعة' },
  { value: 'sat', label: 'السبت' },
];

/** «الأحد، الثلاثاء» in week order, whatever order the days were stored in. */
export function weekdayList(days: readonly Weekday[]): string {
  return WEEKDAYS.filter((day) => days.includes(day.value)).map((day) => day.label).join('، ');
}

export function optionsOf<K extends string>(labels: Record<K, StatusLabel | string>): Array<{ value: K; label: string }> {
  return (Object.keys(labels) as K[]).map((value) => {
    const entry = labels[value];
    return { value, label: typeof entry === 'string' ? entry : entry.label };
  });
}

/** The areas of the permission codes, in the order the roles screen lists them. */
export const PERMISSION_AREAS: ReadonlyArray<{ key: string; label: string }> = [
  { key: 'courses', label: 'الدورات' },
  { key: 'groups', label: 'المجموعات' },
  { key: 'teachers', label: 'المدرّسون' },
  { key: 'students', label: 'الطلاب' },
  { key: 'enrollments', label: 'التسجيل' },
  { key: 'materials', label: 'المحاضرات' },
  { key: 'homework', label: 'الوظائف' },
  { key: 'attendance', label: 'الحضور' },
  { key: 'exams', label: 'الامتحانات' },
  { key: 'chat', label: 'المحادثات' },
  { key: 'announcements', label: 'الإعلانات' },
  { key: 'finance', label: 'المالية' },
  { key: 'settings', label: 'الإعدادات' },
  { key: 'users', label: 'المستخدمون' },
];

/** Arabic names of the permissions (the same wording as the backend's config/institute_rbac.php). */
export const PERMISSION_LABELS: Record<string, string> = {
  'courses.view': 'عرض الدورات',
  'courses.manage': 'إدارة الدورات',
  'groups.view': 'عرض المجموعات',
  'groups.manage': 'إدارة كل المجموعات',
  'teachers.manage': 'إدارة المدرّسين',
  'students.view': 'عرض الطلاب',
  'students.manage': 'إدارة الطلاب',
  'enrollments.manage': 'إدارة التسجيل في المجموعات',
  'materials.view': 'عرض المحاضرات والمواد',
  'materials.manage': 'إدارة المحاضرات والمواد',
  'homework.view': 'عرض الوظائف',
  'homework.manage': 'إدارة الوظائف وتصحيحها',
  'homework.submit': 'تسليم الوظائف',
  'attendance.view': 'عرض الحضور',
  'attendance.manage': 'تسجيل الحضور وتصحيحه',
  'exams.view': 'عرض الامتحانات والدرجات',
  'exams.manage': 'إدارة الامتحانات ورصد الدرجات',
  'exams.take': 'تقديم الامتحانات الإلكترونية',
  'chat.use': 'استخدام المحادثات',
  'chat.moderate': 'الإشراف على كل المحادثات',
  'finance.manage': 'إدارة الفواتير والدفعات',
  'finance.view_own': 'عرض الحساب المالي الشخصي',
  'settings.manage': 'إدارة ملف المعهد',
  'users.manage': 'إدارة المستخدمين',
  'announcements.publish': 'نشر الإعلانات',
};
