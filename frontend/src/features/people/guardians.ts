import { api, type Envelope } from '../../lib/api/client';
import type { FieldSpec } from '../../components/forms/entityForm';

/** docs/api/03 — guardians and guardian–student links (string ids; family L; ids in bodies are decimal strings). */

export interface GuardianSummary {
  id: string;
  name_ar: string;
  name_en: string | null;
  is_active: boolean;
}

export interface GuardianDetail extends GuardianSummary {
  primary_phone: string | null;
  secondary_phone: string | null;
  email: string | null;
  occupation: string | null;
  address: string | null;
  national_id: string | null;
  user_id: string | null;
}

export interface GuardianStudentLink {
  id: string;
  guardian_id: string;
  student_id: string;
  relationship_type: string;
  is_primary_contact: boolean;
  is_emergency_contact: boolean;
  has_custody: boolean;
  can_pickup: boolean;
  is_active: boolean;
}

export const RELATIONSHIPS: Record<string, string> = {
  father: 'الأب',
  mother: 'الأم',
  legal_guardian: 'الوصي القانوني',
  brother: 'الأخ',
  sister: 'الأخت',
  uncle: 'العم أو الخال',
  aunt: 'العمة أو الخالة',
  grandfather: 'الجد',
  grandmother: 'الجدة',
  other: 'أخرى',
};

export const RELATIONSHIP_OPTIONS = Object.entries(RELATIONSHIPS).map(([value, label]) => ({ value, label }));

export const GUARDIAN_FIELDS: FieldSpec[] = [
  { name: 'name_ar', label: 'اسم ولي الأمر', required: true, maxLength: 255 },
  { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 255 },
  { name: 'primary_phone', label: 'رقم الهاتف', dir: 'ltr', maxLength: 50, placeholder: '0790000000' },
  { name: 'secondary_phone', label: 'رقم هاتف إضافي', dir: 'ltr', maxLength: 50 },
  { name: 'email', label: 'البريد الإلكتروني', kind: 'email', maxLength: 255 },
  { name: 'national_id', label: 'الرقم الوطني', dir: 'ltr', maxLength: 50 },
  { name: 'occupation', label: 'المهنة', maxLength: 150 },
  { name: 'is_active', label: 'ولي الأمر نشط', kind: 'boolean', editOnly: true },
  { name: 'address', label: 'العنوان', kind: 'textarea', wide: true },
];

export const LINK_FIELDS: FieldSpec[] = [
  { name: 'relationship_type', label: 'صلة القرابة', kind: 'select', required: true, options: RELATIONSHIP_OPTIONS, wide: true },
  { name: 'is_primary_contact', label: 'ولي الأمر الأساسي', kind: 'boolean' },
  { name: 'is_emergency_contact', label: 'جهة اتصال للطوارئ', kind: 'boolean' },
  { name: 'has_custody', label: 'له الحضانة', kind: 'boolean' },
  { name: 'can_pickup', label: 'مصرّح له باستلام الطالب', kind: 'boolean' },
  { name: 'is_active', label: 'الربط فعّال', kind: 'boolean', editOnly: true },
];

const base = '/api/academic/guardians';
const id = (value: string) => encodeURIComponent(value);

export const guardiansApi = {
  create: (payload: Record<string, unknown>) => api.post<Envelope<GuardianSummary>>(base, payload).then((r) => r.data),
  update: (guardianId: string, payload: Record<string, unknown>) => api.patch<Envelope<GuardianSummary>>(`${base}/${id(guardianId)}`, payload).then((r) => r.data),
  show: (guardianId: string, signal?: AbortSignal) => api.get<Envelope<GuardianDetail>>(`${base}/${id(guardianId)}`, undefined, signal).then((r) => r.data),
  linkStudent: (guardianId: string, payload: Record<string, unknown>) => api.post<Envelope<GuardianStudentLink>>(`${base}/${id(guardianId)}/students`, payload).then((r) => r.data),
  updateLink: (guardianId: string, studentId: string, payload: Record<string, unknown>) =>
    api.patch<Envelope<GuardianStudentLink>>(`${base}/${id(guardianId)}/students/${id(studentId)}`, payload).then((r) => r.data),
  linkUser: (guardianId: string, userId: string) => api.put<Envelope<GuardianDetail>>(`${base}/${id(guardianId)}/user`, { user_id: userId }),
  unlinkUser: (guardianId: string) => api.delete<Envelope<GuardianDetail>>(`${base}/${id(guardianId)}/user`),
};
