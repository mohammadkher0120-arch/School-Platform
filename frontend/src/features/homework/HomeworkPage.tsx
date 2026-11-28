import { useState } from 'react';
import { Link } from 'react-router-dom';
import { CircleAlert, ClipboardCheck, ClipboardList, FileCheck2, Paperclip, RotateCw, Send } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { homeworkApi } from '../../lib/api/learning';
import { describeLoadError } from '../../lib/api/messages';
import type { HomeworkAssignment, HomeworkState, HomeworkSubmission } from '../../lib/api/types';
import { formatCount, formatDateTime, parseInstant } from '../../lib/format';
import { HOMEWORK_STATE } from '../../lib/labels';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip } from '../../components/ui/Display';
import { Tabs } from '../../components/ui/Tabs';
import page from '../../components/layout/Page.module.css';
import { GradeDialog } from './GradeDialog';
import { HomeworkDetailsDialog } from './HomeworkDetailsDialog';
import { SubmitHomeworkDialog } from './SubmitHomeworkDialog';
import { countOf, NOUNS, formatScore, timeLeft } from '../../lib/arabicCount';

/** Screen: the grading queue for a teacher, «my homework» across groups for a student. */
export function HomeworkPage() {
  const { perspective } = useAuth();
  return perspective === 'student' ? <StudentHomework /> : <GradingQueue />;
}

function GradingQueue() {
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
          {row.attachments && row.attachments.length > 0 ? (
            <span className={page.secondaryLine}>
              <Paperclip size={14} strokeWidth={1.75} aria-hidden="true" /> {formatCount(row.attachments.length)}
            </span>
          ) : null}
          <Button variant="secondary" icon={FileCheck2} onClick={() => setGrading(row)}>
            افتح وصحّح
          </Button>
        </span>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="تصحيح الوظائف" description="الحلول التي تنتظر التصحيح في مجموعاتك، الأقدم أولاً. تنشر النتائج من تبويب «الوظائف» في صفحة المجموعة." breadcrumbs={[{ label: 'تصحيح الوظائف' }]} />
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
            countLabel: `${countOf(list.items.length, NOUNS.submission)} بانتظار التصحيح`,
          }}
        />
      </Panel>
      <GradeDialog
        open={grading !== null}
        submission={grading}
        studentName={grading?.student?.full_name ?? ''}
        maxScore={grading?.assignment?.max_score ?? null}
        published={grading?.assignment?.results_published ?? false}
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
  const [state, setState] = useState<StateFilter>('pending');
  const [submitting, setSubmitting] = useState<HomeworkAssignment | null>(null);
  const [details, setDetails] = useState<HomeworkAssignment | null>(null);
  const list = useKeyset<HomeworkAssignment>((afterId, signal) => homeworkApi.mine(state === 'all' ? undefined : state, afterId, signal), `my-homework-${state}`);

  const columns: Column<HomeworkAssignment>[] = [
    {
      key: 'title',
      header: 'الوظيفة',
      cell: (row) => (
        <span className={page.cellStack}>
          <button type="button" className={page.linkButton} onClick={() => setDetails(row)}>
            {row.title}
          </button>
          {row.group ? (
            <Link to={`/groups/${row.group.id}?tab=homework`} className={page.secondaryLine}>
              {row.group.name}
            </Link>
          ) : null}
        </span>
      ),
    },
    {
      key: 'due',
      header: 'موعد التسليم',
      cell: (row) => {
        const due = parseInstant(row.due_at);
        const left = row.my_state === 'pending' && due ? timeLeft(due) : null;
        return (
          <span className={page.cellStack}>
            <bdi dir="ltr" className={page.nowrap}>
              {formatDateTime(row.due_at)}
            </bdi>
            {left ? <span className={left.urgent ? page.urgentLine : page.secondaryLine}>{left.text}</span> : null}
          </span>
        );
      },
    },
    { key: 'state', header: 'الحالة', cell: (row) => (row.my_state ? <StatusChip tone={HOMEWORK_STATE[row.my_state].tone} label={HOMEWORK_STATE[row.my_state].label} /> : null) },
    {
      key: 'grade',
      header: 'الدرجة',
      numeric: true,
      cell: (row) =>
        row.my_state === 'graded' && row.my_submission ? (
          <span className={page.cellStack}>
            <bdi dir="ltr">{row.my_submission.score !== null ? formatScore(row.my_submission.score, row.max_score) : '—'}</bdi>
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
          {row.is_open && !row.my_submission?.is_locked ? (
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
      <HomeworkDetailsDialog assignment={details} onClose={() => setDetails(null)} />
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
