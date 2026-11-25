import { api, type Envelope } from '../../lib/api/client';
import type { FieldSpec } from '../../components/forms/entityForm';

/** docs/api/04 — teachers (string ids, family L writes). */

export interface TeacherSummary {
  id: string;
  employee_number: string;
  name_ar: string;
  name_en: string | null;
  is_active: boolean;
}

export interface TeacherDetail extends TeacherSummary {
  national_id: string | null;
  user_id: string | null;
  specialization: string | null;
  qualification: string | null;
  hire_date: string | null;
  gender: 'male' | 'female' | null;
  birth_date: string | null;
}

export interface TeacherAssignment {
  id: number;
  academic_year_id: number;
  grade_level_id: number;
  class_section_id: number;
  subject_id: number;
  teacher_id: number;
  academic_term_id: number | null;
  role_in_class: string;
  start_date: string;
  end_date: string | null;
  is_active: boolean;
}

export const GENDER_OPTIONS = [
  { value: '', label: 'غير محدد' },
  { value: 'male', label: 'ذكر' },
  { value: 'female', label: 'أنثى' },
];

export const TEACHER_FIELDS: FieldSpec[] = [
  { name: 'name_ar', label: 'اسم المعلم', required: true, maxLength: 255 },
  { name: 'employee_number', label: 'رقم المعلم', required: true, immutable: true, dir: 'ltr', maxLength: 50, placeholder: 'T-011' },
  { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 255 },
  { name: 'national_id', label: 'الرقم الوطني', dir: 'ltr', maxLength: 50 },
  { name: 'specialization', label: 'التخصص', maxLength: 150 },
  { name: 'qualification', label: 'المؤهل العلمي', maxLength: 150 },
  { name: 'hire_date', label: 'تاريخ التعيين', kind: 'date' },
  { name: 'birth_date', label: 'تاريخ الميلاد', kind: 'date' },
  { name: 'gender', label: 'الجنس', kind: 'select', options: GENDER_OPTIONS },
  { name: 'is_active', label: 'المعلم نشط', kind: 'boolean', editOnly: true },
];

export const ROLE_IN_CLASS: Record<string, string> = {
  lead: 'المعلم الرئيسي',
  co_teacher: 'معلم مشارك',
  assistant: 'معلم مساعد',
  substitute: 'معلم بديل',
};

export const teachersApi = {
  create: (payload: Record<string, unknown>) => api.post<Envelope<TeacherSummary>>('/api/academic/teachers', payload).then((r) => r.data),
  update: (id: string, payload: Record<string, unknown>) => api.patch<Envelope<TeacherSummary>>(`/api/academic/teachers/${encodeURIComponent(id)}`, payload).then((r) => r.data),
  show: (id: string, signal?: AbortSignal) => api.get<Envelope<TeacherDetail>>(`/api/academic/teachers/${encodeURIComponent(id)}`, undefined, signal).then((r) => r.data),
  linkUser: (id: string, userId: string) => api.put<Envelope<TeacherDetail>>(`/api/academic/teachers/${encodeURIComponent(id)}/user`, { user_id: userId }),
  unlinkUser: (id: string) => api.delete<Envelope<TeacherDetail>>(`/api/academic/teachers/${encodeURIComponent(id)}/user`),
};
