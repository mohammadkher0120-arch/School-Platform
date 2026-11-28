import { useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, BookmarkPlus, CircleAlert, Library, Plus, RotateCw, Save, Trash2 } from 'lucide-react';
import { examsApi } from '../../lib/api/learning';
import { describeError, describeLoadError, nestedFieldErrors } from '../../lib/api/messages';
import { questionBankApi } from '../../lib/api/questionBank';
import type { Exam } from '../../lib/api/types';
import { countOf, formatPoints, NOUNS, pointsOf, countOfAfterPreposition } from '../../lib/arabicCount';
import { useResource } from '../../lib/useKeyset';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button, IconButton } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, EmptyState, Skeleton } from '../../components/ui/Display';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { sumMoney } from '../finance/money';
import { BankPicker } from './BankPicker';
import { QuestionFields } from './QuestionFields';
import { fromBankQuestion, fromExamQuestion, newQuestion, problemsOf, toInput, type DraftQuestion } from './questionDraft';
import styles from './Exams.module.css';

interface QuestionsEditorProps {
  exam: Exam | null;
  /** The course of the exam's group: its question bank. */
  courseId: number;
  onClose: () => void;
  onSaved: () => void;
}

/**
 * The question set of an online exam: single choice, multiple choice or written; points per question; the correct
 * options. Questions can come from the course's bank and be saved to it. Saved as a whole, locked once a student
 * started.
 */
export function QuestionsEditor({ exam, courseId, onClose, onSaved }: QuestionsEditorProps) {
  return (
    <Dialog open={exam !== null} title={`أسئلة «${exam?.title ?? ''}»`} size="wide" onClose={onClose}>
      {exam ? <EditorBody exam={exam} courseId={courseId} onClose={onClose} onSaved={onSaved} /> : null}
    </Dialog>
  );
}

function EditorBody({ exam, courseId, onClose, onSaved }: { exam: Exam; courseId: number; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const loaded = useResource((signal) => examsApi.questions(exam.id, signal), `questions-${exam.id}`);
  const [questions, setQuestions] = useState<DraftQuestion[] | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [picking, setPicking] = useState(false);
  const [banking, setBanking] = useState<number | null>(null);
  const saving = useSubmission();
  const locked = (exam.attempts_count ?? 0) > 0;

  useEffect(() => {
    if (loaded.data && questions === null) setQuestions(loaded.data.length > 0 ? loaded.data.map(fromExamQuestion) : [newQuestion()]);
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

  const update = (key: number, next: DraftQuestion) => setQuestions((current) => (current ?? []).map((question) => (question.key === key ? next : question)));
  const move = (index: number, by: number) =>
    setQuestions((current) => {
      const list = [...(current ?? [])];
      const [item] = list.splice(index, 1);
      list.splice(index + by, 0, item!);
      return list;
    });
  const total = sumMoney(questions.map((question) => question.points));

  const saveToBank = async (question: DraftQuestion, index: number) => {
    const found = problemsOf(question, `questions.${index}.`);
    if (Object.keys(found).length > 0) {
      setErrors((current) => ({ ...current, ...found }));
      toast.show('error', 'أكمل السؤال قبل حفظه في البنك.');
      return;
    }
    setBanking(question.key);
    try {
      await questionBankApi.create({ course_id: courseId, ...toInput(question) });
      toast.show('success', 'حُفظ السؤال في بنك أسئلة الدورة.');
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر حفظ السؤال في البنك.'));
    } finally {
      setBanking(null);
    }
  };

  const save = async () => {
    const found = questions.reduce<Record<string, string>>((all, question, index) => ({ ...all, ...problemsOf(question, `questions.${index}.`) }), {});
    setErrors(found);
    if (Object.keys(found).length > 0) {
      saving.setFormError('راجع الحقول المعلّمة قبل الحفظ.');
      return;
    }
    const saved = await saving.run(
      () => examsApi.replaceQuestions(exam.id, questions.map(toInput)),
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
                <IconButton icon={BookmarkPlus} label={`احفظ السؤال ${index + 1} في البنك`} onClick={() => void saveToBank(question, index)} disabled={banking === question.key} />
                <IconButton icon={ArrowUp} label={`انقل السؤال ${index + 1} لأعلى`} onClick={() => move(index, -1)} disabled={locked || index === 0} />
                <IconButton icon={ArrowDown} label={`انقل السؤال ${index + 1} لأسفل`} onClick={() => move(index, 1)} disabled={locked || index === questions.length - 1} />
                <IconButton icon={Trash2} label={`احذف السؤال ${index + 1}`} onClick={() => setQuestions(questions.filter((item) => item.key !== question.key))} disabled={locked} />
              </span>
            </div>
            <QuestionFields question={question} name={`السؤال ${index + 1}`} onChange={(next) => update(question.key, next)} errors={errors} prefix={`questions.${index}.`} disabled={locked} />
          </li>
        ))}
      </ol>
      <div className={page.sectionHeader}>
        <span className={page.actionsRow}>
          <Button variant="secondary" icon={Plus} disabled={locked || questions.length >= 200} onClick={() => setQuestions([...questions, newQuestion()])}>
            أضف سؤالاً
          </Button>
          <Button variant="secondary" icon={Library} disabled={locked} onClick={() => setPicking(true)}>
            من بنك الأسئلة
          </Button>
        </span>
        <span>
          المجموع: {pointsOf(total)} في {countOfAfterPreposition(questions.length, NOUNS.question)}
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
      <BankPicker
        open={picking}
        courseId={courseId}
        onClose={() => setPicking(false)}
        onPick={(picked) => {
          // An untouched blank first question is replaced rather than kept.
          const keep = questions.length === 1 && !questions[0]!.body.trim() ? [] : questions;
          setQuestions([...keep, ...picked.map(fromBankQuestion)].slice(0, 200));
          setPicking(false);
          toast.show('success', `أُضيف ${countOf(picked.length, NOUNS.question)} من البنك. احفظ الأسئلة لتثبيتها.`);
        }}
      />
    </div>
  );
}
