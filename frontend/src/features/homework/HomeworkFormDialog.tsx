import { useEffect, useState, type FormEvent } from 'react';
import { homeworkApi } from '../../lib/api/learning';
import { MESSAGES } from '../../lib/api/messages';
import type { HomeworkAssignment } from '../../lib/api/types';
import { isoToLocalInput, localInputToIso } from '../../lib/format';
import { UPLOAD_LIMITS } from '../../lib/uploads';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FileInput } from '../../components/ui/FileInput';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';

const SCORE = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;
const FIELDS = ['title', 'description', 'due_at', 'max_score', 'allow_late', 'attachment'] as const;

interface HomeworkFormDialogProps {
  open: boolean;
  groupId: number;
  assignment: HomeworkAssignment | null;
  onClose: () => void;
  onSaved: (assignment: HomeworkAssignment) => void;
}

/** Create or edit homework: due date, an optional maximum score, late submissions, and an attachment on create. */
export function HomeworkFormDialog({ open, groupId, assignment, onClose, onSaved }: HomeworkFormDialogProps) {
  const toast = useToast();
  const submission = useSubmission(FIELDS);
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [dueAt, setDueAt] = useState('');
  const [maxScore, setMaxScore] = useState('');
  const [allowLate, setAllowLate] = useState(false);
  const [attachment, setAttachment] = useState<File | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = submission;

  useEffect(() => {
    if (!open) return;
    setTitle(assignment?.title ?? '');
    setDescription(assignment?.description ?? '');
    setDueAt(isoToLocalInput(assignment?.due_at));
    setMaxScore(assignment?.max_score ?? '');
    setAllowLate(assignment?.allow_late ?? false);
    setAttachment(null);
    setErrors({});
    reset();
  }, [open, assignment, reset]);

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

    const saved = await submission.run(() =>
      assignment
        ? homeworkApi.update(assignment.id, {
            title: title.trim(),
            description: description.trim(),
            due_at: due,
            max_score: maxScore || null,
            allow_late: allowLate,
          })
        : homeworkApi.create(groupId, { title: title.trim(), description: description.trim(), due_at: due, max_score: maxScore || null, allow_late: allowLate, attachment }),
    );
    if (saved) {
      toast.show('success', assignment ? 'حُفظت الوظيفة.' : 'نُشرت الوظيفة وأُبلغ الطلاب.');
      onSaved(saved);
    }
  };

  const fieldError = (name: string) => errors[name] ?? submission.fieldErrors[name];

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
          {assignment ? null : (
            <div className={page.wide}>
              <FormField label="مرفق" hint="اختياري: ورقة الأسئلة أو ملف مساعد." error={fieldError('attachment')}>
                {(control) => (
                  <FileInput
                    {...control}
                    value={attachment}
                    onChange={(file) => {
                      setAttachment(file);
                      setErrors((current) => ({ ...current, attachment: '' }));
                    }}
                    extensions={UPLOAD_LIMITS.homework.extensions}
                    maxKb={UPLOAD_LIMITS.homework.maxKb}
                    onReject={(message) => setErrors((current) => ({ ...current, attachment: message }))}
                  />
                )}
              </FormField>
            </div>
          )}
        </div>
      </form>
    </Dialog>
  );
}
