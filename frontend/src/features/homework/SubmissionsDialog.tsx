import { useState } from 'react';
import { CircleAlert, FileCheck2, Megaphone, Paperclip, RotateCw, UsersRound } from 'lucide-react';
import { homeworkApi } from '../../lib/api/learning';
import { describeLoadError } from '../../lib/api/messages';
import type { HomeworkAssignment, SubmissionRosterLine } from '../../lib/api/types';
import { formatCount, formatDateTime } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, EmptyState, StatusChip } from '../../components/ui/Display';
import { ConfirmDialog } from '../../components/ui/Records';
import page from '../../components/layout/Page.module.css';
import { GradeDialog } from './GradeDialog';
import { countOf, NOUNS, formatScore } from '../../lib/arabicCount';

interface SubmissionsDialogProps {
  assignment: HomeworkAssignment | null;
  onClose: () => void;
  onChanged: (assignment?: HomeworkAssignment) => void;
}

/** Every student of the group with their submission (or none yet), grading, and publishing the results. */
export function SubmissionsDialog({ assignment, onClose, onChanged }: SubmissionsDialogProps) {
  const [publishing, setPublishing] = useState(false);
  const [published, setPublished] = useState<number[]>([]);
  const isPublished = assignment !== null && (assignment.results_published || published.includes(assignment.id));

  return (
    <>
      <Dialog
        open={assignment !== null}
        title={`حلول «${assignment?.title ?? ''}»`}
        size="wide"
        onClose={onClose}
        footer={
          <>
            <Button variant="secondary" onClick={onClose}>
              إغلاق
            </Button>
            {assignment && !isPublished ? (
              <Button icon={Megaphone} onClick={() => setPublishing(true)}>
                انشر النتائج
              </Button>
            ) : null}
          </>
        }
      >
        {assignment ? <SubmissionsBody assignment={assignment} published={isPublished} onGraded={() => onChanged()} /> : null}
      </Dialog>
      <ConfirmDialog
        open={publishing}
        title="نشر النتائج"
        description={<p>سيرى طلاب «{assignment?.title}» درجاتهم وملاحظاتك، ويصل إشعار لكل من صُحّح حلّه. ما تصحّحه بعد النشر يظهر للطالب مباشرة.</p>}
        confirmLabel="انشر النتائج"
        successMessage="نُشرت النتائج وأُبلغ الطلاب."
        onConfirm={async () => {
          if (!assignment) return;
          const saved = await homeworkApi.publish(assignment.id);
          setPublished((current) => [...current, saved.id]);
          onChanged(saved);
        }}
        onDone={() => setPublishing(false)}
        onClose={() => setPublishing(false)}
      />
    </>
  );
}

function SubmissionsBody({ assignment, published, onGraded }: { assignment: HomeworkAssignment; published: boolean; onGraded: () => void }) {
  const roster = useResource((signal) => homeworkApi.submissions(assignment.id, signal), `submissions-${assignment.id}`);
  const [grading, setGrading] = useState<SubmissionRosterLine | null>(null);
  const lines = roster.data ?? [];
  const handedIn = lines.filter((line) => line.submission !== null).length;
  const graded = lines.filter((line) => line.submission?.graded_at).length;

  const columns: Column<SubmissionRosterLine>[] = [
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
      key: 'state',
      header: 'الحالة',
      cell: (row) =>
        !row.submission ? (
          <StatusChip tone="neutral" label="لم يُسلّم" />
        ) : row.submission.graded_at ? (
          <StatusChip tone="success" label="مصحّح" />
        ) : (
          <StatusChip tone={row.submission.is_late ? 'warning' : 'neutral'} label={row.submission.is_late ? 'سُلّم متأخراً' : 'بانتظار التصحيح'} />
        ),
    },
    { key: 'submitted', header: 'وقت التسليم', numeric: true, hideOnMobile: true, cell: (row) => (row.submission ? <bdi dir="ltr">{formatDateTime(row.submission.submitted_at)}</bdi> : '—') },
    {
      key: 'files',
      header: 'الملفات',
      numeric: true,
      hideOnMobile: true,
      cell: (row) =>
        row.submission?.attachments && row.submission.attachments.length > 0 ? (
          <span className={page.actionsRow}>
            <Paperclip size={16} strokeWidth={1.75} aria-hidden="true" />
            <bdi dir="ltr">{formatCount(row.submission.attachments.length)}</bdi>
          </span>
        ) : (
          '—'
        ),
    },
    {
      key: 'score',
      header: 'الدرجة',
      numeric: true,
      cell: (row) => (row.submission?.score ? <bdi dir="ltr">{formatScore(row.submission.score, assignment.max_score)}</bdi> : '—'),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.submission ? (
          <Button variant="secondary" icon={FileCheck2} onClick={() => setGrading(row)}>
            {row.submission.graded_at ? 'إعادة التصحيح' : 'افتح وصحّح'}
          </Button>
        ) : null,
    },
  ];

  return (
    <div className={page.stack}>
      {roster.data ? (
        <Alert tone={published ? 'success' : 'info'} title={published ? 'النتائج منشورة' : 'النتائج غير منشورة بعد'}>
          {`سلّم ${formatCount(handedIn)} من ${countOf(lines.length, NOUNS.student)}، وصُحّح ${formatCount(graded)}. `}
          {published ? 'يرى الطلاب درجاتهم، وما تصحّحه الآن يصلهم مباشرة.' : 'لا يرى الطلاب الدرجات حتى تنشر النتائج.'}
        </Alert>
      ) : null}
      <DataTable
        caption="الحلول"
        columns={columns}
        rows={lines}
        rowKey={(row) => String(row.student.id)}
        status={roster.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الحلول" description={describeLoadError(roster.error)} action={<Button variant="secondary" icon={RotateCw} onClick={roster.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={UsersRound} title="لا يوجد طلاب في المجموعة بعد." />}
      />
      <GradeDialog
        open={grading !== null}
        submission={grading?.submission ?? null}
        studentName={grading?.student.full_name ?? ''}
        maxScore={assignment.max_score}
        published={published}
        onClose={() => setGrading(null)}
        onSaved={(saved) => {
          roster.setData(lines.map((line) => (line.submission?.id === saved.id ? { ...line, submission: { ...line.submission, ...saved } } : line)));
          setGrading(null);
          onGraded();
        }}
      />
    </div>
  );
}
