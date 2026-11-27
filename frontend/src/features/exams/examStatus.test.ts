import type { Exam } from '../../lib/api/types';
import { studentExamAction, studentExamState, studentScore } from './examStatus';

const base: Exam = {
  id: 1, group_id: 1, title: 'Unit 1', mode: 'online', exam_date: '2026-12-01', max_score: '10.00', instructions: null,
  opens_at: '2026-12-01T10:00:00Z', closes_at: '2026-12-02T10:00:00Z', duration_minutes: 30, shuffle_questions: false, shuffle_options: false, is_open: false,
  results_published: false, results_published_at: null, my_mark: null, my_attempt: null, created_at: null,
};
const attempt = { id: 5, started_at: '2026-12-01T10:05:00Z', deadline_at: '2026-12-01T10:35:00Z', submitted_at: null, score: null, graded_at: null };

describe('student exam status', () => {
  it('follows an online exam from upcoming to published', () => {
    const before = new Date('2026-12-01T09:00:00Z');
    expect(studentExamState(base, before)).toEqual({ label: 'لم يبدأ بعد', tone: 'neutral' });
    expect(studentExamAction(base)).toBe('التفاصيل');
    expect(studentExamState({ ...base, is_open: true })).toEqual({ label: 'متاح الآن', tone: 'warning' });
    expect(studentExamAction({ ...base, is_open: true })).toBe('ابدأ الامتحان');

    const running = { ...base, is_open: true, my_attempt: { ...attempt, status: 'in_progress' as const } };
    expect(studentExamState(running).label).toBe('قيد الحل');
    expect(studentExamAction(running)).toBe('تابع الامتحان');

    const handedIn = { ...base, my_attempt: { ...attempt, status: 'graded' as const, submitted_at: '2026-12-01T10:30:00Z' } };
    expect(studentExamState(handedIn).label).toBe('سُلّم — بانتظار النتيجة');
    expect(studentScore(handedIn)).toBeNull();

    const published = { ...handedIn, results_published: true, my_attempt: { ...handedIn.my_attempt, score: '7.50' } };
    expect(studentExamState(published)).toEqual({ label: 'النتيجة منشورة', tone: 'success' });
    expect(studentScore(published)).toBe('7.5 / 10');
    expect(studentExamAction(published)).toBe('عرض إجاباتي');
  });

  it('reports a missed online exam and an offline mark', () => {
    expect(studentExamState(base, new Date('2026-12-03T00:00:00Z'))).toEqual({ label: 'فاتك', tone: 'error' });
    const offline: Exam = { ...base, mode: 'offline', opens_at: null, closes_at: null, duration_minutes: null };
    expect(studentExamAction(offline)).toBeNull();
    expect(studentExamState(offline).label).toBe('حضوري');
    const marked = { ...offline, results_published: true, my_mark: { id: 1, exam_id: 1, student_id: 1, score: '18.00', is_absent: false, note: null, updated_at: null } };
    expect(studentScore(marked)).toBe('18 / 10');
    expect(studentExamState({ ...marked, my_mark: { ...marked.my_mark, score: null, is_absent: true } })).toEqual({ label: 'غائب', tone: 'error' });
  });
});
