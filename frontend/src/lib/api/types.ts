// Response shapes from docs/api. Ids are kept exactly as the backend sends them (integer or string per domain).

export interface CurrentUser {
  id: number;
  name: string;
  email: string;
  roles: string[];
  permissions: string[];
  teacher_id: number | null;
  guardian_id: number | null;
  student_id: number | null;
  staff_id: number | null;
}

export interface SchoolProfile {
  name: string;
  timezone: string | null;
  currency_code: string | null;
  logo_url: string | null;
}

export interface AcademicYear {
  id: number;
  name: string;
  start_date: string;
  end_date: string;
  is_current: boolean;
  is_locked: boolean;
}

export interface AcademicTerm {
  id: number;
  academic_year_id: number;
  name_ar: string;
  name_en: string | null;
  term_order: number;
  start_date: string;
  end_date: string;
  is_current: boolean;
  is_locked: boolean;
}

export type NotificationKind = 'attendance.absence' | 'results.published' | 'finance.invoice_issued' | 'finance.invoice_overdue';

export interface AppNotification {
  id: string;
  cursor: string;
  kind: NotificationKind | string;
  title: string;
  body: string;
  data: Record<string, unknown>;
  read_at: string | null;
  created_at: string;
}

export type AnnouncementAudience = 'school' | 'guardians' | 'grade_level' | 'class_section';

export interface FeedAnnouncement {
  id: string;
  title: string;
  body: string;
  audience: AnnouncementAudience | string;
  grade_level_id: string | null;
  class_section_id: string | null;
  publish_at: string;
  expires_at: string | null;
  status: string;
  is_read: boolean;
}

export type StudentStatus = 'active' | 'graduated' | 'transferred_out' | 'withdrawn' | 'suspended';

export interface StudentSummary {
  id: string;
  student_number: string;
  name_ar: string;
  name_en: string | null;
  status: StudentStatus | string;
}

export interface StudentDetail extends StudentSummary {
  national_id: string | null;
  gender: 'male' | 'female' | null;
  birth_date: string | null;
  birth_place: string | null;
  nationality: string | null;
  admission_date: string | null;
  archived: boolean;
}

export interface GuardianLink {
  id: string;
  guardian_id: string;
  student_id: string;
  relationship_type: string;
  is_primary_contact: boolean;
  is_emergency_contact: boolean;
  has_custody: boolean;
  can_pickup: boolean;
  is_active: boolean;
  guardian: { name_ar: string; name_en: string | null; primary_phone: string | null };
}

export interface Enrollment {
  id: string;
  student_id: string;
  academic_year_id: string;
  grade_level_id: string;
  class_section_id: string;
  enrollment_date: string;
  end_date: string | null;
  enrollment_type: string;
  status: string;
}

export interface ClassSection {
  id: number;
  academic_year_id: number;
  grade_level_id: number;
  section_code: string;
  name_ar: string;
}

export interface EducationalStage {
  id: number;
  name_ar: string;
}

export interface GradeLevel {
  id: number;
  educational_stage_id: number;
  name_ar: string;
}

export interface AttendanceTotals {
  present: number;
  absent: number;
  late: number;
  excused: number;
  total: number;
  attendance_rate: string | null;
}

export interface AttendanceMonth extends AttendanceTotals {
  month: string;
}

export interface StudentBalance {
  student_id: string;
  currency_code: string | null;
  balance: string;
  outstanding: string;
  unapplied_credit: string;
}

export interface Invoice {
  id: string;
  invoice_number: string;
  student_id: string;
  academic_year_id: string;
  fee_period: string;
  status: 'issued' | 'void' | string;
  currency_code: string;
  total: string;
  amount_paid: string;
  amount_due: string;
  payment_status: 'unpaid' | 'partial' | 'paid' | 'void' | string;
  issue_date: string;
  due_date: string;
}

export interface DashboardData {
  generated_at: string;
  academic_year: { id: string; name: string } | null;
  sections: {
    me: { unread_notifications: number; unread_announcements: number };
  };
}
