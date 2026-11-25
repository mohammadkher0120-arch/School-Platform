import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowRight, CircleAlert, Pencil, RotateCw, UserRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { describeLoadError } from '../../lib/api/messages';
import type { StudentDetail } from '../../lib/api/types';
import { formatDate } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Skeleton, StatusChip, Tag } from '../../components/ui/Display';
import { DetailList, MetaSeparator, ProfileHeader } from '../../components/ui/Records';
import { Tabs } from '../../components/ui/Tabs';
import { fetchStudent, GENDER_LABELS, studentStatus } from './api';
import { AttendanceTab, EnrollmentTab, FinanceTab, GuardiansTab, ResultsTab } from './ProfileTabs';
import { usePlacement } from './usePlacement';
import styles from './StudentProfilePage.module.css';

type TabKey = 'personal' | 'enrollment' | 'guardians' | 'attendance' | 'finance' | 'results';

/** Screen 12 — student profile; each tab appears only with the permission that opens its endpoint. */
export function StudentProfilePage() {
  const { studentId = '' } = useParams();
  const { can, canAny } = useAuth();
  const navigate = useNavigate();
  const [tab, setTab] = useState<TabKey>('personal');
  const student = useResource((signal) => fetchStudent(studentId, signal), studentId);
  const placement = usePlacement(studentId || null);

  const tabs: Array<{ key: TabKey; label: string; visible: boolean }> = [
    { key: 'personal', label: 'البيانات الشخصية', visible: true },
    { key: 'enrollment', label: 'التسجيل الدراسي', visible: can('academic.enrollments.view') && can('academic.years.view') },
    { key: 'guardians', label: 'أولياء الأمور', visible: can('academic.guardians.view') },
    { key: 'attendance', label: 'ملخص الحضور', visible: can('academic.attendance.view') },
    { key: 'finance', label: 'الحساب المالي', visible: canAny(['finance.accounts.view', 'finance.invoices.view']) },
    { key: 'results', label: 'الشهادات والنتائج', visible: can('academic.report_cards.view') },
  ];
  const visibleTabs = tabs.filter((item) => item.visible);

  const header = (
    <PageHeader
      title="الملف الشخصي للطالب"
      description="استعرض بيانات الطالب وسجله الدراسي والمالي."
      breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'الملف الشخصي للطالب' }]}
      actions={
        <>
          <Button variant="secondary" icon={ArrowRight} onClick={() => navigate('/students')}>
            العودة إلى قائمة الطلاب
          </Button>
          {can('academic.students.manage') && student.data && !student.data.archived ? (
            <Button icon={Pencil} onClick={() => navigate(`/students/${studentId}/edit`)}>
              عدّل بيانات الطالب
            </Button>
          ) : null}
        </>
      }
    />
  );

  if (student.status === 'error') {
    return (
      <>
        {header}
        <Panel>
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل ملف الطالب"
            description={describeLoadError(student.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={student.reload}>إعادة المحاولة</Button>}
          />
        </Panel>
      </>
    );
  }

  const data = student.data;
  const loading = student.status === 'loading' || !data;

  return (
    <>
      {header}
      <Panel>
        {loading ? (
          <div className={styles.identityText} aria-busy="true">
            <Skeleton width={180} height={24} />
            <Skeleton width={260} />
          </div>
        ) : (
          <ProfileHeader
            icon={UserRound}
            name={data.name_ar}
            meta={
              <>
                <span>
                  رقم الطالب: <bdi dir="ltr">{data.student_number}</bdi>
                </span>
                <MetaSeparator />
                <StatusChip {...studentStatus(data.status)} />
                {placement ? (
                  <>
                    <MetaSeparator />
                    <span>{placement}</span>
                  </>
                ) : null}
                {data.archived ? <Tag>مؤرشف</Tag> : null}
              </>
            }
          />
        )}
      </Panel>

      {data ? (
        <Panel>
          <div className={styles.tabsStack}>
            <Tabs label="أقسام ملف الطالب" idPrefix="student" value={tab} onChange={setTab} items={visibleTabs.map(({ key, label }) => ({ key, label }))} />
            <div id="student-panel" role="tabpanel" aria-labelledby={`student-tab-${tab}`} className={styles.tabPanel}>
              {tab === 'personal' ? <PersonalTab student={data} /> : null}
              {tab === 'enrollment' ? <EnrollmentTab studentId={data.id} /> : null}
              {tab === 'guardians' ? <GuardiansTab studentId={data.id} /> : null}
              {tab === 'attendance' ? <AttendanceTab studentId={data.id} /> : null}
              {tab === 'finance' ? <FinanceTab studentId={data.id} /> : null}
              {tab === 'results' ? <ResultsTab student={data} /> : null}
            </div>
          </div>
        </Panel>
      ) : null}

    </>
  );
}

function PersonalTab({ student }: { student: StudentDetail }) {
  // Same order as the reference: name, number, status, birth date, gender, nationality, national id — then the rest.
  return (
    <section aria-labelledby="personal-title" className={styles.section}>
      <h3 id="personal-title" className={styles.sectionTitle}>
        البيانات الأساسية
      </h3>
      <DetailList
        columns={1}
        items={[
          { label: 'اسم الطالب', value: student.name_ar },
          { label: 'رقم الطالب', value: <bdi dir="ltr">{student.student_number}</bdi> },
          { label: 'الحالة', value: <StatusChip {...studentStatus(student.status)} /> },
          { label: 'تاريخ الميلاد', value: student.birth_date ? <bdi dir="ltr">{formatDate(student.birth_date)}</bdi> : null },
          { label: 'الجنس', value: student.gender ? GENDER_LABELS[student.gender] : null },
          { label: 'الجنسية', value: student.nationality },
          { label: 'الرقم الوطني', value: student.national_id ? <bdi dir="ltr">{student.national_id}</bdi> : null },
          { label: 'الاسم بالإنجليزية', value: student.name_en ? <bdi dir="ltr">{student.name_en}</bdi> : null },
          { label: 'مكان الميلاد', value: student.birth_place },
          { label: 'تاريخ القبول', value: student.admission_date ? <bdi dir="ltr">{formatDate(student.admission_date)}</bdi> : null },
        ]}
      />
    </section>
  );
}
