import { useState } from 'react';
import { CircleAlert, FileCheck2, Megaphone, RotateCw, UsersRound } from 'lucide-react';
import { examsApi } from '../../lib/api/learning';
import { describeLoadError } from '../../lib/api/messages';
import type { AttemptRosterLine, Exam } from '../../lib/api/types';
import { formatCount, formatDateTime } from '../../lib/format';
import { ATTEMPT_STATUS } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, EmptyState, StatusChip } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import { AttemptGradeDialog } from './AttemptGradeDialog';
import { countOf, NOUNS, formatScore } from '../../lib/arabicCount';

interface AttemptsDialogProps {
  exam: Exam | null;
  onClose: () => void;
  onPublish: (exam: Exam) => void;
  onChanged: () => void;
}

/** Every student of the group and where their online exam stands; open an attempt to read and grade it. */
export function AttemptsDialog({ exam, onClose, onPublish, onChanged }: AttemptsDialogProps) {
  return (
    <Dialog
      open={exam !== null}
      title={`محاولات «${exam?.title ?? ''}»`}
      size="wide"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            إغلاق
          </Button>
          {exam && !exam.results_published ? (
            <Button icon={Megaphone} onClick={() => onPublish(exam)}>
              انشر النتائج
            </Button>
          ) : null}
        </>
      }
    >
      {exam ? <AttemptsBody exam={exam} onChanged={onChanged} /> : null}
    </Dialog>
  );
}

function AttemptsBody({ exam, onChanged }: { exam: Exam; onChanged: () => void }) {
  const roster = useResource((signal) => examsApi.attempts(exam.id, signal), `attempts-${exam.id}`);
  const [grading, setGrading] = useState<AttemptRosterLine | null>(null);
  const lines = roster.data ?? [];
  const handedIn = lines.filter((line) => line.attempt && line.attempt.status !== 'in_progress').length;
  const graded = lines.filter((line) => line.attempt?.status === 'graded').length;

  const columns: Column<AttemptRosterLine>[] = [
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
      key: 'status',
      header: 'الحالة',
      cell: (row) => (row.attempt ? <StatusChip tone={ATTEMPT_STATUS[row.attempt.status].tone} label={ATTEMPT_STATUS[row.attempt.status].label} /> : <StatusChip tone="neutral" label="لم يبدأ" />),
    },
    { key: 'submitted', header: 'وقت التسليم', numeric: true, hideOnMobile: true, cell: (row) => (row.attempt?.submitted_at ? <bdi dir="ltr">{formatDateTime(row.attempt.submitted_at)}</bdi> : '—') },
    { key: 'score', header: 'الدرجة', numeric: true, cell: (row) => (row.attempt?.score ? <bdi dir="ltr">{formatScore(row.attempt.score, exam.max_score)}</bdi> : '—') },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.attempt && row.attempt.status !== 'in_progress' ? (
          <Button variant="secondary" icon={FileCheck2} onClick={() => setGrading(row)}>
            {row.attempt.status === 'graded' ? 'راجع التصحيح' : 'افتح وصحّح'}
          </Button>
        ) : null,
    },
  ];

  return (
    <div className={page.stack}>
      {roster.data ? (
        <Alert tone={exam.results_published ? 'success' : 'info'} title={exam.results_published ? 'النتائج منشورة' : 'النتائج غير منشورة بعد'}>
          {`سلّم ${formatCount(handedIn)} من ${countOf(lines.length, NOUNS.student)}، وصُحّح ${formatCount(graded)}. `}
          {exam.results_published ? 'ما تصحّحه الآن يصل الطالب مباشرة.' : 'لا يرى الطلاب نتائجهم حتى تنشرها.'}
        </Alert>
      ) : null}
      <DataTable
        caption="المحاولات"
        columns={columns}
        rows={lines}
        rowKey={(row) => String(row.student.id)}
        status={roster.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل المحاولات" description={describeLoadError(roster.error)} action={<Button variant="secondary" icon={RotateCw} onClick={roster.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={UsersRound} title="لا يوجد طلاب في المجموعة بعد." />}
      />
      <AttemptGradeDialog
        attemptId={grading?.attempt?.id ?? null}
        studentName={grading?.student.full_name ?? ''}
        onClose={() => setGrading(null)}
        onSaved={() => {
          roster.reload();
          onChanged();
        }}
      />
    </div>
  );
}
