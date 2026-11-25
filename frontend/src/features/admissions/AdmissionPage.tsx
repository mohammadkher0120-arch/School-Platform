import { useMemo, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import {
  ArrowRight,
  Ban,
  Circle,
  CircleAlert,
  CircleCheck,
  CircleDot,
  Download,
  ExternalLink,
  FileText,
  RotateCw,
  Search,
  Trash2,
  Undo2,
  Upload,
  UserPlus,
  UserRound,
} from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, downloadFile, type Page } from '../../lib/api/client';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { AcademicYear, ClassSection } from '../../lib/api/types';
import { formatDate, ltr, todayIso } from '../../lib/format';
import { useGradeNames } from '../../lib/useGradeNames';
import { useResource } from '../../lib/useKeyset';
import type { FieldSpec } from '../../components/forms/entityForm';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button, IconButton } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, EmptyState, Panel, Skeleton, StatusChip } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { ConfirmDialog, DetailList, ProfileHeader } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import { RELATIONSHIPS } from '../people/guardians';
import { admissionsApi, admissionStatus, DOCUMENT_TYPES, formatBytes, type AdmissionDetail, type AdmissionDocument } from './admissions';
import styles from './Admissions.module.css';

const GENDER: Record<string, string> = { male: 'ذكر', female: 'أنثى' };
const STEPS = [
  { key: 'submitted', label: 'مقدّم' },
  { key: 'under_review', label: 'قيد المراجعة' },
  { key: 'accepted', label: 'مقبول' },
  { key: 'enrolled', label: 'مسجّل' },
];

const NOTES_FIELD: FieldSpec[] = [{ name: 'notes', label: 'ملاحظات القرار', kind: 'textarea', maxLength: 2000, wide: true, hint: 'اختيارية، وتُحفظ مع القرار.' }];

type Decision = { status: 'under_review' | 'accepted' | 'rejected' | 'withdrawn'; title: string; submit: string; success: string; danger?: boolean };

const DECISIONS: Record<Decision['status'], Decision> = {
  under_review: { status: 'under_review', title: 'ابدأ المراجعة', submit: 'ابدأ المراجعة', success: 'بدأت مراجعة الطلب.' },
  accepted: { status: 'accepted', title: 'اقبل الطلب', submit: 'اقبل الطلب', success: 'قُبل الطلب.' },
  rejected: { status: 'rejected', title: 'ارفض الطلب', submit: 'ارفض الطلب', success: 'رُفض الطلب.', danger: true },
  withdrawn: { status: 'withdrawn', title: 'اسحب الطلب', submit: 'اسحب الطلب', success: 'سُحب الطلب.', danger: true },
};

/** Screen 14 (detail) — one application: data, decision workflow, conversion to a student, documents. */
export function AdmissionPage() {
  const { applicationId = '' } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canManage = can('academic.admissions.manage');
  const grades = useGradeNames();
  const [decision, setDecision] = useState<Decision | null>(null);
  const [converting, setConverting] = useState(false);
  const application = useResource((signal) => admissionsApi.show(applicationId, signal), `admission-${applicationId}`);
  const year = useResource(
    (signal) =>
      application.data && can('academic.years.view')
        ? api.get<{ data: AcademicYear }>(`/api/academic/years/${application.data.academic_year_id}`, undefined, signal).then((r) => r.data)
        : Promise.resolve(null),
    `admission-year-${application.data?.academic_year_id ?? 'none'}`,
  );
  const data = application.data;
  const status = data?.status ?? '';
  const meta = admissionStatus(status);
  const gradeName = data ? grades.get(data.grade_level_id) ?? null : null;

  const header = (
    <PageHeader
      title="تفاصيل طلب القبول"
      description="راجع بيانات الطلب والمستندات وأكمل إجراءات القبول."
      breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'طلبات القبول', to: '/admissions' }, { label: 'تفاصيل الطلب' }]}
      actions={
        <Button variant="secondary" icon={ArrowRight} onClick={() => navigate('/admissions')}>
          العودة إلى طلبات القبول
        </Button>
      }
    />
  );

  if (application.status === 'error') {
    return (
      <>
        {header}
        <Panel>
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل الطلب"
            description={describeLoadError(application.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={application.reload}>إعادة المحاولة</Button>}
          />
        </Panel>
      </>
    );
  }

  return (
    <>
      {header}
      <Panel>
        {data ? (
          <ProfileHeader
            icon={UserRound}
            name={data.student_name_ar}
            meta={
              <span>
                رقم الطلب: <bdi dir="ltr">{data.application_number}</bdi>
              </span>
            }
            aside={
              <div className={styles.headerFacts}>
                <div className={styles.fact}>
                  <span className={styles.factLabel}>حالة الطلب</span>
                  <StatusChip {...meta} />
                </div>
                <div className={styles.fact}>
                  <span className={styles.factLabel}>الصف المطلوب</span>
                  <span className={styles.factValue}>{gradeName ?? 'غير متاح'}</span>
                </div>
                {year.data ? (
                  <div className={styles.fact}>
                    <span className={styles.factLabel}>العام الدراسي</span>
                    <bdi dir="ltr" className={styles.factValue}>
                      {year.data.name}
                    </bdi>
                  </div>
                ) : null}
              </div>
            }
          />
        ) : (
          <Skeleton width="40%" height={24} />
        )}
      </Panel>

      {data ? (
        <div className={styles.layout}>
          <div className={styles.main}>
            <Panel title="بيانات طلب القبول" titleId="admission-data">
              <DetailList
                columns={1}
                items={[
                  { label: 'اسم المتقدم', value: data.student_name_ar },
                  { label: 'الاسم بالإنجليزية', value: data.student_name_en ? <bdi dir="ltr">{data.student_name_en}</bdi> : null },
                  { label: 'رقم الطلب', value: <bdi dir="ltr">{data.application_number}</bdi> },
                  { label: 'حالة الطلب', value: <StatusChip {...meta} /> },
                  { label: 'تاريخ الميلاد', value: data.birth_date ? <bdi dir="ltr">{data.birth_date}</bdi> : null },
                  { label: 'الجنس', value: data.gender ? GENDER[data.gender] : null },
                  { label: 'مكان الميلاد', value: data.birth_place },
                  { label: 'الجنسية', value: data.nationality },
                  { label: 'الرقم الوطني للطالب', value: data.student_national_id ? <bdi dir="ltr">{data.student_national_id}</bdi> : null },
                  { label: 'الصف المطلوب', value: gradeName },
                  { label: 'العام الدراسي', value: year.data ? <bdi dir="ltr">{year.data.name}</bdi> : null },
                  { label: 'اسم ولي الأمر', value: data.guardian_name_ar },
                  { label: 'صلة القرابة', value: data.relationship_type ? RELATIONSHIPS[data.relationship_type] ?? null : null },
                  { label: 'رقم الهاتف', value: data.guardian_phone ? <bdi dir="ltr">{data.guardian_phone}</bdi> : null },
                  { label: 'البريد الإلكتروني', value: data.guardian_email ? <bdi dir="ltr">{data.guardian_email}</bdi> : null },
                  { label: 'الرقم الوطني لولي الأمر', value: data.guardian_national_id ? <bdi dir="ltr">{data.guardian_national_id}</bdi> : null },
                  { label: 'ملاحظات القرار', value: data.decision_notes },
                  { label: 'تاريخ القرار', value: data.decided_at ? <bdi dir="ltr">{formatDate(data.decided_at)}</bdi> : null },
                ]}
              />
            </Panel>
            <DocumentsPanel application={data} canManage={canManage} />
          </div>

          <div className={styles.side}>
            <Panel title="حالة الطلب" titleId="admission-status">
              {status === 'rejected' || status === 'withdrawn' ? (
                <Alert tone={status === 'rejected' ? 'error' : 'info'} title={status === 'rejected' ? 'رُفض الطلب' : 'سُحب الطلب'}>
                  {data.decision_notes ?? 'لم تُسجَّل ملاحظات مع القرار.'}
                </Alert>
              ) : (
                <ol className={styles.steps}>
                  {STEPS.map((step, index) => {
                    const currentIndex = STEPS.findIndex((item) => item.key === status);
                    const done = index < currentIndex || (status === 'enrolled' && index === currentIndex);
                    const current = index === currentIndex && status !== 'enrolled';
                    const Icon = done ? CircleCheck : current ? CircleDot : Circle;
                    return (
                      <li key={step.key} className={`${styles.step} ${done ? styles.stepDone : ''} ${current ? styles.stepCurrent : ''}`} aria-current={current ? 'step' : undefined}>
                        <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.stepIcon} />
                        <span>{step.label}</span>
                        <span className="visually-hidden">{done ? '(مكتملة)' : current ? '(الحالية)' : '(لاحقة)'}</span>
                      </li>
                    );
                  })}
                </ol>
              )}
            </Panel>

            {status === 'enrolled' ? (
              <Panel title="الطالب المرتبط بالطلب" titleId="admission-student">
                <div className={styles.actions}>
                  <Alert tone="success">حُوّل طلب القبول إلى سجل طالب في النظام.</Alert>
                  {data.student_id ? (
                    <Button icon={ExternalLink} onClick={() => navigate(`/students/${data.student_id}`)} fullWidth>
                      عرض الملف الشخصي للطالب
                    </Button>
                  ) : null}
                </div>
              </Panel>
            ) : canManage && ['submitted', 'under_review', 'accepted'].includes(status) ? (
              <Panel title="إجراءات الطلب" titleId="admission-actions">
                <div className={styles.actions}>
                  <p className={styles.muted}>
                    {status === 'submitted' ? 'الطلب بانتظار المراجعة.' : status === 'under_review' ? 'الطلب قيد المراجعة.' : 'قُبل الطلب. يمكنك تحويله إلى سجل طالب.'}
                  </p>
                  {status === 'submitted' ? (
                    <Button icon={Search} fullWidth onClick={() => setDecision(DECISIONS.under_review)}>
                      ابدأ المراجعة
                    </Button>
                  ) : null}
                  {status === 'under_review' ? (
                    <Button icon={CircleCheck} fullWidth onClick={() => setDecision(DECISIONS.accepted)}>
                      اقبل الطلب
                    </Button>
                  ) : null}
                  {status === 'accepted' ? (
                    <Button icon={UserPlus} fullWidth onClick={() => setConverting(true)}>
                      حوّل الطلب إلى طالب
                    </Button>
                  ) : null}
                  {status !== 'accepted' ? (
                    <Button variant="secondary" icon={Ban} fullWidth onClick={() => setDecision(DECISIONS.rejected)}>
                      ارفض الطلب
                    </Button>
                  ) : null}
                  <Button variant="ghost" icon={Undo2} fullWidth onClick={() => setDecision(DECISIONS.withdrawn)}>
                    اسحب الطلب
                  </Button>
                  <Alert tone="info">لا تتغير حالة الطلب إلا بعد تأكيد الخادم للعملية.</Alert>
                </div>
              </Panel>
            ) : null}
          </div>
        </div>
      ) : null}

      <EntityFormDialog
        open={decision !== null}
        title={decision?.title ?? ''}
        description={data ? `طلب ${data.student_name_ar} (${ltr(data.application_number)}).` : undefined}
        fields={NOTES_FIELD}
        record={null}
        mode="create"
        columns={1}
        size="standard"
        tone={decision?.danger ? 'danger' : 'primary'}
        submitLabel={decision?.submit ?? ''}
        successMessage={decision?.success ?? ''}
        send={(payload) => admissionsApi.setStatus(applicationId, { status: decision?.status, notes: (payload.notes as string | undefined) ?? null })}
        onSaved={(saved) => {
          setDecision(null);
          application.setData(saved);
        }}
        onClose={() => setDecision(null)}
      />

      {data ? (
        <ConvertDialog
          open={converting}
          application={data}
          year={year.data}
          onClose={() => setConverting(false)}
          onSaved={(saved) => {
            setConverting(false);
            application.setData(saved);
          }}
        />
      ) : null}
    </>
  );
}

/* ------------------------------------------------------------------ convert */

function ConvertDialog({ open, application, year, onClose, onSaved }: { open: boolean; application: AdmissionDetail; year: AcademicYear | null; onClose: () => void; onSaved: (saved: AdmissionDetail) => void }) {
  const { can } = useAuth();
  const sections = useResource(
    (signal) =>
      open && can('academic.sections.view')
        ? api
            .get<Page<ClassSection & { is_active: boolean }>>(`/api/academic/years/${application.academic_year_id}/sections`, { grade_level_id: application.grade_level_id }, signal)
            .then((page) => page.data.filter((section) => section.is_active))
        : Promise.resolve([] as ClassSection[]),
    `convert-sections-${open}-${application.id}`,
  );
  const today = todayIso();
  const defaultDate = year && today >= year.start_date && today <= year.end_date ? today : year?.start_date ?? today;
  const record = useMemo(() => ({ enrollment_date: defaultDate }), [defaultDate]);
  const fields: FieldSpec[] = [
    { name: 'student_number', label: 'رقم الطالب', required: true, dir: 'ltr', maxLength: 50, placeholder: 'S-0101', hint: 'رقم فريد يُعطى للطالب الجديد.' },
    {
      name: 'class_section_id',
      label: 'الشعبة',
      kind: 'select',
      required: true,
      as: 'decimal',
      options: [
        { value: '', label: sections.status === 'loading' ? 'جارٍ تحميل الشعب…' : (sections.data ?? []).length ? 'اختر الشعبة' : 'لا توجد شعب نشطة لهذا الصف' },
        ...(sections.data ?? []).map((section) => ({ value: String(section.id), label: section.name_ar })),
      ],
    },
    { name: 'enrollment_date', label: 'تاريخ التسجيل', kind: 'date', required: true, hint: year ? `ضمن السنة من ${ltr(year.start_date)} إلى ${ltr(year.end_date)}.` : undefined },
  ];

  return (
    <EntityFormDialog
      open={open}
      title="حوّل الطلب إلى طالب"
      description="يُنشأ سجل الطالب، ويُربط ولي الأمر كجهة اتصال أساسية، ويُسجَّل الطالب في الشعبة المختارة دفعة واحدة."
      fields={fields}
      record={record}
      mode="create"
      columns={1}
      submitLabel="حوّل إلى طالب"
      successMessage="حُوّل الطلب إلى طالب."
      send={(payload) => admissionsApi.convert(application.id, payload)}
      onSaved={onSaved}
      onClose={onClose}
    />
  );
}

/* ------------------------------------------------------------------ documents */

function DocumentsPanel({ application, canManage }: { application: AdmissionDetail; canManage: boolean }) {
  const toast = useToast();
  const documents = useResource((signal) => admissionsApi.documents(application.id, signal), `documents-${application.id}`);
  const [uploading, setUploading] = useState(false);
  const [removing, setRemoving] = useState<AdmissionDocument | null>(null);
  const [downloading, setDownloading] = useState<string | null>(null);
  const closed = application.status === 'rejected' || application.status === 'withdrawn';
  const enrolled = application.status === 'enrolled';

  const download = async (document: AdmissionDocument) => {
    setDownloading(document.id);
    try {
      await downloadFile(admissionsApi.documentPath(application.id, document.id));
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل المستند. أعد المحاولة.'));
    } finally {
      setDownloading(null);
    }
  };

  const columns: Column<AdmissionDocument>[] = [
    {
      key: 'name',
      header: 'اسم الملف',
      cell: (row) => (
        <span className={styles.docName}>
          <FileText size={20} strokeWidth={1.75} aria-hidden="true" />
          <bdi>{row.original_name}</bdi>
        </span>
      ),
    },
    { key: 'type', header: 'نوع المستند', cell: (row) => DOCUMENT_TYPES[row.document_type] ?? 'مستند آخر' },
    { key: 'size', header: 'الحجم', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{formatBytes(row.size_bytes)}</bdi> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => (
        <span className={styles.docActions}>
          <IconButton icon={Download} label={`تنزيل ${row.original_name}`} onClick={() => download(row)} disabled={downloading === row.id} />
          {canManage && !enrolled ? <IconButton icon={Trash2} label={`حذف ${row.original_name}`} onClick={() => setRemoving(row)} /> : null}
        </span>
      ),
    },
  ];

  return (
    <Panel
      title="المستندات المرفقة"
      titleId="admission-documents"
      actions={canManage && !closed ? <Button variant="secondary" icon={Upload} onClick={() => setUploading(true)}>ارفع مستنداً</Button> : undefined}
    >
      <DataTable
        caption="المستندات المرفقة"
        columns={columns}
        rows={documents.data ?? []}
        rowKey={(row) => row.id}
        status={documents.status}
        skeletonRows={2}
        errorState={
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل المستندات"
            description={describeLoadError(documents.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={documents.reload}>إعادة المحاولة</Button>}
          />
        }
        emptyState={<EmptyState icon={FileText} title="لا توجد مستندات مرفقة بهذا الطلب." />}
      />
      <UploadDialog
        open={uploading}
        applicationId={application.id}
        onClose={() => setUploading(false)}
        onSaved={() => {
          setUploading(false);
          documents.reload();
        }}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف المستند"
        tone="danger"
        description={<p>سيُحذف المستند «{removing?.original_name}» من الطلب نهائياً، ولا يمكن التراجع عن ذلك.</p>}
        confirmLabel="احذف المستند"
        successMessage="حُذف المستند."
        onConfirm={() => (removing ? admissionsApi.deleteDocument(application.id, removing.id) : Promise.resolve())}
        onDone={() => {
          setRemoving(null);
          documents.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </Panel>
  );
}

const DOCUMENT_OPTIONS = [{ value: '', label: 'اختر نوع المستند' }, ...Object.entries(DOCUMENT_TYPES).map(([value, label]) => ({ value, label }))];
const MAX_BYTES = 5120 * 1024;

/** Multipart upload: document_type + file (pdf/jpg/jpeg/png, ≤ 5 MB). */
function UploadDialog({ open, applicationId, onClose, onSaved }: { open: boolean; applicationId: string; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const [type, setType] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [errors, setErrors] = useState<{ type?: string; file?: string }>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const reset = () => {
    setType('');
    setFile(null);
    setErrors({});
    setFormError(null);
  };

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    const next: { type?: string; file?: string } = {};
    if (!type) next.type = 'اختر نوع المستند.';
    if (!file) next.file = 'اختر ملفاً.';
    else if (!/\.(pdf|jpe?g|png)$/i.test(file.name)) next.file = 'الملفات المسموحة: PDF أو JPG أو PNG.';
    else if (file.size > MAX_BYTES) next.file = 'حجم الملف أكبر من 5 MB.';
    setErrors(next);
    if (next.type || next.file || !file) return;
    const form = new FormData();
    form.append('document_type', type);
    form.append('file', file);
    setSaving(true);
    setFormError(null);
    try {
      await admissionsApi.upload(applicationId, form);
      toast.show('success', 'رُفع المستند.');
      reset();
      onSaved();
    } catch (error) {
      setFormError(describeError(error, 'تعذّر رفع المستند. أعد المحاولة.'));
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog
      open={open}
      title="ارفع مستنداً"
      description="PDF أو JPG أو PNG، بحجم لا يتجاوز 5 MB."
      busy={saving}
      onClose={() => {
        reset();
        onClose();
      }}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving}>
            إلغاء
          </Button>
          <Button type="submit" form="upload-document-form" icon={Upload} loading={saving}>
            ارفع المستند
          </Button>
        </>
      }
    >
      <form id="upload-document-form" className={styles.actions} onSubmit={onSubmit} noValidate>
        {formError ? (
          <Alert tone="error" live="assertive">
            {formError}
          </Alert>
        ) : null}
        <FormField label="نوع المستند" required error={errors.type}>
          {(control) => <Select id={control.id} aria-describedby={control['aria-describedby']} aria-invalid={control['aria-invalid']} value={type} onChange={setType} options={DOCUMENT_OPTIONS} />}
        </FormField>
        <FormField label="الملف" required error={errors.file}>
          {(control) => (
            <div className={styles.fileInput}>
              <input {...control} type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" onChange={(event) => setFile(event.target.files?.[0] ?? null)} />
              {file ? (
                <span className={styles.muted}>
                  <bdi>{file.name}</bdi> — <bdi dir="ltr">{formatBytes(file.size)}</bdi>
                </span>
              ) : null}
            </div>
          )}
        </FormField>
      </form>
    </Dialog>
  );
}

