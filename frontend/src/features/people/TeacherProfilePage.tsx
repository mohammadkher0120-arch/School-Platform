import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowRight, BookOpen, CircleAlert, ContactRound, Pencil, RotateCw } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, type Envelope, type Page } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import type { AcademicTerm, AcademicYear, ClassSection } from '../../lib/api/types';
import { useCatalog } from '../../lib/useCatalog';
import { useGradeNames } from '../../lib/useGradeNames';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { ActiveChip, DetailList, MetaSeparator, ProfileHeader } from '../../components/ui/Records';
import { Tabs } from '../../components/ui/Tabs';
import { LinkedAccountPanel } from './LinkedAccountPanel';
import { ROLE_IN_CLASS, TEACHER_FIELDS, teachersApi, type TeacherAssignment } from './teachers';
import styles from './People.module.css';

type TabKey = 'personal' | 'assignments' | 'account';

const GENDER: Record<string, string> = { male: 'ذكر', female: 'أنثى' };

/** Screen 16 (profile) — teacher data, class assignments and the linked user account. */
export function TeacherProfilePage() {
  const { teacherId = '' } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canManage = can('academic.teachers.manage');
  const [tab, setTab] = useState<TabKey>('personal');
  const [editing, setEditing] = useState(false);
  const teacher = useResource((signal) => teachersApi.show(teacherId, signal), `teacher-${teacherId}`);
  const data = teacher.data;

  const tabs: Array<{ key: TabKey; label: string; visible: boolean }> = [
    { key: 'personal', label: 'البيانات الشخصية', visible: true },
    { key: 'assignments', label: 'التكليفات التدريسية', visible: can('academic.teacher_assignments.view') },
    { key: 'account', label: 'الحساب المرتبط', visible: true },
  ];

  return (
    <>
      <PageHeader
        title="الملف الشخصي للمعلم"
        description="استعرض بيانات المعلم وتكليفاته التدريسية وحسابه المرتبط."
        breadcrumbs={[{ label: 'المعلمون والموظفون', to: '/teachers' }, { label: 'المعلمون', to: '/teachers' }, { label: 'الملف الشخصي' }]}
        actions={
          <>
            <Button variant="secondary" icon={ArrowRight} onClick={() => navigate('/teachers')}>
              العودة إلى قائمة المعلمين
            </Button>
            {canManage && data ? (
              <Button icon={Pencil} onClick={() => setEditing(true)}>
                عدّل البيانات
              </Button>
            ) : null}
          </>
        }
      />
      {teacher.status === 'error' ? (
        <Panel>
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل ملف المعلم"
            description={describeLoadError(teacher.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={teacher.reload}>إعادة المحاولة</Button>}
          />
        </Panel>
      ) : (
        <>
          <Panel>
            {data ? (
              <ProfileHeader
                icon={ContactRound}
                name={data.name_ar}
                meta={
                  <>
                    <bdi dir="ltr">{data.employee_number}</bdi>
                    <MetaSeparator />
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
            ) : (
              <Skeleton width="40%" height={24} />
            )}
          </Panel>
          {data ? (
            <Panel>
              <div className={styles.tabsStack}>
                <Tabs label="أقسام ملف المعلم" idPrefix="teacher" value={tab} onChange={setTab} items={tabs.filter((item) => item.visible)} />
                <div id="teacher-panel" role="tabpanel" aria-labelledby={`teacher-tab-${tab}`}>
                  {tab === 'personal' ? (
                    <section aria-labelledby="teacher-basic" className={styles.section}>
                      <h3 id="teacher-basic" className={styles.sectionTitle}>
                        البيانات الأساسية
                      </h3>
                      <DetailList
                        items={[
                          { label: 'اسم المعلم', value: data.name_ar },
                          { label: 'الاسم بالإنجليزية', value: data.name_en ? <bdi dir="ltr">{data.name_en}</bdi> : null },
                          { label: 'رقم المعلم', value: <bdi dir="ltr">{data.employee_number}</bdi> },
                          { label: 'الحالة', value: <ActiveChip active={data.is_active} /> },
                          { label: 'التخصص', value: data.specialization },
                          { label: 'المؤهل العلمي', value: data.qualification },
                          { label: 'تاريخ التعيين', value: data.hire_date ? <bdi dir="ltr">{data.hire_date}</bdi> : null },
                          { label: 'تاريخ الميلاد', value: data.birth_date ? <bdi dir="ltr">{data.birth_date}</bdi> : null },
                          { label: 'الجنس', value: data.gender ? GENDER[data.gender] : null },
                          { label: 'الرقم الوطني', value: data.national_id ? <bdi dir="ltr">{data.national_id}</bdi> : null },
                        ]}
                      />
                    </section>
                  ) : null}
                  {tab === 'assignments' ? <AssignmentsTab teacherId={data.id} /> : null}
                  {tab === 'account' ? (
                    <LinkedAccountPanel
                      title="حساب المستخدم المرتبط بالمعلم"
                      description="يُستخدم الحساب المرتبط لوصول المعلم إلى شعبه وحصصه في المنصة."
                      userId={data.user_id}
                      canManage={canManage}
                      owner="المعلم"
                      link={(userId) => teachersApi.linkUser(data.id, userId)}
                      unlink={() => teachersApi.unlinkUser(data.id)}
                      onChanged={teacher.reload}
                      note="يرتبط هذا الحساب بسجل المعلم لأغراض الوصول فقط، وتُدار الأدوار والصلاحيات من وحدة المستخدمين والصلاحيات."
                    />
                  ) : null}
                </div>
              </div>
            </Panel>
          ) : null}
        </>
      )}
      <EntityFormDialog
        open={editing}
        title="تعديل بيانات المعلم"
        fields={TEACHER_FIELDS}
        record={data as unknown as Record<string, unknown> | null}
        mode="edit"
        submitLabel="احفظ التغييرات"
        successMessage="حُفظت بيانات المعلم."
        send={(payload) => teachersApi.update(teacherId, payload)}
        onSaved={() => {
          setEditing(false);
          teacher.reload();
        }}
        onClose={() => setEditing(false)}
      />
    </>
  );
}

interface AssignmentRow {
  assignment: TeacherAssignment;
  year: AcademicYear | null;
  term: AcademicTerm | null;
  section: ClassSection | null;
}

/** Assignments with real names; any lookup the user may not read shows «غير متاح». */
function AssignmentsTab({ teacherId }: { teacherId: string }) {
  const { can } = useAuth();
  const grades = useGradeNames();
  const subjects = useCatalog<{ id: string; name_ar: string }>('/api/academic/subjects', can('academic.subjects.view'));
  const rows = useResource(async (signal): Promise<AssignmentRow[]> => {
    const assignments: TeacherAssignment[] = [];
    let after: string | null = null;
    do {
      const page: Page<TeacherAssignment> = await api.get<Page<TeacherAssignment>>(`/api/academic/teachers/${encodeURIComponent(teacherId)}/assignments`, { after_id: after ?? undefined }, signal);
      assignments.push(...page.data);
      after = page.meta.next_after_id;
    } while (after);

    const yearIds = [...new Set(assignments.map((item) => item.academic_year_id))];
    const years = new Map<number, AcademicYear>();
    const terms = new Map<number, AcademicTerm>();
    await Promise.all(
      yearIds.map(async (yearId) => {
        if (can('academic.years.view')) {
          const year = await api.get<Envelope<AcademicYear>>(`/api/academic/years/${yearId}`, undefined, signal).catch(() => null);
          if (year) years.set(yearId, year.data);
        }
        if (can('academic.terms.view')) {
          const page = await api.get<Page<AcademicTerm>>(`/api/academic/years/${yearId}/terms`, undefined, signal).catch(() => null);
          page?.data.forEach((term) => terms.set(term.id, term));
        }
      }),
    );
    const sectionKeys = [...new Set(assignments.map((item) => `${item.academic_year_id}/${item.class_section_id}`))];
    const sections = new Map<string, ClassSection>();
    if (can('academic.sections.view')) {
      await Promise.all(
        sectionKeys.map(async (key) => {
          const section = await api.get<Envelope<ClassSection>>(`/api/academic/years/${key.replace('/', '/sections/')}`, undefined, signal).catch(() => null);
          if (section) sections.set(key, section.data);
        }),
      );
    }
    return assignments.map((assignment) => ({
      assignment,
      year: years.get(assignment.academic_year_id) ?? null,
      term: assignment.academic_term_id ? terms.get(assignment.academic_term_id) ?? null : null,
      section: sections.get(`${assignment.academic_year_id}/${assignment.class_section_id}`) ?? null,
    }));
  }, `assignments-${teacherId}`);

  const unavailable = 'غير متاح';
  const columns: Column<AssignmentRow>[] = [
    { key: 'year', header: 'العام الدراسي', numeric: true, cell: (row) => (row.year ? <bdi dir="ltr">{row.year.name}</bdi> : unavailable) },
    { key: 'term', header: 'الفصل الدراسي', cell: (row) => (row.assignment.academic_term_id === null ? 'السنة كاملة' : row.term?.name_ar ?? unavailable) },
    { key: 'subject', header: 'المادة الدراسية', cell: (row) => subjects.byId.get(String(row.assignment.subject_id))?.name_ar ?? unavailable },
    { key: 'grade', header: 'الصف الدراسي', cell: (row) => grades.get(String(row.assignment.grade_level_id)) ?? unavailable },
    { key: 'section', header: 'الشعبة', cell: (row) => row.section?.name_ar ?? unavailable },
    { key: 'role', header: 'دور المعلم', cell: (row) => ROLE_IN_CLASS[row.assignment.role_in_class] ?? 'غير معروف' },
    { key: 'start', header: 'تاريخ البدء', numeric: true, cell: (row) => <bdi dir="ltr">{row.assignment.start_date}</bdi> },
    { key: 'end', header: 'تاريخ الانتهاء', numeric: true, cell: (row) => (row.assignment.end_date ? <bdi dir="ltr">{row.assignment.end_date}</bdi> : '—') },
    { key: 'active', header: 'الحالة', cell: (row) => <ActiveChip active={row.assignment.is_active} activeLabel="فعّال" inactiveLabel="منتهٍ" /> },
  ];

  return (
    <section aria-labelledby="assignments-title" className={styles.section}>
      <h3 id="assignments-title" className={styles.sectionTitle}>
        التكليفات التدريسية للمعلم
      </h3>
      <DataTable
        caption="التكليفات التدريسية للمعلم"
        columns={columns}
        rows={rows.data ?? []}
        rowKey={(row) => String(row.assignment.id)}
        status={rows.status}
        skeletonRows={3}
        errorState={
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل التكليفات"
            description={describeLoadError(rows.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={rows.reload}>إعادة المحاولة</Button>}
          />
        }
        emptyState={<EmptyState icon={BookOpen} title="لا توجد تكليفات تدريسية لهذا المعلم." />}
      />
    </section>
  );
}
