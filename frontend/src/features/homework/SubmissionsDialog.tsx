import { useState } from 'react';
import { CircleAlert, Download, FileCheck2, RotateCw, UsersRound } from 'lucide-react';
import { homeworkApi } from '../../lib/api/learning';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { HomeworkAssignment, HomeworkSubmission, SubmissionRosterLine } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { Button, IconButton } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { Dialog } from '../../components/ui/Dialog';
import { EmptyState, StatusChip } from '../../components/ui/Display';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { GradeDialog } from './GradeDialog';

/** Every student of the group with their submission (or none yet), downloads and grading. */
export function SubmissionsDialog({ assignment, onClose, onGraded }: { assignment: HomeworkAssignment | null; onClose: () => void; onGraded: () => void }) {
  return (
    <Dialog open={assignment !== null} title={`حلول «${assignment?.title ?? ''}»`} size="wide" onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>إغلاق</Button>}>
      {assignment ? <SubmissionsBody assignment={assignment} onGraded={onGraded} /> : null}
    </Dialog>
  );
}

function SubmissionsBody({ assignment, onGraded }: { assignment: HomeworkAssignment; onGraded: () => void }) {
  const toast = useToast();
  const roster = useResource((signal) => homeworkApi.submissions(assignment.id, signal), `submissions-${assignment.id}`);
  const [grading, setGrading] = useState<SubmissionRosterLine | null>(null);

  const download = async (submission: HomeworkSubmission) => {
    if (!submission.download_path) return;
    try {
      await homeworkApi.download(submission.download_path);
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل الملف. أعد المحاولة.'));
    }
  };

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
      key: 'score',
      header: 'الدرجة',
      numeric: true,
      cell: (row) => (row.submission?.score ? <bdi dir="ltr">{assignment.max_score ? `${row.submission.score} / ${assignment.max_score}` : row.submission.score}</bdi> : '—'),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.submission ? (
          <span className={page.actionsRow}>
            {row.submission.download_path ? <IconButton icon={Download} label={`تنزيل حل ${row.student.full_name}`} onClick={() => row.submission && void download(row.submission)} /> : null}
            <Button variant="secondary" icon={FileCheck2} onClick={() => setGrading(row)}>
              {row.submission.graded_at ? 'إعادة التصحيح' : 'صحّح'}
            </Button>
          </span>
        ) : null,
    },
  ];

  return (
    <>
      <DataTable
        caption="الحلول"
        columns={columns}
        rows={roster.data ?? []}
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
        onClose={() => setGrading(null)}
        onSaved={(saved) => {
          roster.setData((roster.data ?? []).map((line) => (line.submission?.id === saved.id ? { ...line, submission: { ...line.submission, ...saved } } : line)));
          setGrading(null);
          onGraded();
        }}
      />
    </>
  );
}
