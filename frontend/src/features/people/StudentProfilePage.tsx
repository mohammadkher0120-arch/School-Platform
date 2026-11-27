import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Archive, CircleAlert, Pencil, RotateCw, ScrollText, UserRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { studentsApi } from '../../lib/api/people';
import { describeLoadError } from '../../lib/api/messages';
import { STUDENT_STATUS } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Skeleton, StatusChip } from '../../components/ui/Display';
import { ConfirmDialog, DetailList, MetaSeparator, ProfileHeader } from '../../components/ui/Records';
import page from '../../components/layout/Page.module.css';
import { StatementPanel } from '../finance/StatementPanel';
import { STUDENT_FIELDS } from './fields';

/** A student's record. The administrator edits and archives it; a teacher of their group reads it. */
export function StudentProfilePage() {
  const studentId = Number(useParams().studentId);
  const { can, perspective } = useAuth();
  const canManage = can('students.manage');
  const student = useResource((signal) => studentsApi.show(studentId, signal), `student-${studentId}`);
  const [editing, setEditing] = useState(false);
  const [archiving, setArchiving] = useState(false);
  const data = student.data;
  const listLabel = perspective === 'teacher' ? 'طلابي' : 'الطلاب';
  const navigate = useNavigate();

  return (
    <>
      <PageHeader
        title={data?.full_name ?? 'ملف الطالب'}
        breadcrumbs={[{ label: listLabel, to: '/students' }, { label: data?.full_name ?? 'ملف الطالب' }]}
        actions={
          data ? (
            <div className={page.actionsRow}>
              {can('students.view') ? (
                <Button variant="secondary" icon={ScrollText} onClick={() => navigate(`/students/${studentId}/transcript`)}>
                  كشف الدرجات
                </Button>
              ) : null}
              {canManage ? (
                <Button variant="secondary" icon={Pencil} onClick={() => setEditing(true)}>
                  تعديل البيانات
                </Button>
              ) : null}
              {canManage && data.status !== 'archived' ? (
                <Button variant="secondary" icon={Archive} onClick={() => setArchiving(true)}>
                  أرشفة الطالب
                </Button>
              ) : null}
            </div>
          ) : undefined
        }
      />
      <Panel>
        {student.status === 'error' ? (
          <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل ملف الطالب" description={describeLoadError(student.error)} action={<Button variant="secondary" icon={RotateCw} onClick={student.reload}>إعادة المحاولة</Button>} />
        ) : !data ? (
          <div className={page.stack} aria-hidden="true">
            <Skeleton width="40%" height={24} />
            <Skeleton width="70%" />
            <Skeleton width="60%" />
          </div>
        ) : (
          <div className={page.stack}>
            <ProfileHeader
              icon={UserRound}
              name={data.full_name}
              meta={
                <>
                  <bdi dir="ltr">{data.student_number}</bdi>
                  <MetaSeparator />
                  <StatusChip tone={STUDENT_STATUS[data.status].tone} label={STUDENT_STATUS[data.status].label} />
                </>
              }
            />
            <DetailList
              items={[
                { label: 'هاتف الطالب', value: data.phone ? <bdi dir="ltr">{data.phone}</bdi> : null },
                { label: 'حساب الدخول', value: data.email ? <bdi dir="ltr">{data.email}</bdi> : 'بلا حساب دخول' },
                { label: 'اسم ولي الأمر', value: data.guardian_name },
                { label: 'هاتف ولي الأمر', value: data.guardian_phone ? <bdi dir="ltr">{data.guardian_phone}</bdi> : null },
              ]}
            />
          </div>
        )}
      </Panel>
      {can('finance.manage') && data ? (
        <Panel
          title="الحساب المالي"
          actions={
            <Link to={`/finance?student_id=${studentId}`} className={page.link}>
              فواتير الطالب ودفعاته
            </Link>
          }
        >
          <StatementPanel studentId={studentId} />
        </Panel>
      ) : null}
      <EntityFormDialog
        open={editing}
        title="تعديل بيانات الطالب"
        fields={STUDENT_FIELDS}
        record={data ? { ...data } : null}
        mode="edit"
        submitLabel="احفظ التغييرات"
        successMessage="حُفظت بيانات الطالب."
        send={(payload) => studentsApi.update(studentId, payload)}
        onSaved={(saved) => {
          setEditing(false);
          student.setData(saved);
        }}
        onClose={() => setEditing(false)}
      />
      <ConfirmDialog
        open={archiving}
        title="أرشفة الطالب"
        description={<p>سيُؤرشف سجل «{data?.full_name}». يجب أن تكون تسجيلاته في المجموعات منسحبة أو مكتملة أولاً.</p>}
        confirmLabel="أرشف الطالب"
        successMessage="أُرشف الطالب."
        onConfirm={async () => student.setData(await studentsApi.archive(studentId))}
        onDone={() => setArchiving(false)}
        onClose={() => setArchiving(false)}
      />
    </>
  );
}
