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
  /** The institute's clock (IANA zone): every time is shown and entered in it. */
  time_zone: string;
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

export type NotificationType =
  | 'material_published'
  | 'homework_assigned'
  | 'homework_submitted'
  | 'homework_graded'
  | 'attendance_absent'
  | 'exam_scheduled'
  | 'exam_submitted'
  | 'exam_graded'
  | 'invoice_issued'
  | 'announcement'
  | 'enrollment_created'
  | 'course_completed';

/** Deep-link ids carried by a notification, depending on its type. */
export interface NotificationLinks {
  group_id?: Id;
  material_id?: Id;
  assignment_id?: Id;
  submission_id?: Id;
  session_id?: Id;
  exam_id?: Id;
  attempt_id?: Id;
  invoice_id?: Id;
  announcement_id?: Id;
  enrollment_id?: Id;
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
  attempts_to_grade: number;
  unread_notifications: number;
}

export interface StudentMetrics {
  active_groups: number;
  groups_meeting_today: MeetingToday[];
  homework_due: number;
  exams_open: number;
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

/** A stored file of a homework, a submission, an exam paper or an exam attempt. */
export interface Attachment {
  id: Id;
  name: string;
  mime_type: string;
  size: number;
  download_path: string;
  created_at: Timestamp;
}

export interface HomeworkSubmission {
  id: Id;
  assignment_id: Id;
  student_id: Id;
  student?: StudentRef;
  assignment?: { id: Id; title: string; due_at: Timestamp; max_score: Money | null; results_published: boolean; group: { id: Id; name: string } | null };
  body: string | null;
  attachments?: Attachment[];
  submitted_at: Timestamp;
  is_late: boolean;
  /** Graded: the student can no longer change it (the grade may still be unpublished). */
  is_locked: boolean;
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
  attachments?: Attachment[];
  due_at: Timestamp;
  max_score: Money | null;
  allow_late: boolean;
  is_open: boolean;
  /** Grades stay hidden from students until the teacher publishes them. */
  results_published: boolean;
  results_published_at: Timestamp | null;
  submissions_count?: number;
  graded_count?: number;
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

export type ExamMode = 'offline' | 'online';

export interface Exam {
  id: Id;
  group_id: Id;
  group?: { id: Id; name: string };
  title: string;
  mode: ExamMode;
  exam_date: IsoDate;
  max_score: Money;
  instructions: string | null;
  opens_at: Timestamp | null;
  closes_at: Timestamp | null;
  duration_minutes: number | null;
  shuffle_questions: boolean;
  shuffle_options: boolean;
  is_open: boolean;
  results_published: boolean;
  results_published_at: Timestamp | null;
  /** The exam paper; for a student, empty until the exam opens. */
  attachments?: Attachment[];
  questions_count?: number;
  marks_count?: number;
  attempts_count?: number;
  graded_attempts_count?: number;
  /** Students: their mark (offline), once published. */
  my_mark?: ExamMark | null;
  /** Students: their attempt (online). */
  my_attempt?: AttemptSummary | null;
  created_at: Timestamp | null;
}

export type QuestionKind = 'single' | 'multiple' | 'text';

export interface QuestionOption {
  id: Id;
  body: string;
  /** null for a student until results are published. */
  is_correct: boolean | null;
}

/** A question as its teacher edits it (GET/PUT /api/exams/{exam}/questions). */
export interface ExamQuestion {
  id: Id;
  position: number;
  kind: QuestionKind;
  body: string;
  points: Money;
  options: Array<{ id: Id; body: string; is_correct: boolean }>;
}

/** A reusable question of a course's bank (docs/api/04). */
export interface BankQuestion {
  id: Id;
  course: { id: Id; code: string; name: string };
  kind: QuestionKind;
  body: string;
  points: Money;
  options: Array<{ body: string; is_correct: boolean }>;
  created_by: { id: Id; name: string };
  /** The author and the administration may change it. */
  can_edit: boolean;
  created_at: Timestamp | null;
}

export type AttemptStatus = 'in_progress' | 'submitted' | 'graded';

export interface AttemptSummary {
  id: Id;
  status: AttemptStatus;
  started_at: Timestamp;
  deadline_at: Timestamp;
  submitted_at: Timestamp | null;
  score: Money | null;
  graded_at: Timestamp | null;
}

export interface AttemptQuestion {
  id: Id;
  position: number;
  kind: QuestionKind;
  body: string;
  points: Money;
  options: QuestionOption[];
  answer: { option_ids: Id[]; text: string | null; points: Money | null; feedback: string | null; is_correct: boolean | null };
}

export interface ExamAttempt extends AttemptSummary {
  exam_id: Id;
  student: StudentRef;
  server_time: Timestamp;
  remaining_seconds: number;
  auto_score: Money | null;
  feedback: string | null;
  graded_by: { id: Id; name: string } | null;
  exam: {
    id: Id;
    title: string;
    instructions: string | null;
    max_score: Money;
    duration_minutes: number | null;
    closes_at: Timestamp | null;
    results_published: boolean;
    attachments: Attachment[];
  };
  questions: AttemptQuestion[];
  attachments: Attachment[];
}

export interface AttemptRosterLine {
  student: StudentRef;
  attempt: AttemptSummary | null;
}

/** A handed-in attempt in the teacher's grading queue. */
export interface PendingAttempt extends AttemptSummary {
  student: StudentRef;
  exam: { id: Id; title: string; max_score: Money; group: { id: Id; name: string } };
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

/* ---------------------------------------------------------------- announcements (docs/api/01) */

export interface Announcement {
  id: Id;
  title: string;
  body: string;
  is_pinned: boolean;
  /** null: the whole institute. */
  group: { id: Id; name: string } | null;
  author: { id: Id; name: string };
  can_manage: boolean;
  created_at: Timestamp | null;
  updated_at: Timestamp | null;
}

/* ---------------------------------------------------------------- timetable (docs/api/01) */

export interface TimetableGroup {
  id: Id;
  name: string;
  course_name: string;
}

export interface Timetable {
  from: IsoDate;
  to: IsoDate;
  days: Array<{ date: IsoDate; weekday: Weekday; is_today: boolean }>;
  meetings: Array<{ date: IsoDate; start_time: string; end_time: string; room_name: string | null; teacher_name: string; group: TimetableGroup }>;
  exams: Array<{ id: Id; title: string; mode: ExamMode; date: IsoDate; exam_date: IsoDate; opens_at: Timestamp | null; closes_at: Timestamp | null; duration_minutes: number | null; group: TimetableGroup }>;
  homework: Array<{ id: Id; title: string; date: IsoDate; due_at: Timestamp; group: TimetableGroup }>;
}

/* ---------------------------------------------------------------- reports (docs/api/02) */

export interface AttendanceTotals {
  present: number;
  late: number;
  absent: number;
  excused: number;
  sessions: number;
  /** Present and late over all sessions, one decimal; null without sessions. */
  rate: number | null;
}

export interface TranscriptGroup {
  enrollment_id: Id;
  enrollment_status: EnrollmentStatus;
  enrolled_at: IsoDate;
  group: { id: Id; name: string; start_date: IsoDate; end_date: IsoDate };
  course: { name: string; code: string };
  teacher_name: string;
  homework: Array<{ id: Id; title: string; max_score: Money | null; score: Money | null; state: 'graded' | 'submitted' | 'not_submitted' }>;
  exams: Array<{ id: Id; title: string; mode: ExamMode; date: IsoDate; max_score: Money; score: Money | null; is_absent: boolean }>;
  attendance: AttendanceTotals;
  percentage: number | null;
}

export interface Transcript {
  student: { id: Id; student_number: string; full_name: string; status: StudentStatus };
  generated_at: Timestamp;
  overall_percentage: number | null;
  groups: TranscriptGroup[];
}

export interface Certificate {
  certificate_number: string;
  student: { id: Id; student_number: string; full_name: string };
  course: { name: string; code: string; duration_hours: number | null };
  group: { id: Id; name: string };
  teacher_name: string;
  started_on: IsoDate;
  completed_on: IsoDate;
  percentage: number | null;
  attendance: AttendanceTotals;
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
