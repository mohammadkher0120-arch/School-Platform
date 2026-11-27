import { useEffect, useState, type FormEvent } from 'react';
import { homeworkApi } from '../../lib/api/learning';
import type { HomeworkAssignment, HomeworkSubmission } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { MAX_FILES, UPLOAD_LIMITS } from '../../lib/uploads';
import { useSubmission } from '../../components/forms/useSubmission';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FilesInput } from '../../components/ui/FilesInput';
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
 * A student hands in or revises their work: text, files (photos of the answers, a PDF…), or both. Earlier files can be
 * removed; the result keeps some text or at least one file.
 */
export function SubmitHomeworkDialog({ open, assignment, onClose, onSaved }: SubmitHomeworkDialogProps) {
  const toast = useToast();
  const submission = useSubmission(['body', 'attachments']);
  const [body, setBody] = useState('');
  const [files, setFiles] = useState<File[]>([]);
  const [removeIds, setRemoveIds] = useState<number[]>([]);
  const [fileError, setFileError] = useState('');
  const existing = assignment?.my_submission ?? null;
  const kept = (existing?.attachments ?? []).filter((file) => !removeIds.includes(file.id));
  const { reset } = submission;

  useEffect(() => {
    if (!open) return;
    setBody(existing?.body ?? '');
    setFiles([]);
    setRemoveIds([]);
    setFileError('');
    reset();
  }, [open, existing, reset]);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!assignment) return;
    if (!body.trim() && files.length === 0 && kept.length === 0) {
      setFileError('اكتب حلّك أو أرفق ملفاً واحداً على الأقل.');
      return;
    }
    const saved = await submission.run(() => homeworkApi.submit(assignment.id, body.trim() || null, files, removeIds));
    if (saved) {
      toast.show('success', saved.is_late ? 'سُلّم الحل بعد الموعد وعُلّم متأخراً.' : existing ? 'حُفظ الحل.' : 'سُلّم الحل وأُبلغ الأستاذ.');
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
        {assignment ? <p className={page.preserved}>{assignment.description}</p> : null}
        {assignment?.attachments && assignment.attachments.length > 0 ? <AttachmentList label="ملفات الوظيفة" files={assignment.attachments} /> : null}
        <FormField label="الحل" error={submission.fieldErrors.body}>
          {(control) => <Textarea {...control} rows={6} maxLength={20000} value={body} onChange={(event) => setBody(event.target.value)} />}
        </FormField>
        {kept.length > 0 ? (
          <AttachmentList label="ملفات حلّك" files={kept} onRemove={(file) => setRemoveIds((current) => [...current, file.id])} />
        ) : null}
        <FormField label={kept.length > 0 ? 'إضافة ملفات' : 'ملفات الحل'} hint="صور الإجابات أو ملف PDF… حتى عشرة ملفات." error={fileError || submission.fieldErrors.attachments}>
          {(control) => (
            <FilesInput
              {...control}
              value={files}
              onChange={(next) => {
                setFiles(next);
                setFileError('');
              }}
              extensions={UPLOAD_LIMITS.homework.extensions}
              maxKb={UPLOAD_LIMITS.homework.maxKb}
              maxFiles={MAX_FILES - kept.length}
              onReject={setFileError}
              disabled={submission.saving}
            />
          )}
        </FormField>
      </form>
    </Dialog>
  );
}
