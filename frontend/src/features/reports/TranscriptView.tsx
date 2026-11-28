import { Link } from 'react-router-dom';
import { Award, CircleAlert, Printer, RotateCw, ScrollText } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { describeLoadError } from '../../lib/api/messages';
import { reportsApi } from '../../lib/api/reports';
import type { TranscriptGroup } from '../../lib/api/types';
import { formatScore } from '../../lib/arabicCount';
import { formatDate } from '../../lib/format';
import { ENROLLMENT_STATUS, EXAM_MODE } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { DataTable } from '../../components/ui/DataTable';
import { EmptyState, Panel, Skeleton, Stat, StatusChip } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import styles from './Reports.module.css';

/* A handed-in solution whose grade the teacher has not published reads «لم تُنشر بعد», never its value. */
const HOMEWORK_WORDS = { graded: null, submitted: 'لم تُنشر بعد', not_submitted: 'لم يُسلّم' } as const;

/** «85.5%», or «—» when nothing was scored yet. */
export function percent(value: number | null): string {
  return value === null ? '—' : `${value}%`;
}

/**
 * The student's transcript: published results group by group, attendance and percentages. Printable on its own.
 */
export function TranscriptView({ studentId, certificatePath }: { studentId: number; certificatePath: (enrollmentId: number) => string }) {
  const { profile } = useShellData();
  const transcript = useResource((signal) => reportsApi.transcript(studentId, signal), `transcript-${studentId}`);
  const data = transcript.data;

  if (transcript.status === 'error') {
    return (
      <Panel>
        <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل كشف الدرجات" description={describeLoadError(transcript.error)} action={<Button variant="secondary" icon={RotateCw} onClick={transcript.reload}>إعادة المحاولة</Button>} />
      </Panel>
    );
  }
  if (!data) {
    return (
      <Panel>
        <div className={page.stack} aria-hidden="true">
          <Skeleton width="40%" height={24} />
          <Skeleton width="80%" />
          <Skeleton width="70%" />
        </div>
      </Panel>
    );
  }

  return (
    <div className={page.sections}>
      <Panel>
        <div className={page.stack}>
          <div className={page.sectionHeader}>
            <div className={page.cellStack}>
              <span className={page.muted}>{profile?.name}</span>
              <h2 className={page.sectionTitle}>كشف درجات {data.student.full_name}</h2>
              <span className={page.muted}>
                الرقم <bdi dir="ltr">{data.student.student_number}</bdi> · صدر في <bdi dir="ltr">{formatDate(data.generated_at)}</bdi>
              </span>
            </div>
            <span data-print-hide>
              <Button variant="secondary" icon={Printer} onClick={() => window.print()}>
                اطبع أو احفظ PDF
              </Button>
            </span>
          </div>
          <div className={page.statGrid}>
            <Stat label="النسبة العامة" value={<bdi dir="ltr">{percent(data.overall_percentage)}</bdi>} />
            <Stat label="الدورات" value={<bdi dir="ltr">{data.groups.length}</bdi>} />
          </div>
          <p className={page.muted}>يحسب الكشف النتائج المنشورة فقط.</p>
        </div>
      </Panel>
      {data.groups.length === 0 ? (
        <Panel>
          <EmptyState icon={ScrollText} title="لا توجد دورات في هذا الكشف." />
        </Panel>
      ) : (
        data.groups.map((group) => <GroupRecord key={group.enrollment_id} group={group} certificatePath={certificatePath(group.enrollment_id)} />)
      )}
    </div>
  );
}

function GroupRecord({ group, certificatePath }: { group: TranscriptGroup; certificatePath: string }) {
  const titleId = `transcript-group-${group.enrollment_id}`;
  return (
    <Panel titleId={titleId} labelledBy={titleId}>
      <div className={styles.record}>
        <div className={page.sectionHeader}>
          <div className={page.cellStack}>
            <h3 id={titleId} className={page.sectionTitle}>
              {group.course.name} — {group.group.name}
            </h3>
            <span className={page.muted}>
              بإشراف {group.teacher_name} · من <bdi dir="ltr">{group.group.start_date}</bdi> إلى <bdi dir="ltr">{group.group.end_date}</bdi>
            </span>
          </div>
          <span className={page.actionsRow}>
            <StatusChip tone={ENROLLMENT_STATUS[group.enrollment_status].tone} label={ENROLLMENT_STATUS[group.enrollment_status].label} />
            {group.enrollment_status === 'completed' ? (
              <Link to={certificatePath} className={page.link} data-print-hide>
                <Award size={16} strokeWidth={1.75} aria-hidden="true" /> الشهادة
              </Link>
            ) : null}
          </span>
        </div>
        {group.percentage !== null ? (
          <span className={styles.meter} role="img" aria-label={`النسبة في الدورة ${percent(group.percentage)}`}>
            <span className={styles.meterFill} style={{ inlineSize: `${Math.min(100, group.percentage)}%` }} />
          </span>
        ) : null}
        <div className={page.statGrid}>
          <Stat label="النسبة في الدورة" value={<bdi dir="ltr">{percent(group.percentage)}</bdi>} />
          <Stat label="نسبة الحضور" value={<bdi dir="ltr">{percent(group.attendance.rate)}</bdi>} />
          <Stat label="الجلسات" value={<bdi dir="ltr">{`${group.attendance.present + group.attendance.late} / ${group.attendance.sessions}`}</bdi>} />
        </div>
        <p className={page.muted}>
          حاضر {group.attendance.present} · متأخر {group.attendance.late} · غائب {group.attendance.absent} · معذور {group.attendance.excused}
        </p>
        <h4 className={styles.tableTitle}>الوظائف</h4>
        <DataTable
          caption={`وظائف ${group.group.name}`}
          columns={[
            { key: 'title', header: 'الوظيفة', cell: (row) => row.title },
            { key: 'score', header: 'الدرجة', numeric: true, cell: (row) => (row.score !== null ? formatScore(row.score, row.max_score) : HOMEWORK_WORDS[row.state] ?? '—') },
          ]}
          rows={group.homework}
          rowKey={(row) => String(row.id)}
          status="ready"
          emptyState={<p className={page.muted}>لا توجد وظائف.</p>}
        />
        <h4 className={styles.tableTitle}>الامتحانات</h4>
        <DataTable
          caption={`امتحانات ${group.group.name}`}
          columns={[
            { key: 'title', header: 'الامتحان', cell: (row) => `${row.title} (${EXAM_MODE[row.mode]})` },
            { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => row.date },
            { key: 'score', header: 'الدرجة', numeric: true, cell: (row) => (row.is_absent ? 'غائب' : row.score !== null ? formatScore(row.score, row.max_score) : 'لم تُنشر بعد') },
          ]}
          rows={group.exams}
          rowKey={(row) => String(row.id)}
          status="ready"
          emptyState={<p className={page.muted}>لا توجد امتحانات.</p>}
        />
      </div>
    </Panel>
  );
}
