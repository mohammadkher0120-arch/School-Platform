import { useEffect, useState, type FormEvent } from 'react';
import { attachmentsApi, homeworkApi } from '../../lib/api/learning';
import { describeError, MESSAGES } from '../../lib/api/messages';
import type { Attachment, HomeworkAssignment } from '../../lib/api/types';
import { isoToLocalInput, localInputToIso } from '../../lib/format';
import { MAX_FILES, UPLOAD_LIMITS } from '../../lib/uploads';
import { useSubmission } from '../../components/forms/useSubmission';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FilesInput } from '../../components/ui/FilesInput';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';

const SCORE = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;
const FIELDS = ['title', 'description', 'due_at', 'max_score', 'allow_late', 'attachments'] as const;

interface HomeworkFormDialogProps {
  open: boolean;
  groupId: number;
  assignment: HomeworkAssignment | null;
  onClose: () => void;
  onSaved: (assignment: HomeworkAssignment) => void;
}

/**
 * Create or edit homework: due date, an optional maximum score, late submissions, and up to ten files (a worksheet,
 * photos, a PDF…). On edit, existing files can be removed and new ones added.
 */
export function HomeworkFormDialog({ open, groupId, assignment, onClose, onSaved }: HomeworkFormDialogProps) {
  const toast = useToast();
  const submission = useSubmission(FIELDS);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [dueAt, setDueAt] = useState('');
  const [maxScore, setMaxScore] = useState('');
  const [allowLate, setAllowLate] = useState(false);
  const [files, setFiles] = useState<File[]>([]);
  const [existing, setExisting] = useState<Attachment[]>([]);
  const [removing, setRemoving] = useState<number[]>([]);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = submission;

  useEffect(() => {
    if (!open) return;
    setTitle(assignment?.title ?? '');
    setDescription(assignment?.description ?? '');
    setDueAt(isoToLocalInput(assignment?.due_at));
    setMaxScore(assignment?.max_score ?? '');
    setAllowLate(assignment?.allow_late ?? false);
    setFiles([]);
    setExisting(assignment?.attachments ?? []);
    setRemoving([]);
    setErrors({});
    reset();
  }, [open, assignment, reset]);

  const removeExisting = async (file: Attachment) => {
    setRemoving((current) => [...current, file.id]);
    try {
      await attachmentsApi.remove(file.id);
      setExisting((current) => current.filter((item) => item.id !== file.id));
      toast.show('success', 'حُذف الملف.');
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر حذف الملف. أعد المحاولة.'));
    } finally {
      setRemoving((current) => current.filter((id) => id !== file.id));
    }
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    const problems: Record<string, string> = {};
    if (!title.trim()) problems.title = MESSAGES.required;
    if (!description.trim()) problems.description = MESSAGES.required;
    const due = localInputToIso(dueAt);
    if (!due) problems.due_at = 'حدّد موعد التسليم.';
    if (maxScore && (!SCORE.test(maxScore) || Number(maxScore) <= 0)) problems.max_score = 'أدخل درجة أكبر من صفر بمنزلتين عشريتين على الأكثر.';
    setErrors(problems);
    if (Object.keys(problems).length > 0 || !due) return;

    const fields = { title: title.trim(), description: description.trim(), due_at: due, max_score: maxScore || null, allow_late: allowLate };
    const saved = await submission.run(async () => {
      if (!assignment) return homeworkApi.create(groupId, { ...fields, files });
      const updated = await homeworkApi.update(assignment.id, fields);
      return files.length > 0 ? homeworkApi.addFiles(assignment.id, files) : updated;
    });
    if (saved) {
      toast.show('success', assignment ? 'حُفظت الوظيفة.' : 'نُشرت الوظيفة وأُبلغ الطلاب.');
      onSaved(saved);
    }
  };

  const fieldError = (name: string) => errors[name] || submission.fieldErrors[name];

  return (
    <Dialog
      open={open}
      title={assignment ? 'تعديل الوظيفة' : 'وظيفة جديدة'}
      size="complex"
      busy={submission.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={submission.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="homework-form" loading={submission.saving}>
            {assignment ? 'احفظ التغييرات' : 'انشر الوظيفة'}
          </Button>
        </>
      }
    >
      <form id="homework-form" onSubmit={submit} noValidate className={page.stack}>
        {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
        <div className={page.formGrid}>
          <div className={page.wide}>
            <FormField label="العنوان" required error={fieldError('title')}>
              {(control) => <TextInput {...control} value={title} maxLength={200} onChange={(event) => setTitle(event.target.value)} />}
            </FormField>
          </div>
          <div className={page.wide}>
            <FormField label="المطلوب" required error={fieldError('description')}>
              {(control) => <Textarea {...control} rows={4} maxLength={20000} value={description} onChange={(event) => setDescription(event.target.value)} />}
            </FormField>
          </div>
          <FormField label="موعد التسليم" required error={fieldError('due_at')}>
            {(control) => <TextInput {...control} type="datetime-local" dir="ltr" value={dueAt} onChange={(event) => setDueAt(event.target.value)} />}
          </FormField>
          <FormField label="الدرجة القصوى" hint="اتركها فارغة لوظيفة بلا درجة." error={fieldError('max_score')}>
            {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={maxScore} onChange={(event) => setMaxScore(event.target.value)} />}
          </FormField>
          <div className={page.wide}>
            <Checkbox label="اقبل التسليم بعد الموعد (يُعلَّم متأخراً)" checked={allowLate} onChange={(event) => setAllowLate(event.target.checked)} />
          </div>
          <div className={page.wide}>
            <div className={page.stack}>
              {existing.length > 0 ? <AttachmentList label="ملفات الوظيفة" files={existing} onRemove={(file) => void removeExisting(file)} removingIds={removing} /> : null}
              <FormField label={assignment ? 'إضافة ملفات' : 'ملفات مرفقة'} hint="اختياري: ورقة أسئلة، صور، PDF… حتى عشرة ملفات." error={fieldError('attachments')}>
                {(control) => (
                  <FilesInput
                    {...control}
                    value={files}
                    onChange={(next) => {
                      setFiles(next);
                      setErrors((current) => ({ ...current, attachments: '' }));
                    }}
                    extensions={UPLOAD_LIMITS.homework.extensions}
                    maxKb={UPLOAD_LIMITS.homework.maxKb}
                    maxFiles={MAX_FILES - existing.length}
                    onReject={(message) => setErrors((current) => ({ ...current, attachments: message }))}
                    disabled={submission.saving}
                  />
                )}
              </FormField>
            </div>
          </div>
        </div>
      </form>
    </Dialog>
  );
}
