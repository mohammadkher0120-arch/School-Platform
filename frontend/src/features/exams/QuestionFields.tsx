import { Plus, X } from 'lucide-react';
import type { QuestionKind } from '../../lib/api/types';
import { QUESTION_KIND, optionsOf } from '../../lib/labels';
import { Button, IconButton } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import { withKind, type DraftQuestion } from './questionDraft';
import styles from './Exams.module.css';

const KIND_OPTIONS = optionsOf(QUESTION_KIND);

interface QuestionFieldsProps {
  question: DraftQuestion;
  /** How the question is named in labels, e.g. «السؤال 3». */
  name: string;
  onChange: (question: DraftQuestion) => void;
  /** Field messages keyed `<prefix>body`, `<prefix>points`, `<prefix>options`. */
  errors: Record<string, string>;
  prefix: string;
  disabled?: boolean;
}

/** The fields of one question: its kind, points, text and options with the correct ones marked. */
export function QuestionFields({ question, name, onChange, errors, prefix, disabled = false }: QuestionFieldsProps) {
  const setOption = (index: number, patch: { body?: string; correct?: boolean }) =>
    onChange({
      ...question,
      options: question.options.map((option, i) =>
        i === index ? { ...option, ...patch } : question.kind === 'single' && patch.correct ? { ...option, correct: false } : option,
      ),
    });

  return (
    <>
      <div className={page.formGrid}>
        <FormField label="نوع السؤال">
          {(control) => <Select<QuestionKind> id={control.id} value={question.kind} options={KIND_OPTIONS} disabled={disabled} onChange={(kind) => onChange(withKind(question, kind))} />}
        </FormField>
        <FormField label="الدرجة" required error={errors[`${prefix}points`]}>
          {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={question.points} disabled={disabled} onChange={(event) => onChange({ ...question, points: event.target.value })} />}
        </FormField>
        <div className={page.wide}>
          <FormField label="نص السؤال" required error={errors[`${prefix}body`]}>
            {(control) => <Textarea {...control} rows={2} maxLength={5000} value={question.body} disabled={disabled} onChange={(event) => onChange({ ...question, body: event.target.value })} />}
          </FormField>
        </div>
      </div>
      {question.kind === 'text' ? (
        <p className={page.muted}>يكتب الطالب إجابته، وتصحّحها يدوياً.</p>
      ) : (
        <fieldset className={styles.options}>
          <legend className={page.muted}>{question.kind === 'single' ? 'الخيارات — حدّد الإجابة الصحيحة الوحيدة' : 'الخيارات — حدّد كل الإجابات الصحيحة'}</legend>
          {errors[`${prefix}options`] ? <Alert tone="error">{errors[`${prefix}options`]}</Alert> : null}
          {question.options.map((option, index) => (
            <div key={index} className={styles.optionRow}>
              <Checkbox label="صحيحة" checked={option.correct} disabled={disabled} onChange={(event) => setOption(index, { correct: event.target.checked })} />
              <TextInput aria-label={`الخيار ${index + 1} في ${name}`} value={option.body} maxLength={1000} disabled={disabled} onChange={(event) => setOption(index, { body: event.target.value })} />
              <IconButton
                icon={X}
                label={`احذف الخيار ${index + 1}`}
                disabled={disabled || question.options.length <= 2}
                onClick={() => onChange({ ...question, options: question.options.filter((_, i) => i !== index) })}
              />
            </div>
          ))}
          <div>
            <Button variant="ghost" icon={Plus} disabled={disabled || question.options.length >= 10} onClick={() => onChange({ ...question, options: [...question.options, { body: '', correct: false }] })}>
              أضف خياراً
            </Button>
          </div>
        </fieldset>
      )}
    </>
  );
}
