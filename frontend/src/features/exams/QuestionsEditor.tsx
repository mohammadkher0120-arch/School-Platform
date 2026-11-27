import { useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, CircleAlert, Plus, RotateCw, Save, Trash2, X } from 'lucide-react';
import { examsApi, type QuestionInput } from '../../lib/api/learning';
import { describeLoadError, nestedFieldErrors } from '../../lib/api/messages';
import type { Exam, ExamQuestion, QuestionKind } from '../../lib/api/types';
import { QUESTION_KIND, optionsOf } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button, IconButton } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, EmptyState, Skeleton } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { sumMoney } from '../finance/money';
import styles from './Exams.module.css';
import { countOf, NOUNS, pointsOf, formatPoints } from '../../lib/arabicCount';

const POINTS = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;
const KIND_OPTIONS = optionsOf(QUESTION_KIND);

interface DraftOption {
  body: string;
  correct: boolean;
}

interface DraftQuestion {
  key: number;
  kind: QuestionKind;
  body: string;
  points: string;
  options: DraftOption[];
}

let nextKey = 1;
const blankOptions = (): DraftOption[] => [{ body: '', correct: true }, { body: '', correct: false }];
const newQuestion = (kind: QuestionKind = 'single'): DraftQuestion => ({ key: nextKey++, kind, body: '', points: '1', options: kind === 'text' ? [] : blankOptions() });
const fromServer = (question: ExamQuestion): DraftQuestion => ({
  key: nextKey++,
  kind: question.kind,
  body: question.body,
  points: question.points,
  options: question.options.map((option) => ({ body: option.body, correct: option.is_correct })),
});

/** Validates one question the way the server does; returns field messages keyed like the API (`questions.N.*`). */
function problemsOf(question: DraftQuestion, index: number): Record<string, string> {
  const problems: Record<string, string> = {};
  const prefix = `questions.${index}`;
  if (!question.body.trim()) problems[`${prefix}.body`] = 'اكتب نص السؤال.';
  if (!POINTS.test(question.points) || Number(question.points) <= 0) problems[`${prefix}.points`] = 'أدخل درجة أكبر من صفر.';
  if (question.kind !== 'text') {
    const correct = question.options.filter((option) => option.correct).length;
    if (question.options.length < 2) problems[`${prefix}.options`] = 'أضف خيارين على الأقل.';
    else if (question.options.some((option) => !option.body.trim())) problems[`${prefix}.options`] = 'اكتب نص كل خيار أو احذفه.';
    else if (question.kind === 'single' && correct !== 1) problems[`${prefix}.options`] = 'حدّد إجابة صحيحة واحدة.';
    else if (question.kind === 'multiple' && correct < 1) problems[`${prefix}.options`] = 'حدّد إجابة صحيحة واحدة على الأقل.';
  }
  return problems;
}

/**
 * The question set of an online exam: single choice, multiple choice or written; points per question; the correct
 * options. Saved as a whole, and locked once a student started.
 */
export function QuestionsEditor({ exam, onClose, onSaved }: { exam: Exam | null; onClose: () => void; onSaved: () => void }) {
  return (
    <Dialog open={exam !== null} title={`أسئلة «${exam?.title ?? ''}»`} size="wide" onClose={onClose}>
      {exam ? <EditorBody exam={exam} onClose={onClose} onSaved={onSaved} /> : null}
    </Dialog>
  );
}

function EditorBody({ exam, onClose, onSaved }: { exam: Exam; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const loaded = useResource((signal) => examsApi.questions(exam.id, signal), `questions-${exam.id}`);
  const [questions, setQuestions] = useState<DraftQuestion[] | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const saving = useSubmission();
  const locked = (exam.attempts_count ?? 0) > 0;

  useEffect(() => {
    if (loaded.data && questions === null) setQuestions(loaded.data.length > 0 ? loaded.data.map(fromServer) : [newQuestion()]);
  }, [loaded.data, questions]);

  if (loaded.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الأسئلة" description={describeLoadError(loaded.error)} action={<Button variant="secondary" icon={RotateCw} onClick={loaded.reload}>إعادة المحاولة</Button>} />;
  }
  if (questions === null) {
    return (
      <div className={page.stack} aria-hidden="true">
        <Skeleton width="60%" height={20} />
        <Skeleton width="90%" height={80} />
      </div>
    );
  }

  const update = (key: number, patch: Partial<DraftQuestion>) => setQuestions((current) => (current ?? []).map((question) => (question.key === key ? { ...question, ...patch } : question)));
  const move = (index: number, by: number) =>
    setQuestions((current) => {
      const list = [...(current ?? [])];
      const [item] = list.splice(index, 1);
      list.splice(index + by, 0, item!);
      return list;
    });
  const total = sumMoney(questions.map((question) => question.points));

  const save = async () => {
    const found = questions.reduce<Record<string, string>>((all, question, index) => ({ ...all, ...problemsOf(question, index) }), {});
    setErrors(found);
    if (Object.keys(found).length > 0) {
      saving.setFormError('راجع الحقول المعلّمة قبل الحفظ.');
      return;
    }
    const payload: QuestionInput[] = questions.map((question) => ({
      kind: question.kind,
      body: question.body.trim(),
      points: question.points,
      ...(question.kind === 'text' ? {} : { options: question.options.map((option) => ({ body: option.body.trim(), is_correct: option.correct })) }),
    }));
    const saved = await saving.run(
      () => examsApi.replaceQuestions(exam.id, payload),
      (error) => {
        const nested = nestedFieldErrors(error, 'questions.');
        if (Object.keys(nested).length === 0) return false;
        setErrors(nested);
        return true;
      },
    );
    if (saved) {
      toast.show('success', `حُفظت الأسئلة. الدرجة القصوى الآن ${formatPoints(total)}.`);
      onSaved();
      onClose();
    }
  };

  return (
    <div className={page.stack}>
      {locked ? <Alert tone="warning" title="الأسئلة مقفلة">بدأ طالب الامتحان، فلم يعد تعديل الأسئلة ممكناً.</Alert> : null}
      {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
      <ol className={styles.questions}>
        {questions.map((question, index) => (
          <li key={question.key} className={styles.questionCard}>
            <div className={page.sectionHeader}>
              <h3 className={page.sectionTitle}>السؤال {index + 1}</h3>
              <span className={page.actionsRow}>
                <IconButton icon={ArrowUp} label={`انقل السؤال ${index + 1} لأعلى`} onClick={() => move(index, -1)} disabled={locked || index === 0} />
                <IconButton icon={ArrowDown} label={`انقل السؤال ${index + 1} لأسفل`} onClick={() => move(index, 1)} disabled={locked || index === questions.length - 1} />
                <IconButton icon={Trash2} label={`احذف السؤال ${index + 1}`} onClick={() => setQuestions(questions.filter((item) => item.key !== question.key))} disabled={locked} />
              </span>
            </div>
            <div className={page.formGrid}>
              <FormField label="نوع السؤال">
                {(control) => (
                  <Select
                    id={control.id}
                    value={question.kind}
                    options={KIND_OPTIONS}
                    disabled={locked}
                    onChange={(kind) => update(question.key, { kind, options: kind === 'text' ? [] : question.options.length >= 2 ? question.options.map((option, i) => ({ ...option, correct: kind === 'single' ? i === question.options.findIndex((o) => o.correct) : option.correct })) : blankOptions() })}
                  />
                )}
              </FormField>
              <FormField label="الدرجة" required error={errors[`questions.${index}.points`]}>
                {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={question.points} disabled={locked} onChange={(event) => update(question.key, { points: event.target.value })} />}
              </FormField>
              <div className={page.wide}>
                <FormField label="نص السؤال" required error={errors[`questions.${index}.body`]}>
                  {(control) => <Textarea {...control} rows={2} maxLength={5000} value={question.body} disabled={locked} onChange={(event) => update(question.key, { body: event.target.value })} />}
                </FormField>
              </div>
            </div>
            {question.kind === 'text' ? (
              <p className={page.muted}>يكتب الطالب إجابته، وتصحّحها أنت يدوياً.</p>
            ) : (
              <fieldset className={styles.options}>
                <legend className={page.muted}>{question.kind === 'single' ? 'الخيارات — حدّد الإجابة الصحيحة الوحيدة' : 'الخيارات — حدّد كل الإجابات الصحيحة'}</legend>
                {errors[`questions.${index}.options`] ? <Alert tone="error">{errors[`questions.${index}.options`]}</Alert> : null}
                {question.options.map((option, optionIndex) => (
                  <div key={optionIndex} className={styles.optionRow}>
                    <Checkbox
                      label={`صحيحة`}
                      checked={option.correct}
                      disabled={locked}
                      onChange={(event) =>
                        update(question.key, {
                          options: question.options.map((item, i) =>
                            i === optionIndex ? { ...item, correct: event.target.checked } : question.kind === 'single' && event.target.checked ? { ...item, correct: false } : item,
                          ),
                        })
                      }
                    />
                    <TextInput
                      aria-label={`الخيار ${optionIndex + 1} للسؤال ${index + 1}`}
                      value={option.body}
                      maxLength={1000}
                      disabled={locked}
                      onChange={(event) => update(question.key, { options: question.options.map((item, i) => (i === optionIndex ? { ...item, body: event.target.value } : item)) })}
                    />
                    <IconButton
                      icon={X}
                      label={`احذف الخيار ${optionIndex + 1}`}
                      disabled={locked || question.options.length <= 2}
                      onClick={() => update(question.key, { options: question.options.filter((_, i) => i !== optionIndex) })}
                    />
                  </div>
                ))}
                <div>
                  <Button variant="ghost" icon={Plus} disabled={locked || question.options.length >= 10} onClick={() => update(question.key, { options: [...question.options, { body: '', correct: false }] })}>
                    أضف خياراً
                  </Button>
                </div>
              </fieldset>
            )}
          </li>
        ))}
      </ol>
      <div className={page.sectionHeader}>
        <Button variant="secondary" icon={Plus} disabled={locked || questions.length >= 200} onClick={() => setQuestions([...questions, newQuestion()])}>
          أضف سؤالاً
        </Button>
        <span>
          المجموع: {pointsOf(total)} في {countOf(questions.length, NOUNS.question)}
        </span>
      </div>
      <div className={page.actionsRow}>
        <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
          إلغاء
        </Button>
        <Button icon={Save} onClick={() => void save()} loading={saving.saving} disabled={locked}>
          احفظ الأسئلة
        </Button>
      </div>
    </div>
  );
}
