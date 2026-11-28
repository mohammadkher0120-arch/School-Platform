import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { CircleAlert, ContactRound, Pencil, RotateCw } from 'lucide-react';
import { teachersApi } from '../../lib/api/people';
import { describeLoadError } from '../../lib/api/messages';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { ActiveChip, DetailList, MetaSeparator, ProfileHeader } from '../../components/ui/Records';
import page from '../../components/layout/Page.module.css';
import { GroupsTable } from '../groups/GroupsTable';
import { TEACHER_FIELDS } from './fields';

/** A teacher's profile and the groups they teach. */
export function TeacherProfilePage() {
  const teacherId = Number(useParams().teacherId);
  const teacher = useResource((signal) => teachersApi.show(teacherId, signal), `teacher-${teacherId}`);
  const [editing, setEditing] = useState(false);
  const data = teacher.data;

  return (
    <>
      <PageHeader
        title={data?.full_name ?? 'ملف المدرّس'}
        breadcrumbs={[{ label: 'المدرّسون', to: '/teachers' }, { label: data?.full_name ?? 'ملف المدرّس' }]}
        actions={data ? <Button variant="secondary" icon={Pencil} onClick={() => setEditing(true)}>تعديل البيانات</Button> : undefined}
      />
      <div className={page.sections}>
        <Panel>
          {teacher.status === 'error' ? (
            <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل ملف المدرّس" description={describeLoadError(teacher.error)} action={<Button variant="secondary" icon={RotateCw} onClick={teacher.reload}>إعادة المحاولة</Button>} />
          ) : !data ? (
            <div className={page.stack} aria-hidden="true">
              <Skeleton width="40%" height={24} />
              <Skeleton width="70%" />
              <Skeleton width="60%" />
            </div>
          ) : (
            <div className={page.stack}>
              <ProfileHeader
                icon={ContactRound}
                name={data.full_name}
                meta={
                  <>
                    <ActiveChip active={data.is_active} />
                    {data.specialization ? (
                      <>
                        <MetaSeparator />
                        <span>{data.specialization}</span>
                      </>
                    ) : null}
                  </>
                }
              />
              <DetailList
                items={[
                  { label: 'الهاتف', value: data.phone ? <bdi dir="ltr">{data.phone}</bdi> : null },
                  { label: 'حساب الدخول', value: data.email ? <bdi dir="ltr">{data.email}</bdi> : 'بلا حساب دخول' },
                  { label: 'عدد المجموعات', value: <bdi dir="ltr">{data.groups_count ?? 0}</bdi> },
                ]}
              />
            </div>
          )}
        </Panel>
        <Panel title="مجموعات المدرّس" titleId="teacher-groups">
          <GroupsTable teacherId={teacherId} />
        </Panel>
      </div>
      <EntityFormDialog
        open={editing}
        title="تعديل بيانات المدرّس"
        fields={TEACHER_FIELDS}
        record={data ? { ...data } : null}
        mode="edit"
        submitLabel="احفظ التغييرات"
        successMessage="حُفظت بيانات المدرّس."
        send={(payload) => teachersApi.update(teacherId, payload)}
        onSaved={(saved) => {
          setEditing(false);
          teacher.setData(saved);
        }}
        onClose={() => setEditing(false)}
      />
    </>
  );
}
