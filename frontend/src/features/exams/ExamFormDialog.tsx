import { useEffect, useState, type FormEvent } from 'react';
import { examsApi } from '../../lib/api/learning';
import { MESSAGES } from '../../lib/api/messages';
import type { Exam, ExamMode } from '../../lib/api/types';
import { isoToLocalInput, localInputToIso, todayIso } from '../../lib/format';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';

const SCORE = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;
const FIELDS = ['title', 'max_score', 'exam_date', 'opens_at', 'closes_at', 'duration_minutes', 'instructions'] as const;

interface ExamFormDialogProps {
  open: boolean;
  groupId: number;
  exam: Exam | null;
  onClose: () => void;
  onSaved: (exam: Exam) => void;
}

/**
 * Create or edit an exam. Offline: a date and a maximum (marks are recorded afterwards). Online: the window in which
 * students may start, the duration of each attempt and instructions; questions and the exam paper are added after.
 */
export function ExamFormDialog({ open, groupId, exam, onClose, onSaved }: ExamFormDialogProps) {
  const toast = useToast();
  const submission = useSubmission(FIELDS);
  const [mode, setMode] = useState<ExamMode>('online');
  const [title, setTitle] = useState('');
  const [maxScore, setMaxScore] = useState('');
  const [examDate, setExamDate] = useState('');
  const [opensAt, setOpensAt] = useState('');
  const [closesAt, setClosesAt] = useState('');
  const [duration, setDuration] = useState('60');
  const [instructions, setInstructions] = useState('');
  const [shuffleQuestions, setShuffleQuestions] = useState(false);
  const [shuffleOptions, setShuffleOptions] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = submission;
  const fromQuestions = exam?.mode === 'online' && (exam.questions_count ?? 0) > 0;

  useEffect(() => {
    if (!open) return;
    setMode(exam?.mode ?? 'online');
    setTitle(exam?.title ?? '');
    setMaxScore(exam?.max_score ?? '');
    setExamDate(exam?.exam_date ?? todayIso());
    setOpensAt(isoToLocalInput(exam?.opens_at));
    setClosesAt(isoToLocalInput(exam?.closes_at));
    setDuration(exam?.duration_minutes ? String(exam.duration_minutes) : '60');
    setInstructions(exam?.instructions ?? '');
    setShuffleQuestions(exam?.shuffle_questions ?? false);
    setShuffleOptions(exam?.shuffle_options ?? false);
    setErrors({});
    reset();
  }, [open, exam, reset]);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    const problems: Record<string, string> = {};
    if (!title.trim()) problems.title = MESSAGES.required;
    if (!fromQuestions && (!SCORE.test(maxScore) || Number(maxScore) <= 0)) problems.max_score = 'أدخل درجة أكبر من صفر بمنزلتين عشريتين على الأكثر.';
    const opens = localInputToIso(opensAt);
    const closes = localInputToIso(closesAt);
    if (mode === 'offline' && !examDate) problems.exam_date = 'حدّد تاريخ الامتحان.';
    if (mode === 'online') {
      if (!opens) problems.opens_at = 'حدّد موعد البدء.';
      if (!closes) problems.closes_at = 'حدّد موعد الإغلاق.';
      else if (opens && new Date(closes) <= new Date(opens)) problems.closes_at = 'يجب أن يكون الإغلاق بعد البدء.';
      if (!/^\d{1,3}$/.test(duration) || Number(duration) < 1 || Number(duration) > 600) problems.duration_minutes = 'أدخل مدة من 1 إلى 600 دقيقة.';
    }
    setErrors(problems);
    if (Object.keys(problems).length > 0) return;

    const body: Record<string, unknown> =
      mode === 'offline'
        ? { title: title.trim(), max_score: maxScore, exam_date: examDate }
        : { title: title.trim(), ...(fromQuestions ? {} : { max_score: maxScore }), opens_at: opens, closes_at: closes, duration_minutes: Number(duration), instructions: instructions.trim() || null, shuffle_questions: shuffleQuestions, shuffle_options: shuffleOptions };
    if (exam) {
      // Send only what changed, so a running exam can still be extended without touching its start or duration.
      const changed = Object.fromEntries(Object.entries(body).filter(([key, value]) => {
        const current = (exam as unknown as Record<string, unknown>)[key];
        if (key === 'opens_at' || key === 'closes_at') {
          const minute = (moment: unknown) => Math.floor(new Date(String(moment)).getTime() / 60000);
          return value !== null && current !== null && minute(value) !== minute(current);
        }
        if (key === 'max_score') return Number(value) !== Number(current);
        return value !== current;
      }));
      if (Object.keys(changed).length === 0) {
        onClose();
        return;
      }
      const saved = await submission.run(() => examsApi.update(exam.id, changed));
      if (saved) {
        toast.show('success', 'حُفظ الامتحان.');
        onSaved(saved);
      }
      return;
    }
    const saved = await submission.run(() => examsApi.create(groupId, { mode, ...body }));
    if (saved) {
      toast.show('success', mode === 'online' ? 'أُنشئ الامتحان وأُبلغ الطلاب بموعده. أضف الأسئلة أو ورقة الامتحان.' : 'أُضيف الامتحان.');
      onSaved(saved);
    }
  };

  const fieldError = (name: string) => errors[name] || submission.fieldErrors[name];

  return (
    <Dialog
      open={open}
      title={exam ? 'تعديل الامتحان' : 'امتحان جديد'}
      size="complex"
      busy={submission.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={submission.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="exam-form" loading={submission.saving}>
            {exam ? 'احفظ التغييرات' : 'أنشئ الامتحان'}
          </Button>
        </>
      }
    >
      <form id="exam-form" onSubmit={submit} noValidate className={page.stack}>
        {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
        {exam ? null : (
          <SegmentedControl
            label="نوع الامتحان"
            value={mode}
            onChange={(next) => {
              setMode(next);
              setErrors({});
            }}
            options={[
              { value: 'online', label: 'إلكتروني: يحلّه الطالب في المنصة' },
              { value: 'offline', label: 'حضوري: ترصد درجاته بعده' },
            ]}
            disabled={submission.saving}
          />
        )}
        <div className={page.formGrid}>
          <div className={page.wide}>
            <FormField label="عنوان الامتحان" required error={fieldError('title')}>
              {(control) => <TextInput {...control} value={title} maxLength={200} onChange={(event) => setTitle(event.target.value)} />}
            </FormField>
          </div>
          {mode === 'offline' ? (
            <FormField label="تاريخ الامتحان" required error={fieldError('exam_date')}>
              {(control) => <TextInput {...control} type="date" dir="ltr" value={examDate} onChange={(event) => setExamDate(event.target.value)} />}
            </FormField>
          ) : (
            <>
              <FormField label="يبدأ في" required hint="لا يستطيع الطالب البدء قبله." error={fieldError('opens_at')}>
                {(control) => <TextInput {...control} type="datetime-local" dir="ltr" value={opensAt} onChange={(event) => setOpensAt(event.target.value)} />}
              </FormField>
              <FormField label="يُغلق في" required hint="آخر لحظة يمكن فيها البدء أو التسليم." error={fieldError('closes_at')}>
                {(control) => <TextInput {...control} type="datetime-local" dir="ltr" value={closesAt} onChange={(event) => setClosesAt(event.target.value)} />}
              </FormField>
              <FormField label="المدة بالدقائق" required hint="مثل 60 لساعة. يُسلَّم الامتحان تلقائياً عند انتهائها." error={fieldError('duration_minutes')}>
                {(control) => <TextInput {...control} inputMode="numeric" dir="ltr" value={duration} onChange={(event) => setDuration(event.target.value)} />}
              </FormField>
            </>
          )}
          <FormField
            label="الدرجة القصوى"
            required={!fromQuestions}
            hint={mode === 'online' ? (fromQuestions ? 'تُحسب من مجموع درجات الأسئلة.' : 'تُستبدل بمجموع درجات الأسئلة عند إضافتها.') : 'مثل 20 أو 100.'}
            error={fieldError('max_score')}
          >
            {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={maxScore} disabled={fromQuestions} onChange={(event) => setMaxScore(event.target.value)} />}
          </FormField>
          {mode === 'online' ? (
            <div className={page.wide}>
              <div className={page.stack}>
                <Checkbox label="رتّب الأسئلة عشوائياً لكل طالب" checked={shuffleQuestions} onChange={(event) => setShuffleQuestions(event.target.checked)} />
                <Checkbox label="رتّب خيارات كل سؤال عشوائياً لكل طالب" checked={shuffleOptions} onChange={(event) => setShuffleOptions(event.target.checked)} />
              </div>
            </div>
          ) : null}
          {mode === 'online' ? (
            <div className={page.wide}>
              <FormField label="تعليمات للطلاب" error={fieldError('instructions')}>
                {(control) => <Textarea {...control} rows={3} maxLength={20000} value={instructions} onChange={(event) => setInstructions(event.target.value)} />}
              </FormField>
            </div>
          ) : null}
        </div>
      </form>
    </Dialog>
  );
}
