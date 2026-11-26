import { useState } from 'react';
import { Link } from 'react-router-dom';
import { CircleAlert, ClipboardCheck, ClipboardList, Download, FileCheck2, RotateCw, Send } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { homeworkApi } from '../../lib/api/learning';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { HomeworkAssignment, HomeworkState, HomeworkSubmission } from '../../lib/api/types';
import { formatCount, formatDateTime } from '../../lib/format';
import { HOMEWORK_STATE } from '../../lib/labels';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button, IconButton } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip } from '../../components/ui/Display';
import { Tabs } from '../../components/ui/Tabs';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { GradeDialog } from './GradeDialog';
import { SubmitHomeworkDialog } from './SubmitHomeworkDialog';

/** Screen: the grading queue for a teacher, «my homework» across groups for a student. */
export function HomeworkPage() {
  const { perspective } = useAuth();
  return perspective === 'student' ? <StudentHomework /> : <GradingQueue />;
}

function useDownload() {
  const toast = useToast();
  return async (path: string | null) => {
    if (!path) return;
    try {
      await homeworkApi.download(path);
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل الملف. أعد المحاولة.'));
    }
  };
}

function GradingQueue() {
  const download = useDownload();
  const [grading, setGrading] = useState<HomeworkSubmission | null>(null);
  const list = useKeyset<HomeworkSubmission>((afterId, signal) => homeworkApi.gradingQueue(undefined, afterId, signal), 'grading-queue');

  const columns: Column<HomeworkSubmission>[] = [
    {
      key: 'student',
      header: 'الطالب',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.student?.full_name}</span>
          <bdi dir="ltr" className={page.secondaryLine}>{row.student?.student_number}</bdi>
        </span>
      ),
    },
    {
      key: 'assignment',
      header: 'الوظيفة',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.assignment?.title}</span>
          {row.assignment?.group ? (
            <Link to={`/groups/${row.assignment.group.id}?tab=homework`} className={page.secondaryLine}>
              {row.assignment.group.name}
            </Link>
          ) : null}
        </span>
      ),
    },
    {
      key: 'submitted',
      header: 'وقت التسليم',
      numeric: true,
      cell: (row) => (
        <span className={page.cellStack}>
          <bdi dir="ltr">{formatDateTime(row.submitted_at)}</bdi>
          {row.is_late ? <StatusChip tone="warning" label="متأخر" /> : null}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <span className={page.actionsRow}>
          {row.download_path ? <IconButton icon={Download} label={`تنزيل حل ${row.student?.full_name ?? ''}`} onClick={() => void download(row.download_path)} /> : null}
          <Button variant="secondary" icon={FileCheck2} onClick={() => setGrading(row)}>
            صحّح
          </Button>
        </span>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="الوظائف" description="الحلول التي تنتظر التصحيح في مجموعاتك، الأقدم أولاً." breadcrumbs={[{ label: 'الوظائف' }]} />
      <Panel>
        <DataTable
          caption="طابور التصحيح"
          columns={columns}
          rows={list.items}
          rowKey={(row) => String(row.id)}
          status={list.status}
          errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الحلول" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
          emptyState={<EmptyState icon={ClipboardCheck} title="لا توجد حلول بانتظار التصحيح." description="ستظهر هنا الحلول الجديدة فور تسليمها." />}
          footer={{
            hasMore: list.hasMore,
            loadingMore: list.loadingMore,
            loadMoreFailed: Boolean(list.loadMoreError),
            onLoadMore: list.loadMore,
            countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'حل بانتظار التصحيح' : 'حلول بانتظار التصحيح'}`,
          }}
        />
      </Panel>
      <GradeDialog
        open={grading !== null}
        submission={grading}
        studentName={grading?.student?.full_name ?? ''}
        maxScore={grading?.assignment?.max_score ?? null}
        onClose={() => setGrading(null)}
        onSaved={(saved) => {
          list.update((items) => items.filter((item) => item.id !== saved.id));
          setGrading(null);
        }}
      />
    </>
  );
}

type StateFilter = 'all' | HomeworkState;

function StudentHomework() {
  const download = useDownload();
  const [state, setState] = useState<StateFilter>('pending');
  const [submitting, setSubmitting] = useState<HomeworkAssignment | null>(null);
  const list = useKeyset<HomeworkAssignment>((afterId, signal) => homeworkApi.mine(state === 'all' ? undefined : state, afterId, signal), `my-homework-${state}`);

  const columns: Column<HomeworkAssignment>[] = [
    {
      key: 'title',
      header: 'الوظيفة',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.title}</span>
          {row.group ? (
            <Link to={`/groups/${row.group.id}?tab=homework`} className={page.secondaryLine}>
              {row.group.name}
            </Link>
          ) : null}
        </span>
      ),
    },
    { key: 'due', header: 'موعد التسليم', numeric: true, cell: (row) => <bdi dir="ltr">{formatDateTime(row.due_at)}</bdi> },
    { key: 'state', header: 'الحالة', cell: (row) => (row.my_state ? <StatusChip tone={HOMEWORK_STATE[row.my_state].tone} label={HOMEWORK_STATE[row.my_state].label} /> : null) },
    {
      key: 'grade',
      header: 'الدرجة',
      numeric: true,
      cell: (row) =>
        row.my_submission?.graded_at ? (
          <span className={page.cellStack}>
            <bdi dir="ltr">{row.my_submission.score !== null ? (row.max_score ? `${row.my_submission.score} / ${row.max_score}` : row.my_submission.score) : '—'}</bdi>
            {row.my_submission.feedback ? <span className={page.secondaryLine}>{row.my_submission.feedback}</span> : null}
          </span>
        ) : (
          '—'
        ),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <span className={page.actionsRow}>
          {row.download_path ? <IconButton icon={Download} label={`تنزيل مرفق ${row.title}`} onClick={() => void download(row.download_path)} /> : null}
          {row.is_open && row.my_state !== 'graded' ? (
            <Button variant="secondary" icon={Send} onClick={() => setSubmitting(row)}>
              {row.my_submission ? 'عدّل الحل' : 'سلّم الحل'}
            </Button>
          ) : null}
        </span>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="وظائفي" description="وظائف كل مجموعاتك وحالة كل منها." breadcrumbs={[{ label: 'وظائفي' }]} />
      <Panel>
        <div className={page.stack}>
          <Tabs
            label="تصفية الوظائف"
            idPrefix="my-homework"
            value={state}
            onChange={setState}
            items={[
              { key: 'pending', label: 'بانتظار التسليم' },
              { key: 'submitted', label: 'مُسلّمة' },
              { key: 'graded', label: 'مصحّحة' },
              { key: 'missed', label: 'فائتة' },
              { key: 'all', label: 'الكل' },
            ]}
          />
          <div id="my-homework-panel" role="tabpanel" aria-labelledby={`my-homework-tab-${state}`}>
            <DataTable
              caption="وظائفي"
              columns={columns}
              rows={list.items}
              rowKey={(row) => String(row.id)}
              status={list.status}
              errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الوظائف" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
              emptyState={<EmptyState icon={ClipboardList} title={state === 'pending' ? 'لا توجد وظائف بانتظار التسليم.' : 'لا توجد وظائف بهذه الحالة.'} />}
              footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore }}
            />
          </div>
        </div>
      </Panel>
      <SubmitHomeworkDialog
        open={submitting !== null}
        assignment={submitting}
        onClose={() => setSubmitting(null)}
        onSaved={() => {
          setSubmitting(null);
          list.reload();
        }}
      />
    </>
  );
}
