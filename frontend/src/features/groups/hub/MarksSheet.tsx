import { useEffect, useMemo, useState } from 'react';
import { CircleAlert, History, Pencil, RotateCw, Save, UsersRound } from 'lucide-react';
import { examsApi, type MarkEntry } from '../../../lib/api/learning';
import { describeLoadError, nestedFieldErrors } from '../../../lib/api/messages';
import type { Exam, ExamMark, MarkRosterLine } from '../../../lib/api/types';
import { useResource } from '../../../lib/useKeyset';
import { useSubmission } from '../../../components/forms/useSubmission';
import { Button } from '../../../components/ui/Button';
import { Checkbox } from '../../../components/ui/Checkbox';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { Dialog } from '../../../components/ui/Dialog';
import { Alert, EmptyState, StatusChip } from '../../../components/ui/Display';
import { FormField } from '../../../components/ui/FormField';
import { Textarea, TextInput } from '../../../components/ui/Input';
import { useToast } from '../../../components/ui/Toast';
import page from '../../../components/layout/Page.module.css';
import { CorrectionHistory } from './CorrectionHistory';
import { formatScore } from '../../../lib/arabicCount';

const SCORE = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;

interface Draft {
  score: string;
  absent: boolean;
}

/**
 * The bulk marks grid of one exam: an input per student without a mark, saved together; recorded marks are shown
 * read-only with «تصحيح» (a reason is required) and their history.
 */
export function MarksSheet({ exam, onClose, onChanged }: { exam: Exam | null; onClose: () => void; onChanged: () => void }) {
  return (
    <Dialog open={exam !== null} title={`درجات «${exam?.title ?? ''}»`} description={exam ? `الدرجة القصوى ${exam.max_score}` : undefined} size="wide" onClose={onClose}>
      {exam ? <MarksBody exam={exam} onChanged={onChanged} /> : null}
    </Dialog>
  );
}

function MarksBody({ exam, onChanged }: { exam: Exam; onChanged: () => void }) {
  const toast = useToast();
  const roster = useResource((signal) => examsApi.marks(exam.id, signal), `marks-${exam.id}`);
  const [drafts, setDrafts] = useState<Record<number, Draft>>({});
  const [rowErrors, setRowErrors] = useState<Record<number, string>>({});
  const [correcting, setCorrecting] = useState<MarkRosterLine | null>(null);
  const [history, setHistory] = useState<ExamMark | null>(null);
  const submission = useSubmission();
  const historyId = history?.id ?? 0;
  const loadHistory = useMemo(() => (signal: AbortSignal) => examsApi.corrections(historyId, signal), [historyId]);

  const draftOf = (studentId: number): Draft => drafts[studentId] ?? { score: '', absent: false };
  const setDraft = (studentId: number, next: Partial<Draft>) => {
    setDrafts((current) => ({ ...current, [studentId]: { ...draftOf(studentId), ...next } }));
    setRowErrors((current) => ({ ...current, [studentId]: '' }));
  };

  const save = async () => {
    const lines = (roster.data ?? []).filter((line) => line.mark === null);
    const entries: MarkEntry[] = [];
    const problems: Record<number, string> = {};
    for (const line of lines) {
      const draft = draftOf(line.student.id);
      if (draft.absent) entries.push({ student_id: line.student.id, score: null, is_absent: true });
      else if (draft.score.trim()) {
        if (!SCORE.test(draft.score.trim())) problems[line.student.id] = 'درجة غير صحيحة.';
        else if (Number(draft.score) > Number(exam.max_score)) problems[line.student.id] = `لا تتجاوز ${exam.max_score}.`;
        else entries.push({ student_id: line.student.id, score: draft.score.trim(), is_absent: false });
      }
    }
    setRowErrors(problems);
    if (Object.keys(problems).length > 0) return;
    if (entries.length === 0) {
      submission.setFormError('أدخل درجة طالب واحد على الأقل أو حدّده غائباً.');
      return;
    }
    const saved = await submission.run(
      () => examsApi.record(exam.id, entries),
      (error) => {
        // A 422 names rows by their position in the request (marks.N.score); show each next to its student.
        const nested = nestedFieldErrors(error, 'marks.');
        const byStudent: Record<number, string> = {};
        for (const [key, message] of Object.entries(nested)) {
          const entry = entries[Number(key.split('.')[1])];
          if (entry) byStudent[entry.student_id] = message;
        }
        setRowErrors(byStudent);
        return Object.keys(byStudent).length > 0;
      },
    );
    if (saved) {
      roster.setData(saved);
      setDrafts({});
      toast.show('success', 'حُفظت الدرجات وأُبلغ الطلاب.');
      onChanged();
    }
  };

  const columns: Column<MarkRosterLine>[] = [
    {
      key: 'student',
      header: 'الطالب',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.student.full_name}</span>
          <bdi dir="ltr" className={page.secondaryLine}>{row.student.student_number}</bdi>
        </span>
      ),
    },
    {
      key: 'mark',
      header: 'الدرجة',
      cell: (row) => {
        if (row.mark) {
          return row.mark.is_absent ? <StatusChip tone="error" label="غائب" /> : <bdi dir="ltr">{formatScore(row.mark.score, exam.max_score)}</bdi>;
        }
        const draft = draftOf(row.student.id);
        return (
          <span className={page.actionsRow}>
            <span className={page.cellStack}>
              <TextInput
                aria-label={`درجة ${row.student.full_name}`}
                aria-invalid={rowErrors[row.student.id] ? true : undefined}
                inputMode="decimal"
                dir="ltr"
                value={draft.score}
                disabled={draft.absent}
                placeholder={`من ${exam.max_score}`}
                onChange={(event) => setDraft(row.student.id, { score: event.target.value })}
              />
              {rowErrors[row.student.id] ? <span className={page.secondaryLine} role="alert">{rowErrors[row.student.id]}</span> : null}
            </span>
            <Checkbox label="غائب" checked={draft.absent} onChange={(event) => setDraft(row.student.id, { absent: event.target.checked, score: '' })} />
          </span>
        );
      },
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.mark ? (
          <span className={page.actionsRow}>
            <Button variant="secondary" icon={Pencil} onClick={() => setCorrecting(row)}>
              تصحيح
            </Button>
            <Button variant="ghost" icon={History} onClick={() => setHistory(row.mark)}>
              السجل
            </Button>
          </span>
        ) : null,
    },
  ];

  if (roster.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الدرجات" description={describeLoadError(roster.error)} action={<Button variant="secondary" icon={RotateCw} onClick={roster.reload}>إعادة المحاولة</Button>} />;
  }
  const pending = (roster.data ?? []).some((line) => line.mark === null);

  return (
    <div className={page.stack}>
      {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
      <DataTable
        caption="رصد الدرجات"
        columns={columns}
        rows={roster.data ?? []}
        rowKey={(row) => String(row.student.id)}
        status={roster.status}
        skeletonRows={5}
        emptyState={<EmptyState icon={UsersRound} title="لا يوجد طلاب في المجموعة." />}
      />
      {pending ? (
        <div className={page.actionsRow}>
          <Button icon={Save} loading={submission.saving} onClick={() => void save()}>
            احفظ الدرجات
          </Button>
        </div>
      ) : null}
      <CorrectMarkDialog
        line={correcting}
        exam={exam}
        onClose={() => setCorrecting(null)}
        onSaved={(mark) => {
          roster.setData((roster.data ?? []).map((line) => (line.mark?.id === mark.id ? { ...line, mark } : line)));
          setCorrecting(null);
          onChanged();
        }}
      />
      <CorrectionHistory
        open={history !== null}
        title="سجل تصحيح الدرجة"
        load={loadHistory}
        cacheKey={`mark-history-${historyId}`}
        present={(value) => (value === null ? 'غائب' : value)}
        onClose={() => setHistory(null)}
      />
    </div>
  );
}

function CorrectMarkDialog({ line, exam, onClose, onSaved }: { line: MarkRosterLine | null; exam: Exam; onClose: () => void; onSaved: (mark: ExamMark) => void }) {
  const toast = useToast();
  const submission = useSubmission(['score', 'is_absent', 'reason']);
  const [score, setScore] = useState('');
  const [absent, setAbsent] = useState(false);
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = submission;

  useEffect(() => {
    if (!line?.mark) return;
    setScore(line.mark.score ?? '');
    setAbsent(line.mark.is_absent);
    setReason('');
    setErrors({});
    reset();
  }, [line, reset]);

  const submit = async () => {
    if (!line?.mark) return;
    const problems: Record<string, string> = {};
    if (!absent && (!SCORE.test(score) || Number(score) > Number(exam.max_score))) problems.score = `أدخل درجة من 0 إلى ${exam.max_score}.`;
    if (reason.trim().length < 3) problems.reason = 'اذكر سبب التصحيح.';
    setErrors(problems);
    if (Object.keys(problems).length > 0) return;
    const saved = await submission.run(() => examsApi.correct(line.mark!.id, { score: absent ? null : score, is_absent: absent, reason: reason.trim() }));
    if (saved) {
      toast.show('success', 'صُحّحت الدرجة وحُفظ السبب في السجل.');
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={line !== null}
      title={`تصحيح درجة ${line?.student.full_name ?? ''}`}
      busy={submission.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={submission.saving}>
            إلغاء
          </Button>
          <Button loading={submission.saving} onClick={() => void submit()}>
            احفظ التصحيح
          </Button>
        </>
      }
    >
      <div className={page.stack}>
        {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
        <FormField label={`الدرجة الجديدة من ${exam.max_score}`} required={!absent} error={errors.score ?? submission.fieldErrors.score}>
          {(control) => <TextInput {...control} inputMode="decimal" dir="ltr" value={score} disabled={absent} onChange={(event) => setScore(event.target.value)} />}
        </FormField>
        <Checkbox label="الطالب غائب عن الامتحان" checked={absent} onChange={(event) => setAbsent(event.target.checked)} />
        <FormField label="سبب التصحيح" required error={errors.reason ?? submission.fieldErrors.reason}>
          {(control) => <Textarea {...control} rows={3} maxLength={1000} value={reason} onChange={(event) => setReason(event.target.value)} />}
        </FormField>
      </div>
    </Dialog>
  );
}
