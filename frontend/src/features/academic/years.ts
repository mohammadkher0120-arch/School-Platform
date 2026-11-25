import { api, type Envelope, type Page } from '../../lib/api/client';
import type { AcademicTerm, AcademicYear } from '../../lib/api/types';
import type { FieldSpec } from '../../components/forms/entityForm';

/** docs/api/02 — years and terms (integer ids, family L writes). */

export const YEAR_FIELDS: FieldSpec[] = [
  { name: 'name', label: 'اسم السنة الدراسية', required: true, dir: 'ltr', maxLength: 100, placeholder: '2027/2028', wide: true },
  { name: 'start_date', label: 'تاريخ البداية', kind: 'date', required: true },
  { name: 'end_date', label: 'تاريخ النهاية', kind: 'date', required: true, hint: 'يجب أن يكون بعد تاريخ البداية.' },
];

export const TERM_FIELDS: FieldSpec[] = [
  { name: 'name_ar', label: 'اسم الفصل الدراسي', required: true, maxLength: 100, placeholder: 'الفصل الدراسي الأول' },
  { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 100 },
  { name: 'term_order', label: 'الترتيب', kind: 'integer', required: true, hint: 'رقم الفصل داخل السنة (1، 2…).' },
  { name: 'start_date', label: 'تاريخ البداية', kind: 'date', required: true },
  { name: 'end_date', label: 'تاريخ النهاية', kind: 'date', required: true },
];

export async function fetchAllYears(signal?: AbortSignal): Promise<AcademicYear[]> {
  const rows: AcademicYear[] = [];
  let after: string | null = null;
  do {
    const page: Page<AcademicYear> = await api.get<Page<AcademicYear>>('/api/academic/years', { after_id: after ?? undefined }, signal);
    rows.push(...page.data);
    after = page.meta.next_after_id;
  } while (after);
  return rows;
}

export function fetchTerms(yearId: number, signal?: AbortSignal) {
  return api.get<Page<AcademicTerm>>(`/api/academic/years/${yearId}/terms`, undefined, signal).then((page) => page.data);
}

export const yearsApi = {
  create: (payload: Record<string, unknown>) => api.post<Envelope<AcademicYear>>('/api/academic/years', payload).then((r) => r.data),
  update: (id: number, payload: Record<string, unknown>) => api.patch<Envelope<AcademicYear>>(`/api/academic/years/${id}`, payload).then((r) => r.data),
  makeCurrent: (id: number) => api.put<Envelope<AcademicYear>>(`/api/academic/years/${id}/current`).then((r) => r.data),
  setLocked: (id: number, locked: boolean) => api.put<Envelope<AcademicYear>>(`/api/academic/years/${id}/lock`, { is_locked: locked }).then((r) => r.data),
};

export const termsApi = {
  create: (yearId: number, payload: Record<string, unknown>) => api.post<Envelope<AcademicTerm>>(`/api/academic/years/${yearId}/terms`, payload).then((r) => r.data),
  update: (yearId: number, id: number, payload: Record<string, unknown>) =>
    api.patch<Envelope<AcademicTerm>>(`/api/academic/years/${yearId}/terms/${id}`, payload).then((r) => r.data),
  makeCurrent: (yearId: number, id: number) => api.put<Envelope<AcademicTerm>>(`/api/academic/years/${yearId}/terms/${id}/current`).then((r) => r.data),
  setLocked: (yearId: number, id: number, locked: boolean) =>
    api.put<Envelope<AcademicTerm>>(`/api/academic/years/${yearId}/terms/${id}/lock`, { is_locked: locked }).then((r) => r.data),
};
