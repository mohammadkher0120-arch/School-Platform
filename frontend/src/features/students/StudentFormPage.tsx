import { useEffect, useMemo, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowRight, CircleAlert, RotateCw, UserRound, UserRoundPlus } from 'lucide-react';
import { api, type Envelope } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import type { StudentDetail, StudentStatus } from '../../lib/api/types';
import { useResource } from '../../lib/useKeyset';
import { toFormValues, useEntityForm, type FieldSpec } from '../../components/forms/entityForm';
import { FormFields } from '../../components/forms/FormFields';
import { SaveBar } from '../../components/forms/SaveBar';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { Alert, EmptyState, Panel, Skeleton, StatusChip } from '../../components/ui/Display';
import { MetaSeparator, ProfileHeader } from '../../components/ui/Records';
import { useToast } from '../../components/ui/Toast';
import { fetchStudent, STUDENT_STATUS, studentStatus } from './api';
import { usePlacement } from './usePlacement';
import styles from './StudentFormPage.module.css';

const GENDER_OPTIONS = [
  { value: '', label: 'غير محدد' },
  { value: 'male', label: 'ذكر' },
  { value: 'female', label: 'أنثى' },
];

/** Student profile fields exactly as the backend accepts them (docs/api/03, family L). */
const STUDENT_FIELDS: FieldSpec[] = [
  { name: 'name_ar', label: 'اسم الطالب', required: true, maxLength: 255, placeholder: 'أدخل اسم الطالب' },
  { name: 'student_number', label: 'رقم الطالب', required: true, immutable: true, dir: 'ltr', maxLength: 50, placeholder: 'مثال: S-0101', hint: 'رقم فريد تعتمده المدرسة ولا يتغير بعد الحفظ.' },
  { name: 'birth_date', label: 'تاريخ الميلاد', kind: 'date' },
  { name: 'gender', label: 'الجنس', kind: 'select', options: GENDER_OPTIONS },
  { name: 'nationality', label: 'الجنسية', maxLength: 100, placeholder: 'أدخل الجنسية' },
  { name: 'national_id', label: 'الرقم الوطني', dir: 'ltr', maxLength: 50, placeholder: 'أدخل الرقم الوطني' },
  { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 255 },
  { name: 'birth_place', label: 'مكان الميلاد', maxLength: 150 },
  { name: 'admission_date', label: 'تاريخ القبول', kind: 'date' },
  {
    name: 'status',
    label: 'الحالة',
    kind: 'select',
    editOnly: true,
    options: (Object.keys(STUDENT_STATUS) as StudentStatus[]).map((value) => ({ value, label: STUDENT_STATUS[value].label })),
  },
];

/** Screens 13–14 — add a student (POST) and edit a student (PATCH) on a full page with a sticky save bar. */
export function StudentFormPage() {
  const { studentId } = useParams();
  const editing = Boolean(studentId);
  const student = useResource((signal) => (studentId ? fetchStudent(studentId, signal) : Promise.resolve(null)), studentId ?? 'new');

  if (editing && student.status === 'error') {
    return (
      <>
        <PageHeader title="تعديل بيانات الطالب" breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'تعديل البيانات' }]} />
        <Panel>
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل بيانات الطالب"
            description={describeLoadError(student.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={student.reload}>إعادة المحاولة</Button>}
          />
        </Panel>
      </>
    );
  }
  if (editing && !student.data) return <FormSkeleton />;
  return <StudentForm student={student.data} />;
}

function FormSkeleton() {
  return (
    <>
      <PageHeader title="تعديل بيانات الطالب" breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'تعديل البيانات' }]} />
      <Panel>
        <div className={styles.skeleton} aria-busy="true">
          <Skeleton width="40%" height={20} />
          <Skeleton width="100%" height={44} />
          <Skeleton width="100%" height={44} />
        </div>
      </Panel>
    </>
  );
}

function StudentForm({ student }: { student: StudentDetail | null }) {
  const navigate = useNavigate();
  const toast = useToast();
  const mode = student ? 'edit' : 'create';
  const initial = useMemo(() => toFormValues(STUDENT_FIELDS, student as Record<string, unknown> | null), [student]);
  const form = useEntityForm(STUDENT_FIELDS, initial, mode);
  const back = student ? `/students/${student.id}` : '/students';
  const placement = usePlacement(student?.id ?? null);

  // Warn before leaving the page with unsaved changes.
  useEffect(() => {
    if (!form.dirty) return;
    const onBeforeUnload = (event: BeforeUnloadEvent) => event.preventDefault();
    window.addEventListener('beforeunload', onBeforeUnload);
    return () => window.removeEventListener('beforeunload', onBeforeUnload);
  }, [form.dirty]);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (form.saving) return;
    if (student && !form.dirty) {
      navigate(back);
      return;
    }
    const saved = await form.submit((payload) =>
      student
        ? api.patch<Envelope<StudentDetail>>(`/api/academic/students/${encodeURIComponent(student.id)}`, payload)
        : api.post<Envelope<StudentDetail>>('/api/academic/students', payload),
    );
    if (!saved) return;
    toast.show('success', student ? 'حُفظت بيانات الطالب.' : 'أُضيف الطالب.');
    navigate(`/students/${saved.data.id}`, { replace: !student });
  };

  const title = student ? 'تعديل بيانات الطالب' : 'إضافة طالب';
  const breadcrumbs = student
    ? [{ label: 'الطلاب', to: '/students' }, { label: 'الملف الشخصي للطالب', to: back }, { label: 'تعديل البيانات' }]
    : [{ label: 'الطلاب', to: '/students' }, { label: 'إضافة طالب' }];

  return (
    <form onSubmit={onSubmit} noValidate className={styles.page}>
      <PageHeader
        title={title}
        description={student ? 'حدّث بيانات الطالب واحفظ التغييرات.' : 'أدخل بيانات الطالب لإنشاء سجل جديد داخل المدرسة.'}
        breadcrumbs={breadcrumbs}
        actions={
          <Button variant="secondary" icon={ArrowRight} onClick={() => navigate('/students')}>
            العودة إلى قائمة الطلاب
          </Button>
        }
      />
      <Panel>
        {student ? (
          <ProfileHeader
            icon={UserRound}
            name={student.name_ar}
            meta={
              <>
                <span>
                  رقم الطالب: <bdi dir="ltr">{student.student_number}</bdi>
                </span>
                <MetaSeparator />
                <StatusChip {...studentStatus(student.status)} />
                {placement ? (
                  <>
                    <MetaSeparator />
                    <span>{placement}</span>
                  </>
                ) : null}
              </>
            }
          />
        ) : (
          <ProfileHeader icon={UserRoundPlus} name="طالب جديد" meta={<span>يُنشأ ملف الطالب فقط، ويُسجَّل في شعبة لاحقاً من التسجيل الدراسي.</span>} />
        )}
      </Panel>
      <Panel title="البيانات الأساسية" titleId="student-basic">
        <div className={styles.body}>
          {form.formError ? (
            <Alert tone="error" live="assertive">
              {form.formError}
            </Alert>
          ) : null}
          <FormFields fields={STUDENT_FIELDS} form={form} mode={mode} />
        </div>
      </Panel>
      <SaveBar>
        <Button variant="secondary" onClick={() => navigate(back)} disabled={form.saving}>
          إلغاء
        </Button>
        <Button type="submit" loading={form.saving}>
          {student ? 'احفظ التغييرات' : 'أضف الطالب'}
        </Button>
      </SaveBar>
    </form>
  );
}
