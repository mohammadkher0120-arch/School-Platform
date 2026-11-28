import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { CircleAlert, ClipboardCheck, FilePen, FileCheck2, RotateCw } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { examsApi } from '../../lib/api/learning';
import { describeLoadError } from '../../lib/api/messages';
import type { Exam, PendingAttempt } from '../../lib/api/types';
import { formatCount, formatDateTime } from '../../lib/format';
import { EXAM_MODE } from '../../lib/labels';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip, Tag } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import { AttemptGradeDialog } from './AttemptGradeDialog';
import { studentExamAction, studentExamState, studentScore } from './examStatus';
import { countOf, NOUNS } from '../../lib/arabicCount';

/** Screen: a student's exams across their groups; for a teacher, the online exams waiting to be graded. */
export function ExamsPage() {
  const { perspective } = useAuth();
  return perspective === 'student' ? <MyExams /> : <ExamGradingQueue />;
}

function MyExams() {
  const navigate = useNavigate();
  const list = useKeyset<Exam>((afterId, signal) => examsApi.mine(afterId, signal), 'my-exams');

  const columns: Column<Exam>[] = [
    {
      key: 'title',
      header: 'الامتحان',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.title}</span>
          <span className={page.actionsRow}>
            <Tag>{EXAM_MODE[row.mode]}</Tag>
            {row.group ? (
              <Link to={`/groups/${row.group.id}?tab=exams`} className={page.secondaryLine}>
                {row.group.name}
              </Link>
            ) : null}
          </span>
        </span>
      ),
    },
    {
      key: 'when',
      header: 'الموعد',
      numeric: true,
      cell: (row) =>
        row.mode === 'online' ? (
          <span className={page.cellStack}>
            <bdi dir="ltr">{formatDateTime(row.opens_at)}</bdi>
            <span className={page.secondaryLine}>{countOf(row.duration_minutes ?? 0, NOUNS.minute)}</span>
          </span>
        ) : (
          <bdi dir="ltr">{row.exam_date}</bdi>
        ),
    },
    {
      key: 'state',
      header: 'الحالة',
      cell: (row) => {
        const state = studentExamState(row);
        return <StatusChip tone={state.tone} label={state.label} />;
      },
    },
    { key: 'score', header: 'الدرجة', numeric: true, cell: (row) => (studentScore(row) ? <bdi dir="ltr">{studentScore(row)}</bdi> : '—') },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        studentExamAction(row) ? (
          <Button variant={row.is_open && !row.my_attempt?.submitted_at ? 'primary' : 'secondary'} icon={FilePen} onClick={() => navigate(`/exams/${row.id}`)}>
            {studentExamAction(row)}
          </Button>
        ) : null,
    },
  ];

  return (
    <>
      <PageHeader title="امتحاناتي" description="امتحانات مجموعاتك الإلكترونية والحضورية ونتائجها." breadcrumbs={[{ label: 'امتحاناتي' }]} />
      <Panel>
        <DataTable
          caption="امتحاناتي"
          columns={columns}
          rows={list.items}
          rowKey={(row) => String(row.id)}
          status={list.status}
          errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الامتحانات" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
          emptyState={<EmptyState icon={FilePen} title="لا توجد امتحانات بعد." description="تظهر هنا امتحانات مجموعاتك فور إضافتها." />}
          footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore }}
        />
      </Panel>
    </>
  );
}

function ExamGradingQueue() {
  const [grading, setGrading] = useState<PendingAttempt | null>(null);
  const list = useKeyset<PendingAttempt>((afterId, signal) => examsApi.pendingAttempts(undefined, afterId, signal), 'pending-attempts');

  const columns: Column<PendingAttempt>[] = [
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
      key: 'exam',
      header: 'الامتحان',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.exam.title}</span>
          <Link to={`/groups/${row.exam.group.id}?tab=exams`} className={page.secondaryLine}>
            {row.exam.group.name}
          </Link>
        </span>
      ),
    },
    { key: 'submitted', header: 'وقت التسليم', numeric: true, cell: (row) => <bdi dir="ltr">{formatDateTime(row.submitted_at)}</bdi> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <Button variant="secondary" icon={FileCheck2} onClick={() => setGrading(row)}>
          افتح وصحّح
        </Button>
      ),
    },
  ];

  return (
    <>
      <PageHeader title="تصحيح الامتحانات" description="الامتحانات الإلكترونية المسلّمة التي تنتظر تصحيحك، الأقدم أولاً. أسئلة الاختيار مصحّحة آلياً." breadcrumbs={[{ label: 'تصحيح الامتحانات' }]} />
      <Panel>
        <DataTable
          caption="امتحانات بانتظار التصحيح"
          columns={columns}
          rows={list.items}
          rowKey={(row) => String(row.id)}
          status={list.status}
          errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الامتحانات" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
          emptyState={<EmptyState icon={ClipboardCheck} title="لا توجد امتحانات بانتظار التصحيح." description="أنشئ الامتحانات وانشر نتائجها من تبويب «الامتحانات» في صفحة المجموعة." />}
          footer={{
            hasMore: list.hasMore,
            loadingMore: list.loadingMore,
            loadMoreFailed: Boolean(list.loadMoreError),
            onLoadMore: list.loadMore,
            countLabel: `${formatCount(list.items.length)} بانتظار التصحيح`,
          }}
        />
      </Panel>
      <AttemptGradeDialog
        attemptId={grading?.id ?? null}
        studentName={grading?.student.full_name ?? ''}
        onClose={() => setGrading(null)}
        onSaved={(saved) => list.update((items) => items.filter((item) => item.id !== saved.id))}
      />
    </>
  );
}
