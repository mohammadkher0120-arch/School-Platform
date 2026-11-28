import { useCallback, useEffect, useRef, useState } from 'react';
import { useParams } from 'react-router-dom';
import { CircleAlert, CloudCheck, CloudOff, FilePen, LoaderCircle, PencilLine, RotateCw, Send, Upload } from 'lucide-react';
import { attachmentsApi, attemptsApi, examsApi, type AnswerInput } from '../../lib/api/learning';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { AttemptQuestion, Exam, ExamAttempt } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { formatDateTime } from '../../lib/format';
import { ATTEMPT_STATUS, QUESTION_KIND } from '../../lib/labels';
import { MAX_FILES, UPLOAD_LIMITS } from '../../lib/uploads';
import { scrollPageTo } from '../../lib/motion/useSmoothScroll';
import { useResource } from '../../lib/useKeyset';
import { useSubmission } from '../../components/forms/useSubmission';
import { PageHeader } from '../../components/layout/PageHeader';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Alert, EmptyState, Panel, Skeleton, StatusChip } from '../../components/ui/Display';
import { FilesInput } from '../../components/ui/FilesInput';
import { FormField } from '../../components/ui/FormField';
import { Textarea } from '../../components/ui/Input';
import { ConfirmDialog } from '../../components/ui/Records';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { AnswerReview } from './AnswerReview';
import styles from './Exams.module.css';
import { countOf, NOUNS, pointsOf, formatPoints } from '../../lib/arabicCount';

/** How long typing pauses before answers are saved, and how long to wait before retrying a failed save. */
const SAVE_DELAY_MS = 1200;
const RETRY_DELAY_MS = 5000;

type Answers = Record<number, { option_ids: number[]; text: string }>;

function answersOf(attempt: ExamAttempt): Answers {
  return Object.fromEntries(attempt.questions.map((question) => [question.id, { option_ids: question.answer.option_ids, text: question.answer.text ?? '' }]));
}

function clock(totalSeconds: number): string {
  const seconds = Math.max(0, Math.floor(totalSeconds));
  const pad = (value: number) => String(value).padStart(2, '0');
  const hours = Math.floor(seconds / 3600);
  return `${hours > 0 ? `${pad(hours)}:` : ''}${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`;
}

/** Screen (student): one online exam — its details before starting, the running attempt, then the hand-in and result. */
export function ExamTakePage() {
  const examId = Number(useParams().examId);
  const exam = useResource((signal) => examsApi.show(examId, signal), `exam-${examId}`);
  const attempt = useResource((signal) => attemptsApi.mine(examId, signal), `my-attempt-${examId}`);
  const title = exam.data?.title ?? 'الامتحان';

  const reloadAll = useCallback(() => {
    exam.reload();
    attempt.reload();
  }, [exam, attempt]);

  let body;
  if (exam.status === 'error' || attempt.status === 'error') {
    body = (
      <Panel>
        <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الامتحان" description={describeLoadError(exam.error ?? attempt.error)} action={<Button variant="secondary" icon={RotateCw} onClick={reloadAll}>إعادة المحاولة</Button>} />
      </Panel>
    );
  } else if (!exam.data || attempt.status === 'loading') {
    body = (
      <Panel>
        <div className={page.stack} aria-hidden="true">
          <Skeleton width="40%" height={24} />
          <Skeleton width="80%" />
          <Skeleton width="60%" />
        </div>
      </Panel>
    );
  } else if (exam.data.mode !== 'online') {
    body = (
      <Panel>
        <EmptyState icon={FilePen} title="هذا امتحان حضوري." description="يُقدَّم في القاعة، وتظهر درجتك في صفحة المجموعة عند نشر النتائج." />
      </Panel>
    );
  } else if (attempt.data === null) {
    body = <BeforeStart exam={exam.data} onStarted={(started) => attempt.setData(started)} />;
  } else if (attempt.data && attempt.data.status === 'in_progress' && attempt.data.remaining_seconds > 0) {
    body = <RunningAttempt key={attempt.data.id} initial={attempt.data} onFinished={(finished) => attempt.setData(finished)} onExpired={attempt.reload} />;
  } else if (attempt.data) {
    body = <AttemptResult attempt={attempt.data} />;
  }

  return (
    <>
      <PageHeader title={title} breadcrumbs={[{ label: 'امتحاناتي', to: '/exams' }, { label: title }]} />
      {body}
    </>
  );
}

function BeforeStart({ exam, onStarted }: { exam: Exam; onStarted: (attempt: ExamAttempt) => void }) {
  const toast = useToast();
  const [starting, setStarting] = useState(false);
  const notYet = exam.opens_at !== null && new Date(exam.opens_at) > new Date();

  const start = async () => {
    setStarting(true);
    try {
      onStarted(await attemptsApi.start(exam.id));
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر بدء الامتحان. أعد المحاولة.'));
    } finally {
      setStarting(false);
    }
  };

  return (
    <section className={styles.cover} aria-labelledby="exam-cover-title">
      <div className={styles.coverHead}>
        <span className={styles.coverIcon} aria-hidden="true">
          <FilePen size={28} strokeWidth={1.5} />
        </span>
        <div className={page.cellStack}>
          <h2 id="exam-cover-title" className={styles.coverTitle}>
            قبل أن تبدأ
          </h2>
          <span className={page.muted}>امتحان إلكتروني{exam.group ? ` في «${exam.group.name}»` : ''}</span>
        </div>
      </div>
      <dl className={styles.coverFacts}>
        <div>
          <dt>المدة</dt>
          <dd>{countOf(exam.duration_minutes ?? 0, NOUNS.minute)}</dd>
        </div>
        <div>
          <dt>الدرجة القصوى</dt>
          <dd>
            <bdi dir="ltr">{formatPoints(exam.max_score)}</bdi>
          </dd>
        </div>
        <div>
          <dt>يبدأ</dt>
          <dd>
            <bdi dir="ltr">{formatDateTime(exam.opens_at)}</bdi>
          </dd>
        </div>
        <div>
          <dt>يُغلق</dt>
          <dd>
            <bdi dir="ltr">{formatDateTime(exam.closes_at)}</bdi>
          </dd>
        </div>
      </dl>
      {exam.instructions ? (
        <div className={styles.instructions}>
          <h3 className={styles.blockTitle}>التعليمات</h3>
          <p className={page.preserved}>{exam.instructions}</p>
        </div>
      ) : null}
      {exam.is_open ? (
        <div className={styles.coverStart}>
          <p className={page.muted}>يبدأ العد التنازلي عند الضغط على «ابدأ الامتحان» ولا يتوقف إذا أغلقت الصفحة. تُحفظ إجاباتك تلقائياً، ويُسلَّم الامتحان وحده عند انتهاء الوقت.</p>
          <Button icon={FilePen} loading={starting} onClick={() => void start()}>
            ابدأ الامتحان
          </Button>
        </div>
      ) : notYet ? (
        <Alert tone="info">
          الامتحان لم يبدأ بعد. يمكنك البدء من <bdi dir="ltr">{formatDateTime(exam.opens_at)}</bdi>.
        </Alert>
      ) : (
        <Alert tone="warning">انتهى وقت هذا الامتحان ولم تبدأه.</Alert>
      )}
    </section>
  );
}

type SaveState = 'saved' | 'pending' | 'saving' | 'failed';

function RunningAttempt({ initial, onFinished, onExpired }: { initial: ExamAttempt; onFinished: (attempt: ExamAttempt) => void; onExpired: () => void }) {
  const toast = useToast();
  const [attempt, setAttempt] = useState(initial);
  const [answers, setAnswers] = useState<Answers>(() => answersOf(initial));
  const [dirty, setDirty] = useState<number[]>([]);
  const [saveState, setSaveState] = useState<SaveState>('saved');
  const [remaining, setRemaining] = useState(initial.remaining_seconds);
  const [confirming, setConfirming] = useState(false);
  const [files, setFiles] = useState<File[]>([]);
  const [fileError, setFileError] = useState('');
  const [removing, setRemoving] = useState<number[]>([]);
  const uploading = useSubmission(['attachments']);
  // The end in device time, from the server's remaining seconds: the device clock may be wrong, the duration is not.
  const endsAt = useRef(Date.now() + initial.remaining_seconds * 1000);
  const answersRef = useRef(answers);
  answersRef.current = answers;
  const expired = useRef(false);
  const lastAnnounced = useRef<number | null>(null);
  const [announcement, setAnnouncement] = useState('');
  // A change counter per question: a save only clears the questions that did not change while it was in flight.
  const versions = useRef<Record<number, number>>({});
  const [retry, setRetry] = useState(0);
  const failing = useRef(false);

  // The question in view, for the map (the copper "now" marker); scrolling to one from the map.
  const listRef = useRef<HTMLOListElement>(null);
  const [current, setCurrent] = useState(0);
  useEffect(() => {
    const list = listRef.current;
    if (!list || typeof IntersectionObserver === 'undefined') return;
    const observer = new IntersectionObserver(
      (entries) => {
        const visible = entries.filter((entry) => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
        if (visible) setCurrent(Number((visible.target as HTMLElement).dataset.index ?? 0));
      },
      { rootMargin: '-30% 0px -55% 0px' },
    );
    list.querySelectorAll('li[data-index]').forEach((item) => observer.observe(item));
    return () => observer.disconnect();
  }, [attempt.questions.length]);
  const goTo = (questionId: number) => {
    const target = document.getElementById(`question-${questionId}`);
    if (!target) return;
    const offset = target.getBoundingClientRect().top + window.scrollY - 160;
    scrollPageTo(offset);
    target.querySelector<HTMLElement>('input, textarea')?.focus({ preventScroll: true });
  };

  const flush = useCallback(async (ids: number[]): Promise<boolean> => {
    if (ids.length === 0) return true;
    const payload: AnswerInput[] = ids.map((id) => {
      const question = attempt.questions.find((item) => item.id === id);
      const answer = answersRef.current[id] ?? { option_ids: [], text: '' };
      return question?.kind === 'text' ? { question_id: id, text: answer.text || null } : { question_id: id, option_ids: answer.option_ids };
    });
    const sent = Object.fromEntries(ids.map((id) => [id, versions.current[id] ?? 0]));
    setSaveState('saving');
    try {
      await attemptsApi.saveAnswers(attempt.id, payload);
      setDirty((current) => {
        const left = current.filter((id) => !(id in sent) || (versions.current[id] ?? 0) !== sent[id]);
        setSaveState(left.length === 0 ? 'saved' : 'pending');
        return left;
      });
      failing.current = false;
      return true;
    } catch (error) {
      setSaveState('failed');
      if (!failing.current) toast.show('error', describeError(error, 'تعذّر حفظ إجاباتك. سنعيد المحاولة تلقائياً.'));
      failing.current = true;
      window.setTimeout(() => setRetry((value) => value + 1), RETRY_DELAY_MS);
      return false;
    }
  }, [attempt, toast]);

  // Save shortly after the student stops changing answers.
  useEffect(() => {
    if (dirty.length === 0) return;
    setSaveState((current) => (current === 'saving' ? current : 'pending'));
    const timer = window.setTimeout(() => void flush(dirty), SAVE_DELAY_MS);
    return () => window.clearTimeout(timer);
  }, [dirty, answers, flush, retry]);

  // The countdown; at zero the server has already closed the attempt, so read it back.
  useEffect(() => {
    const timer = window.setInterval(() => {
      const left = Math.max(0, Math.round((endsAt.current - Date.now()) / 1000));
      setRemaining(left);
      for (const mark of [300, 60]) {
        if (left <= mark && left > mark - 2 && lastAnnounced.current !== mark) {
          lastAnnounced.current = mark;
          setAnnouncement(mark === 300 ? 'بقيت خمس دقائق.' : 'بقيت دقيقة واحدة.');
        }
      }
      if (left === 0 && !expired.current) {
        expired.current = true;
        toast.show('success', 'انتهى الوقت وسُلّمت إجاباتك تلقائياً.');
        onExpired();
      }
    }, 1000);
    return () => window.clearInterval(timer);
  }, [onExpired, toast]);

  // Warn before leaving with unsaved answers.
  useEffect(() => {
    if (dirty.length === 0) return;
    const warn = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  const change = (question: AttemptQuestion, next: { option_ids?: number[]; text?: string }) => {
    versions.current[question.id] = (versions.current[question.id] ?? 0) + 1;
    setAnswers((current) => ({ ...current, [question.id]: { ...(current[question.id] ?? { option_ids: [], text: '' }), ...next } }));
    setDirty((current) => (current.includes(question.id) ? [...current] : [...current, question.id]));
  };

  const upload = async () => {
    if (files.length === 0) return;
    const saved = await uploading.run(() => attemptsApi.addFiles(attempt.id, files));
    if (saved) {
      setAttempt(saved);
      setFiles([]);
      toast.show('success', 'رُفعت أوراق الإجابة.');
    }
  };

  const removeFile = async (id: number) => {
    setRemoving((current) => [...current, id]);
    try {
      await attachmentsApi.remove(id);
      setAttempt((current) => ({ ...current, attachments: current.attachments.filter((file) => file.id !== id) }));
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر حذف الملف.'));
    } finally {
      setRemoving((current) => current.filter((item) => item !== id));
    }
  };

  const unanswered = attempt.questions.filter((question) => {
    const answer = answers[question.id];
    return question.kind === 'text' ? !answer?.text.trim() : (answer?.option_ids.length ?? 0) === 0;
  }).length;

  const handIn = async () => {
    if (!(await flush(dirty))) throw new Error('save failed');
    const finished = await attemptsApi.submit(attempt.id);
    onFinished(finished);
  };

  const low = remaining <= 300;
  const total = Math.max(1, attempt.exam.duration_minutes ? attempt.exam.duration_minutes * 60 : Math.round((Date.parse(attempt.deadline_at) - Date.parse(attempt.started_at)) / 1000));
  const answeredCount = attempt.questions.length - unanswered;
  const isAnswered = (question: AttemptQuestion) => {
    const answer = answers[question.id];
    return question.kind === 'text' ? Boolean(answer?.text.trim()) : (answer?.option_ids.length ?? 0) > 0;
  };
  const SaveIcon = saveState === 'saving' ? LoaderCircle : saveState === 'failed' ? CloudOff : saveState === 'pending' ? PencilLine : CloudCheck;

  return (
    <div className={styles.attempt}>
      <div className={styles.focusBar}>
        <div className={styles.timerBlock}>
          <span className={styles.timerLabel}>الوقت المتبقي</span>
          <span className={cx(styles.timer, low && styles.timerLow)} role="timer" aria-label={`الوقت المتبقي ${clock(remaining)}`}>
            <bdi dir="ltr">{clock(remaining)}</bdi>
          </span>
        </div>
        {attempt.questions.length > 0 ? (
          <div className={styles.progressBlock}>
            <span className={styles.timerLabel}>
              أجبت عن <bdi dir="ltr">{answeredCount}</bdi> من <bdi dir="ltr">{attempt.questions.length}</bdi>
            </span>
            <span className={styles.progressTrack} aria-hidden="true">
              <span className={styles.progressFill} style={{ inlineSize: `${(answeredCount / attempt.questions.length) * 100}%` }} />
            </span>
          </div>
        ) : null}
        <span className={cx(styles.saveState, saveState === 'failed' && styles.saveFailed)} aria-live="polite">
          <SaveIcon size={16} strokeWidth={1.75} aria-hidden="true" className={saveState === 'saving' ? styles.spin : undefined} />
          {saveState === 'saving' ? 'جارٍ الحفظ…' : saveState === 'pending' ? 'تغييرات لم تُحفظ بعد' : saveState === 'failed' ? 'تعذّر الحفظ — تحقق من اتصالك' : 'إجاباتك محفوظة'}
        </span>
        <Button icon={Send} onClick={() => setConfirming(true)}>
          سلّم الامتحان
        </Button>
        <span className={styles.timeTrack} aria-hidden="true">
          <span className={cx(styles.timeFill, low && styles.timeFillLow)} style={{ inlineSize: `${Math.min(100, (remaining / total) * 100)}%` }} />
        </span>
      </div>
      <span className="visually-hidden" aria-live="assertive">
        {announcement}
      </span>
      {low ? <Alert tone="warning">اقترب انتهاء الوقت. يُسلَّم الامتحان تلقائياً عند الصفر.</Alert> : null}

      <div className={cx(styles.attemptLayout, attempt.questions.length === 0 && styles.attemptSingle)}>
        <div className={styles.attemptMain}>
          {attempt.exam.instructions || attempt.exam.attachments.length > 0 ? (
            <section className={styles.paper} aria-labelledby="exam-paper-title">
              <h2 id="exam-paper-title" className={styles.blockTitle}>
                التعليمات وورقة الامتحان
              </h2>
              {attempt.exam.instructions ? <p className={page.preserved}>{attempt.exam.instructions}</p> : null}
              <AttachmentList label="ورقة الامتحان" files={attempt.exam.attachments} />
            </section>
          ) : null}
          {attempt.questions.length > 0 ? (
            <ol ref={listRef} className={styles.questions} aria-label="الأسئلة">
              {attempt.questions.map((question, index) => (
                <li key={question.id} id={`question-${question.id}`} data-index={index} className={cx(styles.questionCard, isAnswered(question) && styles.questionAnswered)}>
                  <QuestionInputView question={question} index={index} value={answers[question.id] ?? { option_ids: [], text: '' }} onChange={(next) => change(question, next)} />
                </li>
              ))}
            </ol>
          ) : null}
          <section className={styles.paper} aria-labelledby="answer-sheets-title">
            <h2 id="answer-sheets-title" className={styles.blockTitle}>
              أوراق الإجابة
            </h2>
            <p className={page.muted}>{attempt.questions.length === 0 ? 'اكتب إجاباتك على ورق ثم ارفع صورها أو ملف PDF.' : 'اختياري: ارفع صوراً أو ملفات إن طلب المدرّس ذلك.'}</p>
            {uploading.formError ? <Alert tone="error">{uploading.formError}</Alert> : null}
            <AttachmentList label="أوراق إجابتي" files={attempt.attachments} onRemove={(file) => void removeFile(file.id)} removingIds={removing} />
            <FormField label="أضف ملفات" error={fileError || uploading.fieldErrors.attachments}>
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
                  maxFiles={MAX_FILES - attempt.attachments.length}
                  onReject={setFileError}
                  disabled={uploading.saving}
                />
              )}
            </FormField>
            <div>
              <Button variant="secondary" icon={Upload} onClick={() => void upload()} loading={uploading.saving} disabled={files.length === 0}>
                ارفع الملفات
              </Button>
            </div>
          </section>
        </div>
        {attempt.questions.length > 0 ? (
          <nav className={styles.map} aria-label="خريطة الأسئلة">
            <h2 className={styles.blockTitle}>الأسئلة</h2>
            <ol className={styles.mapList}>
              {attempt.questions.map((question, index) => {
                const answered = isAnswered(question);
                return (
                  <li key={question.id}>
                    <button
                      type="button"
                      className={cx(styles.mapItem, answered && styles.mapAnswered, current === index && styles.mapCurrent)}
                      aria-label={`السؤال ${index + 1}${answered ? '، أُجيب' : '، بلا إجابة'}`}
                      aria-current={current === index ? 'step' : undefined}
                      onClick={() => goTo(question.id)}
                    >
                      <bdi dir="ltr">{index + 1}</bdi>
                    </button>
                  </li>
                );
              })}
            </ol>
            <p className={styles.mapLegend}>
              <span className={cx(styles.legendSwatch, styles.mapAnswered)} aria-hidden="true" /> أُجيب
              <span className={styles.legendSwatch} aria-hidden="true" /> بلا إجابة
            </p>
          </nav>
        ) : null}
      </div>
      <ConfirmDialog
        open={confirming}
        title="تسليم الامتحان"
        description={
          <p>
            {unanswered > 0 ? `بقي ${countOf(unanswered, NOUNS.question)} بلا إجابة. ` : 'أجبت عن كل الأسئلة. '}
            بعد التسليم لا يمكن تعديل إجاباتك.
          </p>
        }
        confirmLabel="سلّم الآن"
        successMessage="سُلّم الامتحان وأُبلغ المدرّس."
        onConfirm={handIn}
        onDone={() => setConfirming(false)}
        onClose={() => setConfirming(false)}
      />
    </div>
  );
}

function QuestionInputView({ question, index, value, onChange }: { question: AttemptQuestion; index: number; value: { option_ids: number[]; text: string }; onChange: (next: { option_ids?: number[]; text?: string }) => void }) {
  const legend = `السؤال ${index + 1}`;
  return (
    <fieldset className={styles.options}>
      <legend className={styles.questionHead}>
        <span className={styles.questionNumber} aria-hidden="true">
          <bdi dir="ltr">{index + 1}</bdi>
        </span>
        <span className="visually-hidden">{legend}</span>
        <span className={styles.questionMeta}>
          {QUESTION_KIND[question.kind]}، {pointsOf(question.points)}
        </span>
      </legend>
      <p className={cx(page.preserved, styles.questionBody)}>{question.body}</p>
      {question.kind === 'text' ? (
        <Textarea aria-label={`إجابة ${legend}`} rows={5} maxLength={20000} value={value.text} onChange={(event) => onChange({ text: event.target.value })} />
      ) : question.kind === 'single' ? (
        question.options.map((option) => (
          <label key={option.id} className={cx(styles.choice, value.option_ids.includes(option.id) && styles.choiceChosen)}>
            <input type="radio" name={`question-${question.id}`} checked={value.option_ids.includes(option.id)} onChange={() => onChange({ option_ids: [option.id] })} />
            <span className={styles.choiceText}>{option.body}</span>
          </label>
        ))
      ) : (
        question.options.map((option) => (
          <div key={option.id} className={cx(styles.choice, value.option_ids.includes(option.id) && styles.choiceChosen)}>
            <Checkbox
              label={option.body}
              checked={value.option_ids.includes(option.id)}
              onChange={(event) => onChange({ option_ids: event.target.checked ? [...value.option_ids, option.id] : value.option_ids.filter((id) => id !== option.id) })}
            />
          </div>
        ))
      )}
    </fieldset>
  );
}

function AttemptResult({ attempt }: { attempt: ExamAttempt }) {
  const published = attempt.score !== null;
  // Before publishing, a graded attempt reads as handed in: the student learns the result when it is published.
  const status = attempt.status === 'in_progress' ? ATTEMPT_STATUS.in_progress : published ? ATTEMPT_STATUS.graded : { label: 'سُلّم — بانتظار النتيجة', tone: 'neutral' as const };
  const ratio = published ? Number(attempt.score) / Math.max(1, Number(attempt.exam.max_score)) : 0;
  return (
    <div className={page.sections}>
      <section className={styles.result} aria-labelledby="exam-result-title">
        <div className={styles.resultHead}>
          <div className={page.cellStack}>
            <h2 id="exam-result-title" className={styles.blockTitle}>
              {published ? 'نتيجتك' : 'سُلّم امتحانك'}
            </h2>
            <span className={page.actionsRow}>
              <StatusChip tone={status.tone} label={status.label} />
              {attempt.submitted_at ? (
                <span className={page.muted}>
                  سُلّم في <bdi dir="ltr">{formatDateTime(attempt.submitted_at)}</bdi>
                </span>
              ) : null}
            </span>
          </div>
          {published ? (
            <span className={styles.score}>
              <bdi dir="ltr">
                {formatPoints(attempt.score)}
                <span className={styles.scoreMax}> / {formatPoints(attempt.exam.max_score)}</span>
              </bdi>
            </span>
          ) : null}
        </div>
        {published ? (
          <span className={styles.progressTrack} role="img" aria-label={`${Math.round(ratio * 100)}% من الدرجة القصوى`}>
            <span className={styles.progressFill} style={{ inlineSize: `${Math.min(100, ratio * 100)}%` }} />
          </span>
        ) : (
          <Alert tone="info">سلّمت الامتحان. تظهر النتيجة والإجابات الصحيحة عندما ينشرها المدرّس.</Alert>
        )}
        {published && attempt.feedback ? (
          <div className={styles.feedback}>
            <h3 className={styles.timerLabel}>ملاحظات المدرّس</h3>
            <p className={page.preserved}>{attempt.feedback}</p>
          </div>
        ) : null}
        <AttachmentList label="أوراق إجابتي" files={attempt.attachments} />
      </section>
      {attempt.questions.length > 0 ? (
        <Panel title="إجاباتي">
          <ol className={styles.questions}>
            {attempt.questions.map((question, index) => (
              <li key={question.id} className={styles.questionCard}>
                <AnswerReview question={question} index={index} viewer="student" />
              </li>
            ))}
          </ol>
        </Panel>
      ) : null}
    </div>
  );
}
