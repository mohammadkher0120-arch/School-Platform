import type { Exam } from '../../lib/api/types';
import type { StatusTone } from '../../components/ui/Display';
import { formatScore } from '../../lib/arabicCount';

/** Where an exam stands for a student, in words and a chip tone. */
export function studentExamState(exam: Exam, now: Date = new Date()): { label: string; tone: StatusTone } {
  if (exam.mode === 'offline') {
    if (exam.my_mark) return exam.my_mark.is_absent ? { label: 'غائب', tone: 'error' } : { label: 'النتيجة منشورة', tone: 'success' };
    return { label: exam.results_published ? 'لا توجد درجة' : 'حضوري', tone: 'neutral' };
  }
  const attempt = exam.my_attempt;
  if (attempt?.status === 'graded' && attempt.score !== null) return { label: 'النتيجة منشورة', tone: 'success' };
  if (attempt && attempt.status !== 'in_progress') return { label: 'سُلّم — بانتظار النتيجة', tone: 'neutral' };
  if (attempt?.status === 'in_progress') return { label: 'قيد الحل', tone: 'warning' };
  if (exam.is_open) return { label: 'متاح الآن', tone: 'warning' };
  if (exam.opens_at && new Date(exam.opens_at) > now) return { label: 'لم يبدأ بعد', tone: 'neutral' };
  return { label: 'فاتك', tone: 'error' };
}

/** The student's published score, «12.50 / 20.00», or null. */
export function studentScore(exam: Exam): string | null {
  if (exam.mode === 'offline') return exam.my_mark && !exam.my_mark.is_absent && exam.my_mark.score !== null ? formatScore(exam.my_mark.score, exam.max_score) : null;
  return exam.my_attempt?.score ? formatScore(exam.my_attempt.score, exam.max_score) : null;
}

/** The label of the student's action on an online exam, or null when there is nothing to open. */
export function studentExamAction(exam: Exam): string | null {
  if (exam.mode !== 'online') return null;
  const attempt = exam.my_attempt;
  if (attempt?.status === 'in_progress') return 'تابع الامتحان';
  if (attempt) return 'عرض إجاباتي';
  return exam.is_open ? 'ابدأ الامتحان' : 'التفاصيل';
}
