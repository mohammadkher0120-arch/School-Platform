import { api, type Envelope, type Page } from '../../lib/api/client';
import type { StatusTone } from '../../components/ui/Display';
import type { StudentDetail, StudentStatus, StudentSummary } from '../../lib/api/types';

export type ArchivedFilter = 'exclude' | 'only';

export interface StudentFilters {
  q: string;
  status: StudentStatus | 'all';
  archived: ArchivedFilter;
}

export function fetchStudents(filters: StudentFilters, afterId: string | null, signal?: AbortSignal) {
  return api.get<Page<StudentSummary>>(
    '/api/academic/students',
    {
      after_id: afterId ?? undefined,
      q: filters.q.trim() || undefined,
      status: filters.status === 'all' ? undefined : filters.status,
      archived: filters.archived === 'only' ? 'only' : undefined,
    },
    signal,
  );
}

export function fetchStudent(id: string, signal?: AbortSignal) {
  return api.get<Envelope<StudentDetail>>(`/api/academic/students/${encodeURIComponent(id)}`, undefined, signal).then((response) => response.data);
}

export const STUDENT_STATUS: Record<StudentStatus, { label: string; tone: StatusTone }> = {
  active: { label: 'نشط', tone: 'success' },
  suspended: { label: 'موقوف', tone: 'warning' },
  withdrawn: { label: 'منسحب', tone: 'neutral' },
  transferred_out: { label: 'منقول', tone: 'neutral' },
  graduated: { label: 'متخرج', tone: 'neutral' },
};

export function studentStatus(status: string): { label: string; tone: StatusTone } {
  return STUDENT_STATUS[status as StudentStatus] ?? { label: 'غير معروف', tone: 'neutral' };
}

export const GENDER_LABELS: Record<string, string> = { male: 'ذكر', female: 'أنثى' };

/** «الصف السابع — الشعبة أ» for the student's open enrollment in the current year, or null when unknown/not permitted. */
export async function fetchCurrentPlacement(
  studentId: string,
  currentYearId: number | null,
  can: (permission: string) => boolean,
  gradeName: (gradeId: string) => string | undefined,
  signal?: AbortSignal,
): Promise<string | null> {
  if (!currentYearId || !can('academic.enrollments.view')) return null;
  const page = await api.get<{ data: Array<{ class_section_id: string; grade_level_id: string; status: string }> }>(
    `/api/academic/years/${currentYearId}/enrollments`,
    { student_id: studentId },
    signal,
  );
  const open = page.data.find((item) => item.status === 'active' || item.status === 'suspended');
  if (!open) return null;
  const grade = gradeName(open.grade_level_id) ?? null;
  let section: string | null = null;
  if (can('academic.sections.view')) {
    const response = await api.get<{ data: { name_ar: string } }>(`/api/academic/years/${currentYearId}/sections/${open.class_section_id}`, undefined, signal).catch(() => null);
    section = response?.data.name_ar ?? null;
  }
  if (section && grade && section.includes(grade)) return section;
  return [grade, section].filter(Boolean).join(' — ') || null;
}
