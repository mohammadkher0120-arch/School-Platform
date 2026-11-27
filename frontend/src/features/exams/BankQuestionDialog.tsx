import { useEffect, useState } from 'react';
import { nestedFieldErrors } from '../../lib/api/messages';
import { questionBankApi } from '../../lib/api/questionBank';
import type { BankQuestion } from '../../lib/api/types';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { selectControl } from '../finance/selectControl';
import { QuestionFields } from './QuestionFields';
import { fromBankQuestion, newQuestion, problemsOf, toInput, type DraftQuestion } from './questionDraft';

interface BankQuestionDialogProps {
  open: boolean;
  /** null: a new question. */
  question: BankQuestion | null;
  courses: Array<{ value: string; label: string }>;
  defaultCourseId: string;
  onClose: () => void;
  onSaved: (question: BankQuestion) => void;
}

/** Add a question to a course's bank, or change one. */
export function BankQuestionDialog({ open, question, courses, defaultCourseId, onClose, onSaved }: BankQuestionDialogProps) {
  const toast = useToast();
  const saving = useSubmission(['course_id', 'kind', 'body', 'points', 'options']);
  const [draft, setDraft] = useState<DraftQuestion>(newQuestion());
  const [courseId, setCourseId] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = saving;

  useEffect(() => {
    if (!open) return;
    setDraft(question ? fromBankQuestion(question) : newQuestion());
    setCourseId(question ? String(question.course.id) : defaultCourseId);
    setErrors({});
    reset();
  }, [open, question, defaultCourseId, reset]);

  const submit = async () => {
    const found: Record<string, string> = { ...problemsOf(draft, ''), ...(courseId ? {} : { course_id: 'اختر الدورة.' }) };
    setErrors(found);
    if (Object.keys(found).length > 0) return;
    const body = { course_id: Number(courseId), ...toInput(draft) };
    const saved = await saving.run(
      () => (question ? questionBankApi.update(question.id, body) : questionBankApi.create(body)),
      (error) => {
        const nested = nestedFieldErrors(error, 'options');
        if (Object.keys(nested).length === 0) return false;
        setErrors({ options: Object.values(nested)[0] ?? '' });
        return true;
      },
    );
    if (saved) {
      toast.show('success', question ? 'حُفظ السؤال.' : 'أُضيف السؤال إلى البنك.');
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={open}
      title={question ? 'تعديل سؤال البنك' : 'سؤال جديد في البنك'}
      size="complex"
      busy={saving.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
            إلغاء
          </Button>
          <Button onClick={() => void submit()} loading={saving.saving}>
            {question ? 'احفظ التغييرات' : 'أضف إلى البنك'}
          </Button>
        </>
      }
    >
      <div className={page.stack}>
        {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
        <FormField label="الدورة" required error={errors.course_id || saving.fieldErrors.course_id}>
          {(control) => <Select {...selectControl(control)} value={courseId} options={[{ value: '', label: 'اختر الدورة' }, ...courses]} onChange={setCourseId} />}
        </FormField>
        <QuestionFields question={draft} name="السؤال" onChange={setDraft} errors={{ ...saving.fieldErrors, ...errors }} prefix="" />
      </div>
    </Dialog>
  );
}
