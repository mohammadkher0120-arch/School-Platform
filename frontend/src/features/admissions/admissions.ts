import { api, type Envelope } from '../../lib/api/client';
import type { StatusTone } from '../../components/ui/Display';

/** docs/api/03 — admission applications (string ids; family S; ids in bodies are decimal strings). */

export type AdmissionStatus = 'submitted' | 'under_review' | 'accepted' | 'rejected' | 'withdrawn' | 'enrolled';

export interface AdmissionSummary {
  id: string;
  application_number: string;
  academic_year_id: string;
  grade_level_id: string;
  student_name_ar: string;
  student_name_en: string | null;
  guardian_name_ar: string;
  status: AdmissionStatus | string;
}

export interface AdmissionDetail extends AdmissionSummary {
  gender: 'male' | 'female' | null;
  birth_date: string | null;
  birth_place: string | null;
  nationality: string | null;
  student_national_id: string | null;
  guardian_name_en: string | null;
  guardian_national_id: string | null;
  guardian_phone: string | null;
  guardian_email: string | null;
  relationship_type: string | null;
  decision_notes: string | null;
  decided_at: string | null;
  student_id: string | null;
  enrollment_id: string | null;
}

export interface AdmissionDocument {
  id: string;
  document_type: string;
  original_name: string;
  mime_type: string;
  size_bytes: number;
}

export const ADMISSION_STATUS: Record<AdmissionStatus, { label: string; tone: StatusTone }> = {
  submitted: { label: 'مقدّم', tone: 'neutral' },
  under_review: { label: 'قيد المراجعة', tone: 'warning' },
  accepted: { label: 'مقبول', tone: 'success' },
  enrolled: { label: 'مسجّل', tone: 'success' },
  rejected: { label: 'مرفوض', tone: 'error' },
  withdrawn: { label: 'مسحوب', tone: 'neutral' },
};

export function admissionStatus(status: string) {
  return ADMISSION_STATUS[status as AdmissionStatus] ?? { label: 'غير معروف', tone: 'neutral' as StatusTone };
}

export const DOCUMENT_TYPES: Record<string, string> = {
  birth_certificate: 'شهادة الميلاد',
  national_id: 'الهوية الشخصية',
  previous_report: 'الشهادة الدراسية السابقة',
  photo: 'صورة شخصية',
  medical: 'تقرير طبي',
  other: 'مستند آخر',
};

/** "1.2 MB", "860 KB" — Western digits. */
export function formatBytes(bytes: number): string {
  if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
  if (bytes >= 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${bytes} B`;
}

const base = '/api/academic/admissions';
const id = (value: string) => encodeURIComponent(value);

export const admissionsApi = {
  show: (applicationId: string, signal?: AbortSignal) => api.get<Envelope<AdmissionDetail>>(`${base}/${id(applicationId)}`, undefined, signal).then((r) => r.data),
  setStatus: (applicationId: string, payload: Record<string, unknown>) => api.post<Envelope<AdmissionDetail>>(`${base}/${id(applicationId)}/status`, payload).then((r) => r.data),
  convert: (applicationId: string, payload: Record<string, unknown>) => api.post<Envelope<AdmissionDetail>>(`${base}/${id(applicationId)}/convert`, payload).then((r) => r.data),
  documents: (applicationId: string, signal?: AbortSignal) => api.get<{ data: AdmissionDocument[] }>(`${base}/${id(applicationId)}/documents`, undefined, signal).then((r) => r.data),
  upload: (applicationId: string, form: FormData) => api.upload<Envelope<AdmissionDocument>>(`${base}/${id(applicationId)}/documents`, form).then((r) => r.data),
  documentPath: (applicationId: string, documentId: string) => `${base}/${id(applicationId)}/documents/${id(documentId)}`,
  deleteDocument: (applicationId: string, documentId: string) => api.delete(`${base}/${id(applicationId)}/documents/${id(documentId)}`),
};
