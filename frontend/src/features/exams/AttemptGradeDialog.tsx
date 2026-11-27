import { useEffect, useState } from 'react';
import { CircleAlert, RotateCw, Save } from 'lucide-react';
import { attemptsApi } from '../../lib/api/learning';
import { describeLoadError, nestedFieldErrors } from '../../lib/api/messages';
import type { ExamAttempt } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { ATTEMPT_STATUS } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { useSubmission } from '../../components/forms/useSubmission';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, EmptyState, Skeleton, StatusChip } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { sumMoney } from '../finance/money';
import { AnswerReview } from './AnswerReview';
import styles from './Exams.module.css';
import { formatPoints } from '../../lib/arabicCount';

const POINTS = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;

interface AttemptGradeDialogProps {
  attemptId: number | null;
  studentName: string;
  onClose: () => void;
  onSaved: (attempt: ExamAttempt) => void;
}

/**
 * Reads a handed-in attempt (answers, uploaded sheets) and grades it: points per question, prefilled with the automatic
 * score of choice questions, or one score for an exam paper without questions.
 */
export function AttemptGradeDialog({ attemptId, studentName, onClose, onSaved }: AttemptGradeDialogProps) {
  return (
    <Dialog open={attemptId !== null} title={`امتحان ${studentName}`} size="wide" onClose={onClose}>
      {attemptId !== null ? <GradeBody attemptId={attemptId} onClose={onClose} onSaved={onSaved} /> : null}
    </Dialog>
  );
}

function GradeBody({ attemptId, onClose, onSaved }: { attemptId: number; onClose: () => void; onSaved: (attempt: ExamAttempt) => void }) {
  const toast = useToast();
  const attempt = useResource((signal) => attemptsApi.show(attemptId, signal), `attempt-${attemptId}`);
  const saving = useSubmission(['score', 'feedback']);
  const [points, setPoints] = useState<Record<number, string>>({});
  const [notes, setNotes] = useState<Record<number, string>>({});
  const [score, setScore] = useState('');
  const [feedback, setFeedback] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const data = attempt.data;

  useEffect(() => {
    if (!data) return;
    setPoints(Object.fromEntries(data.questions.map((question) => [question.id, question.answer.points ?? ''])));
    setNotes(Object.fromEntries(data.questions.map((question) => [question.id, question.answer.feedback ?? ''])));
    setScore(data.score ?? '');
    setFeedback(data.feedback ?? '');
  }, [data]);

  if (attempt.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الامتحان" description={describeLoadError(attempt.error)} action={<Button variant="secondary" icon={RotateCw} onClick={attempt.reload}>إعادة المحاولة</Button>} />;
  }
  if (!data) {
    return (
      <div className={page.stack} aria-hidden="true">
        <Skeleton width="50%" height={20} />
        <Skeleton width="90%" height={80} />
      </div>
    );
  }

  const paperOnly = data.questions.length === 0;
  const canGrade = data.status !== 'in_progress';
  const total = sumMoney(data.questions.map((question) => points[question.id] ?? ''));

  const save = async () => {
    const found: Record<string, string> = {};
    if (paperOnly) {
      if (!POINTS.test(score)) found.score = 'أدخل الدرجة بمنزلتين عشريتين على الأكثر.';
      else if (Number(score) > Number(data.exam.max_score)) found.score = `الدرجة لا تتجاوز ${data.exam.max_score}.`;
    } else {
      data.questions.forEach((question, index) => {
        const value = points[question.id] ?? '';
        if (!POINTS.test(value)) found[`answers.${index}.points`] = 'أدخل درجة هذا السؤال.';
        else if (Number(value) > Number(question.points)) found[`answers.${index}.points`] = `لا تتجاوز ${formatPoints(question.points)}.`;
      });
    }
    setErrors(found);
    if (Object.keys(found).length > 0) {
      saving.setFormError('أكمل درجات كل الأسئلة قبل الحفظ.');
      return;
    }
    const body = paperOnly
      ? { score, feedback: feedback.trim() || null }
      : {
          answers: data.questions.map((question) => ({ question_id: question.id, points: points[question.id] ?? '0', feedback: (notes[question.id] ?? '').trim() || null })),
          feedback: feedback.trim() || null,
        };
    const saved = await saving.run(
      () => attemptsApi.grade(data.id, body),
      (error) => {
        const nested = nestedFieldErrors(error, 'answers.');
        if (Object.keys(nested).length === 0) return false;
        setErrors(nested);
        return true;
      },
    );
    if (saved) {
      toast.show('success', saved.exam.results_published ? 'حُفظ التصحيح وأُبلغ الطالب.' : 'حُفظ التصحيح. يراه الطالب عند نشر النتائج.');
      onSaved(saved);
      onClose();
    }
  };

  return (
    <div className={page.stack}>
      <div className={page.sectionHeader}>
        <span className={page.actionsRow}>
          <StatusChip tone={ATTEMPT_STATUS[data.status].tone} label={ATTEMPT_STATUS[data.status].label} />
          {data.submitted_at ? (
            <span className={page.muted}>
              سُلّم في <bdi dir="ltr">{formatDateTime(data.submitted_at)}</bdi>
            </span>
          ) : null}
        </span>
        {data.auto_score !== null && !paperOnly ? (
          <span className={page.muted}>
            التصحيح الآلي: <bdi dir="ltr">{data.auto_score}</bdi>
          </span>
        ) : null}
      </div>
      {!canGrade ? <Alert tone="info">ما زال الطالب يحل الامتحان. يمكن التصحيح بعد التسليم أو انتهاء الوقت.</Alert> : null}
      {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
      {data.attachments.length > 0 ? (
        <section className={page.stack} aria-labelledby="attempt-sheets">
          <h3 id="attempt-sheets" className={page.sectionTitle}>
            أوراق الإجابة المرفوعة
          </h3>
          <AttachmentList label="أوراق الإجابة" files={data.attachments} />
        </section>
      ) : null}
      {data.questions.map((question, index) => (
        <div key={question.id} className={styles.questionCard}>
          <AnswerReview question={{ ...question, answer: { ...question.answer, points: null, feedback: null } }} index={index} />
          <div className={styles.gradeRow}>
            <FormField label={`الدرجة من ${formatPoints(question.points)}`} required error={errors[`answers.${index}.points`]}>
              {(control) => (
                <TextInput
                  {...control}
                  inputMode="decimal"
                  dir="ltr"
                  value={points[question.id] ?? ''}
                  disabled={!canGrade}
                  onChange={(event) => setPoints((current) => ({ ...current, [question.id]: event.target.value }))}
                />
              )}
            </FormField>
            <FormField label="ملاحظة على السؤال">
              {(control) => (
                <TextInput {...control} value={notes[question.id] ?? ''} maxLength={5000} disabled={!canGrade} onChange={(event) => setNotes((current) => ({ ...current, [question.id]: event.target.value }))} />
              )}
            </FormField>
          </div>
        </div>
      ))}
      {paperOnly ? (
        <FormField label={`الدرجة من ${formatPoints(data.exam.max_score)}`} required error={errors.score || saving.fieldErrors.score}>
          {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={score} disabled={!canGrade} onChange={(event) => setScore(event.target.value)} />}
        </FormField>
      ) : (
        <p>
          المجموع: <bdi dir="ltr">{`${formatPoints(total)} / ${formatPoints(data.exam.max_score)}`}</bdi>
        </p>
      )}
      <FormField label="ملاحظات عامة للطالب" error={saving.fieldErrors.feedback}>
        {(control) => <Textarea {...control} rows={3} maxLength={5000} value={feedback} disabled={!canGrade} onChange={(event) => setFeedback(event.target.value)} />}
      </FormField>
      <div className={page.actionsRow}>
        <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
          إغلاق
        </Button>
        <Button icon={Save} onClick={() => void save()} loading={saving.saving} disabled={!canGrade}>
          احفظ التصحيح
        </Button>
      </div>
    </div>
  );
}
