import { useEffect, useState, type FormEvent } from 'react';
import { homeworkApi } from '../../lib/api/learning';
import type { HomeworkSubmission } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { useSubmission } from '../../components/forms/useSubmission';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';

const SCORE = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;

interface GradeDialogProps {
  open: boolean;
  submission: HomeworkSubmission | null;
  studentName: string;
  maxScore: string | null;
  /** Whether the results of this homework are already published (the student then sees the grade at once). */
  published?: boolean;
  onClose: () => void;
  onSaved: (submission: HomeworkSubmission) => void;
}

/** Reads the student's answer and files, then grades (or re-grades). A scored homework needs a score within its maximum. */
export function GradeDialog({ open, submission, studentName, maxScore, published = false, onClose, onSaved }: GradeDialogProps) {
  const toast = useToast();
  const saving = useSubmission(['score', 'feedback']);
  const [score, setScore] = useState('');
  const [feedback, setFeedback] = useState('');
  const [scoreError, setScoreError] = useState('');
  const { reset } = saving;

  useEffect(() => {
    if (!open) return;
    setScore(submission?.score ?? '');
    setFeedback(submission?.feedback ?? '');
    setScoreError('');
    reset();
  }, [open, submission, reset]);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!submission) return;
    if (maxScore !== null && !score) return setScoreError(`أدخل الدرجة من ${maxScore}.`);
    if (score && !SCORE.test(score)) return setScoreError('أدخل درجة صحيحة بمنزلتين عشريتين على الأكثر.');
    if (score && maxScore !== null && Number(score) > Number(maxScore)) return setScoreError(`الدرجة لا تتجاوز ${maxScore}.`);
    setScoreError('');
    const saved = await saving.run(() => homeworkApi.grade(submission.id, { score: score || null, feedback: feedback.trim() || null }));
    if (saved) {
      toast.show('success', published ? 'حُفظ التصحيح وأُبلغ الطالب.' : 'حُفظ التصحيح. يراه الطالب عند نشر النتائج.');
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={open}
      title={`تصحيح حل ${studentName}`}
      size="complex"
      busy={saving.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="grade-form" loading={saving.saving}>
            احفظ التصحيح
          </Button>
        </>
      }
    >
      <form id="grade-form" onSubmit={submit} noValidate className={page.stack}>
        {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
        {submission ? (
          <p className={page.muted}>
            سُلّم في <bdi dir="ltr">{formatDateTime(submission.submitted_at)}</bdi>
            {submission.is_late ? ' (متأخراً)' : ''}
          </p>
        ) : null}
        {submission?.body ? <p className={page.preserved}>{submission.body}</p> : null}
        <AttachmentList label={`ملفات حل ${studentName}`} files={submission?.attachments ?? []} />
        <FormField label={maxScore !== null ? `الدرجة من ${maxScore}` : 'الدرجة'} required={maxScore !== null} error={scoreError || saving.fieldErrors.score}>
          {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={score} onChange={(event) => setScore(event.target.value)} />}
        </FormField>
        <FormField label="ملاحظات للطالب" error={saving.fieldErrors.feedback}>
          {(control) => <Textarea {...control} rows={4} maxLength={5000} value={feedback} onChange={(event) => setFeedback(event.target.value)} />}
        </FormField>
      </form>
    </Dialog>
  );
}
