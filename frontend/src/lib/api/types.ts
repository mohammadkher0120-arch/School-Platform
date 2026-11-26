// Response shapes of the institute API, one to one with backend/docs/api 00–05. Ids are integers; money and scores are
// two-decimal strings; dates are YYYY-MM-DD; times of day HH:MM; timestamps ISO 8601 in UTC.

export type Id = number;
export type Money = string;
export type IsoDate = string;
export type Timestamp = string;

/* ---------------------------------------------------------------- auth, account, settings (docs/api/01) */

export type RoleName = 'institute_admin' | 'teacher' | 'student';

export interface CurrentUser {
  id: Id;
  name: string;
  email: string;
  roles: string[];
  permissions: string[];
  teacher_id: Id | null;
  student_id: Id | null;
}

export interface InstituteProfile {
  name: string;
  phone: string | null;
  email: string | null;
  address: string | null;
  currency_code: string;
  logo_url: string | null;
  is_configured: boolean;
}

export interface UserAccount {
  id: Id;
  name: string;
  email: string;
  is_active: boolean;
  roles: RoleName[];
  created_at: Timestamp | null;
}

export interface RoleDefinition {
  id: Id;
  name: RoleName;
  display_name_ar: string;
  display_name_en: string | null;
  permissions: string[];
}

export type NotificationType = 'material_published' | 'homework_assigned' | 'homework_graded' | 'attendance_absent' | 'exam_graded' | 'invoice_issued';

/** Deep-link ids carried by a notification, depending on its type. */
export interface NotificationLinks {
  group_id?: Id;
  material_id?: Id;
  assignment_id?: Id;
  submission_id?: Id;
  session_id?: Id;
  exam_id?: Id;
  invoice_id?: Id;
}

export interface AppNotification {
  id: Id;
  type: NotificationType;
  title: string;
  body: string;
  data: NotificationLinks;
  read_at: Timestamp | null;
  created_at: Timestamp;
}

/* ---------------------------------------------------------------- dashboard (docs/api/01) */

export interface MeetingToday {
  id: Id;
  name: string;
  course_name: string;
  start_time: string;
  end_time: string;
  room_name: string | null;
}

export interface AdminMetrics {
  active_students: number;
  active_teachers: number;
  active_courses: number;
  running_groups: number;
  active_enrollments: number;
  groups_meeting_today: number;
  finance: { invoiced: Money; collected: Money; outstanding: Money; overdue_invoices: number };
  unread_notifications: number;
}

export interface TeacherMetrics {
  running_groups: number;
  active_students: number;
  groups_meeting_today: MeetingToday[];
  submissions_to_grade: number;
  unread_notifications: number;
}

export interface StudentMetrics {
  active_groups: number;
  groups_meeting_today: MeetingToday[];
  homework_due: number;
  balance: Money;
  unread_notifications: number;
}

export type Dashboard =
  | { perspective: 'institute_admin'; metrics: AdminMetrics }
  | { perspective: 'teacher'; metrics: TeacherMetrics }
  | { perspective: 'student'; metrics: StudentMetrics }
  | { perspective: 'none'; metrics: { unread_notifications: number } };

/* ---------------------------------------------------------------- courses, groups, people (docs/api/02) */

export interface Course {
  id: Id;
  code: string;
  name: string;
  description: string | null;
  default_price: Money;
  duration_hours: number | null;
  is_active: boolean;
  groups_count?: number;
  created_at: Timestamp | null;
  updated_at: Timestamp | null;
}

export type GroupStatus = 'planned' | 'active' | 'completed' | 'cancelled';
export type Weekday = 'sun' | 'mon' | 'tue' | 'wed' | 'thu' | 'fri' | 'sat';

export interface Group {
  id: Id;
  name: string;
  course_id: Id;
  course?: { id: Id; code: string; name: string };
  teacher_id: Id;
  teacher?: { id: Id; full_name: string };
  capacity: number;
  active_enrollments_count?: number;
  start_date: IsoDate;
  end_date: IsoDate;
  schedule_days: Weekday[];
  start_time: string;
  end_time: string;
  room_name: string | null;
  status: GroupStatus;
  /** On the group detail only: the group's chat room. */
  conversation_id?: Id | null;
  created_at: Timestamp | null;
  updated_at: Timestamp | null;
}

export interface Teacher {
  id: Id;
  full_name: string;
  phone: string | null;
  specialization: string | null;
  is_active: boolean;
  user_id: Id | null;
  email?: string | null;
  groups_count?: number;
  created_at: Timestamp | null;
}

export type StudentStatus = 'active' | 'inactive' | 'archived';

export interface Student {
  id: Id;
  student_number: string;
  full_name: string;
  phone: string | null;
  guardian_name: string | null;
  guardian_phone: string | null;
  status: StudentStatus;
  user_id: Id | null;
  email?: string | null;
  created_at: Timestamp | null;
}

/** The few student fields shown next to records of other kinds. */
export interface StudentRef {
  id: Id;
  student_number: string;
  full_name: string;
}

export type EnrollmentStatus = 'active' | 'withdrawn' | 'completed';

export interface Enrollment {
  id: Id;
  group_id: Id;
  student_id: Id;
  student?: StudentRef;
  group?: { id: Id; name: string; course_name: string | null };
  agreed_price: Money;
  status: EnrollmentStatus;
  enrolled_at: IsoDate;
  withdrawn_at: IsoDate | null;
  notes: string | null;
  created_at: Timestamp | null;
}

/* ---------------------------------------------------------------- materials and homework (docs/api/03) */

export type MaterialType = 'pdf' | 'video' | 'file' | 'link';

export interface Material {
  id: Id;
  group_id: Id;
  title: string;
  description: string | null;
  type: MaterialType;
  external_url: string | null;
  download_path: string | null;
  mime_type: string | null;
  file_size: number | null;
  sort_order: number;
  published_at: Timestamp;
  is_published: boolean;
  created_at: Timestamp | null;
}

export interface HomeworkSubmission {
  id: Id;
  assignment_id: Id;
  student_id: Id;
  student?: StudentRef;
  assignment?: { id: Id; title: string; due_at: Timestamp; max_score: Money | null; group: { id: Id; name: string } | null };
  body: string | null;
  download_path: string | null;
  submitted_at: Timestamp;
  is_late: boolean;
  score: Money | null;
  feedback: string | null;
  graded_at: Timestamp | null;
  graded_by?: { id: Id; name: string } | null;
}

export type HomeworkState = 'pending' | 'submitted' | 'graded' | 'missed';

export interface HomeworkAssignment {
  id: Id;
  group_id: Id;
  group?: { id: Id; name: string };
  title: string;
  description: string;
  download_path: string | null;
  due_at: Timestamp;
  max_score: Money | null;
  allow_late: boolean;
  is_open: boolean;
  submissions_count?: number;
  my_submission?: HomeworkSubmission | null;
  my_state?: HomeworkState;
  created_at: Timestamp | null;
}

/* ---------------------------------------------------------------- attendance and exams (docs/api/04) */

export type AttendanceStatus = 'present' | 'absent' | 'late' | 'excused';

export interface AttendanceRecord {
  id: Id;
  session_id: Id;
  student_id: Id;
  status: AttendanceStatus;
  note: string | null;
  updated_at: Timestamp | null;
}

export interface GroupSession {
  id: Id;
  group_id: Id;
  session_date: IsoDate;
  topic: string | null;
  records_count?: number;
  my_record?: AttendanceRecord | null;
  created_at: Timestamp | null;
}

export interface Exam {
  id: Id;
  group_id: Id;
  title: string;
  exam_date: IsoDate;
  max_score: Money;
  marks_count?: number;
  my_mark?: ExamMark | null;
  created_at: Timestamp | null;
}

export interface ExamMark {
  id: Id;
  exam_id: Id;
  student_id: Id;
  score: Money | null;
  is_absent: boolean;
  note: string | null;
  updated_at: Timestamp | null;
}

export interface SessionRosterLine {
  student: StudentRef;
  record: AttendanceRecord | null;
}

export interface SessionDetail {
  session: GroupSession;
  roster: SessionRosterLine[];
}

export interface MarkRosterLine {
  student: StudentRef;
  mark: ExamMark | null;
}

export interface SubmissionRosterLine {
  student: StudentRef;
  submission: HomeworkSubmission | null;
}

export interface Correction {
  id: Id;
  old_value: string | null;
  new_value: string | null;
  reason: string;
  corrected_by?: { id: Id; name: string };
  created_at: Timestamp | null;
}

/* ---------------------------------------------------------------- chat and finance (docs/api/05) */

export interface ChatMessage {
  id: Id;
  conversation_id: Id;
  sender?: { id: Id; name: string };
  body: string | null;
  is_deleted: boolean;
  created_at: Timestamp;
}

export interface Conversation {
  id: Id;
  type: 'group' | 'direct';
  group_id: Id | null;
  title: string;
  counterpart: { id: Id; name: string } | null;
  last_message: ChatMessage | null;
  unread_count: number;
  updated_at: Timestamp | null;
}

export interface MessagePage {
  data: ChatMessage[];
  meta: { next_before_id: Id | null; next_after_id: Id | null };
}

export type InvoiceStatus = 'issued' | 'partially_paid' | 'paid' | 'void';
export type PaymentMethod = 'cash' | 'bank_transfer' | 'card' | 'cheque' | 'other';

export interface InvoiceLine {
  id: Id;
  description: string;
  amount: Money;
}

export interface Invoice {
  id: Id;
  invoice_number: string;
  student_id: Id;
  student?: StudentRef;
  enrollment_id: Id | null;
  status: InvoiceStatus;
  total_amount: Money;
  amount_paid: Money;
  balance_due: Money;
  due_date: IsoDate | null;
  notes: string | null;
  lines?: InvoiceLine[];
  allocations?: Array<{ id: Id; payment_id: Id; amount: Money; created_at: Timestamp | null }>;
  refunds?: Array<{ id: Id; refund_number: string; payment_id: Id; amount: Money; reason: string; created_at: Timestamp | null }>;
  voided_at: Timestamp | null;
  void_reason: string | null;
  created_at: Timestamp | null;
}

export interface Payment {
  id: Id;
  receipt_number: string;
  student_id: Id;
  student?: StudentRef;
  amount: Money;
  method: PaymentMethod;
  reference: string | null;
  notes: string | null;
  paid_on: IsoDate;
  allocated_amount?: Money;
  refunded_amount?: Money;
  unallocated_amount?: Money;
  allocations?: Array<{ id: Id; invoice_id: Id; invoice_number: string | null; amount: Money }>;
  refunds?: Array<{ id: Id; refund_number: string; invoice_id: Id | null; amount: Money; reason: string }>;
  created_at: Timestamp | null;
}

export type LedgerEntryType = 'invoice' | 'invoice_void' | 'payment' | 'refund';

export interface LedgerEntry {
  id: Id;
  entry_type: LedgerEntryType;
  direction: 'debit' | 'credit';
  amount: Money;
  running_balance: Money;
  invoice_id: Id | null;
  payment_id: Id | null;
  refund_id: Id | null;
  description: string;
  created_at: Timestamp | null;
}

export interface AccountSummary {
  invoiced: Money;
  paid: Money;
  refunded: Money;
  balance: Money;
  unallocated_credit: Money;
}

export interface OwnFinance {
  summary: AccountSummary | null;
  invoices: Invoice[];
  payments: Payment[];
}
