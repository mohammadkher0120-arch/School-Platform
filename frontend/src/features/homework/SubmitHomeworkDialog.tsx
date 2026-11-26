import { useEffect, useState, type FormEvent } from 'react';
import { homeworkApi } from '../../lib/api/learning';
import type { HomeworkAssignment, HomeworkSubmission } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { UPLOAD_LIMITS } from '../../lib/uploads';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FileInput } from '../../components/ui/FileInput';
import { FormField } from '../../components/ui/FormField';
import { Textarea } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';

interface SubmitHomeworkDialogProps {
  open: boolean;
  assignment: HomeworkAssignment | null;
  onClose: () => void;
  onSaved: (submission: HomeworkSubmission) => void;
}

/**
 * A student hands in or replaces their work: text, a file, or both. Without a new file the earlier one is kept.
 */
export function SubmitHomeworkDialog({ open, assignment, onClose, onSaved }: SubmitHomeworkDialogProps) {
  const toast = useToast();
  const submission = useSubmission(['body', 'attachment']);
  const [body, setBody] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [fileError, setFileError] = useState('');
  const existing = assignment?.my_submission ?? null;
  const { reset } = submission;

  useEffect(() => {
    if (!open) return;
    setBody(existing?.body ?? '');
    setFile(null);
    setFileError('');
    reset();
  }, [open, existing, reset]);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!assignment) return;
    if (!body.trim() && !file && !existing?.download_path) {
      setFileError('اكتب حلّك أو أرفق ملفاً.');
      return;
    }
    const saved = await submission.run(() => homeworkApi.submit(assignment.id, body.trim() || null, file));
    if (saved) {
      toast.show('success', saved.is_late ? 'سُلّم الحل بعد الموعد وعُلّم متأخراً.' : 'سُلّم الحل.');
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={open}
      title={existing ? 'تعديل الحل' : 'تسليم الحل'}
      description={assignment ? `${assignment.title} — موعد التسليم ${formatDateTime(assignment.due_at)}` : undefined}
      size="complex"
      busy={submission.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={submission.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="submit-homework-form" loading={submission.saving}>
            {existing ? 'احفظ الحل' : 'سلّم الحل'}
          </Button>
        </>
      }
    >
      <form id="submit-homework-form" onSubmit={submit} noValidate className={page.stack}>
        {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
        {assignment ? <p className={page.muted}>{assignment.description}</p> : null}
        <FormField label="الحل" error={submission.fieldErrors.body}>
          {(control) => <Textarea {...control} rows={6} maxLength={20000} value={body} onChange={(event) => setBody(event.target.value)} />}
        </FormField>
        <FormField
          label="ملف الحل"
          hint={existing?.download_path ? 'سبق أن أرفقت ملفاً. اختر ملفاً جديداً لاستبداله، أو اتركه كما هو.' : undefined}
          error={fileError || submission.fieldErrors.attachment}
        >
          {(control) => (
            <FileInput
              {...control}
              value={file}
              onChange={(next) => {
                setFile(next);
                setFileError('');
              }}
              extensions={UPLOAD_LIMITS.homework.extensions}
              maxKb={UPLOAD_LIMITS.homework.maxKb}
              onReject={setFileError}
            />
          )}
        </FormField>
      </form>
    </Dialog>
  );
}
