import { useMemo, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Award, CheckCircle2, CircleAlert, LogOut, Plus, ReceiptText, RotateCw, UsersRound } from 'lucide-react';
import { useAuth } from '../../../app/auth';
import { useShellData } from '../../../app/shell-data';
import { getAllPages } from '../../../lib/api/endpoints';
import { financeApi } from '../../../lib/api/finance';
import { enrollmentsApi } from '../../../lib/api/groups';
import { studentsApi } from '../../../lib/api/people';
import { describeLoadError } from '../../../lib/api/messages';
import type { Enrollment, EnrollmentStatus, Group } from '../../../lib/api/types';
import { formatCount, formatMoney, todayIso } from '../../../lib/format';
import { ENROLLMENT_STATUS, optionsOf } from '../../../lib/labels';
import { useKeyset } from '../../../lib/useKeyset';
import { useOptionList } from '../../../lib/useOptions';
import type { FieldSpec } from '../../../components/forms/entityForm';
import { EntityFormDialog } from '../../../components/forms/EntityFormDialog';
import { Button } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { EmptyState, StatusChip } from '../../../components/ui/Display';
import { ConfirmDialog, FilterBar, FilterSlot, RowMenu } from '../../../components/ui/Records';
import { Select } from '../../../components/ui/Select';
import page from '../../../components/layout/Page.module.css';

type Pending = { kind: 'withdraw' | 'complete' | 'invoice'; enrollment: Enrollment } | null;
const STATUS_FILTER: Array<{ value: 'all' | EnrollmentStatus; label: string }> = [{ value: 'all', label: 'جميع التسجيلات' }, ...optionsOf(ENROLLMENT_STATUS)];

/** The students of the group: enrolment for the administrator, the roster for the group's teacher. */
export function EnrollmentsTab({ group, onChanged }: { group: Group; onChanged: () => void }) {
  const { can } = useAuth();
  const { currency } = useShellData();
  const canEnroll = can('enrollments.manage');
  const canBill = can('finance.manage');
  const navigate = useNavigate();
  const [status, setStatus] = useState<'all' | EnrollmentStatus>('active');
  const [enrolling, setEnrolling] = useState(false);
  const [pending, setPending] = useState<Pending>(null);

  const list = useKeyset<Enrollment>(
    (afterId, signal) => enrollmentsApi.page(group.id, status === 'all' ? undefined : status, afterId, signal),
    `enrollments-${group.id}-${status}`,
  );
  // Active students who do not already hold a seat in this group (picking one of those could only fail).
  const students = useOptionList(
    async (signal) => {
      const [all, seated] = await Promise.all([
        getAllPages((after, s) => studentsApi.page({ status: 'active' }, after, s), signal),
        getAllPages((after, s) => enrollmentsApi.page(group.id, 'active', after, s), signal),
      ]);
      const taken = new Set(seated.map((enrollment) => enrollment.student_id));
      return all.filter((student) => !taken.has(student.id));
    },
    enrolling,
    `enroll-students-${group.id}`,
  );
  const enrollFields = useMemo<FieldSpec[]>(
    () => [
      {
        name: 'student_id',
        label: 'الطالب',
        kind: 'select',
        required: true,
        as: 'integer',
        wide: true,
        options: [
          { value: '', label: students.status === 'loading' ? 'جارٍ تحميل الطلاب…' : 'اختر الطالب' },
          ...(students.data ?? []).map((student) => ({ value: String(student.id), label: `${student.full_name} (${student.student_number})` })),
        ],
      },
      { name: 'agreed_price', label: 'السعر المتفق عليه', kind: 'money', hint: 'اتركه فارغاً لاعتماد سعر الدورة.' },
      { name: 'enrolled_at', label: 'تاريخ التسجيل', kind: 'date' },
      { name: 'notes', label: 'ملاحظات', kind: 'textarea', wide: true, maxLength: 2000 },
    ],
    [students.data, students.status],
  );

  const columns: Column<Enrollment>[] = [
    {
      key: 'student',
      header: 'الطالب',
      cell: (row) => (
        <span className={page.cellStack}>
          <Link to={`/students/${row.student_id}`} className={page.link}>
            {row.student?.full_name}
          </Link>
          <bdi dir="ltr" className={page.secondaryLine}>
            {row.student?.student_number}
          </bdi>
        </span>
      ),
    },
    { key: 'price', header: 'السعر المتفق عليه', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{formatMoney(row.agreed_price, currency)}</bdi> },
    { key: 'enrolled', header: 'تاريخ التسجيل', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.enrolled_at}</bdi> },
    {
      key: 'status',
      header: 'الحالة',
      cell: (row) => (
        <span className={page.cellStack}>
          <StatusChip tone={ENROLLMENT_STATUS[row.status].tone} label={ENROLLMENT_STATUS[row.status].label} />
          {row.withdrawn_at ? <bdi dir="ltr" className={page.secondaryLine}>{row.withdrawn_at}</bdi> : null}
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.student?.full_name ?? ''}`}
          items={[
            ...(canEnroll && row.status === 'active'
              ? [
                  { key: 'complete', label: 'إنهاء الدورة بنجاح', icon: CheckCircle2, onSelect: () => setPending({ kind: 'complete', enrollment: row }) },
                  { key: 'withdraw', label: 'سحب الطالب من المجموعة', icon: LogOut, tone: 'danger' as const, onSelect: () => setPending({ kind: 'withdraw', enrollment: row }) },
                ]
              : []),
            ...(canBill ? [{ key: 'invoice', label: 'إصدار فاتورة للتسجيل', icon: ReceiptText, onSelect: () => setPending({ kind: 'invoice', enrollment: row }) }] : []),
            ...(row.status === 'completed' ? [{ key: 'certificate', label: 'شهادة الإتمام', icon: Award, onSelect: () => navigate(`/certificates/${row.id}`) }] : []),
          ]}
        />
      ),
    },
  ];

  const confirmCopy = pending
    ? {
        withdraw: { title: 'سحب الطالب', text: `سيُسحب «${pending.enrollment.student?.full_name}» من المجموعة اليوم، ويخرج من دردشتها ويفقد الوصول إليها.`, label: 'اسحب الطالب', done: 'سُحب الطالب من المجموعة.' },
        complete: { title: 'إنهاء الدورة', text: `سيُسجَّل أن «${pending.enrollment.student?.full_name}» أكمل الدورة. يبقى قادراً على قراءة محتوى المجموعة.`, label: 'أنهِ الدورة', done: 'سُجّل إكمال الدورة.' },
        invoice: { title: 'إصدار فاتورة', text: `ستصدر فاتورة لـ«${pending.enrollment.student?.full_name}» بالسعر المتفق عليه ${formatMoney(pending.enrollment.agreed_price, currency)}.`, label: 'أصدر الفاتورة', done: 'صدرت الفاتورة.' },
      }[pending.kind]
    : null;

  return (
    <div className={page.stack}>
      <div className={page.sectionHeader}>
        <FilterBar label="تصفية التسجيلات">
          <FilterSlot>
            <Select ariaLabel="حالة التسجيل" value={status} onChange={setStatus} options={STATUS_FILTER} />
          </FilterSlot>
        </FilterBar>
        {canEnroll ? (
          <Button icon={Plus} onClick={() => setEnrolling(true)} disabled={group.status === 'completed' || group.status === 'cancelled'}>
            سجّل طالباً
          </Button>
        ) : null}
      </div>
      <DataTable
        caption="طلاب المجموعة"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الطلاب" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={UsersRound} title={status === 'active' ? 'لا يوجد طلاب مسجّلون حالياً.' : 'لا توجد تسجيلات بهذه الحالة.'} action={canEnroll && status === 'active' ? <Button icon={Plus} onClick={() => setEnrolling(true)}>سجّل طالباً</Button> : undefined} />}
        footer={{
          hasMore: list.hasMore,
          loadingMore: list.loadingMore,
          loadMoreFailed: Boolean(list.loadMoreError),
          onLoadMore: list.loadMore,
          countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'تسجيل' : 'تسجيلات'} — السعة ${group.capacity}`,
        }}
      />
      <EntityFormDialog
        open={enrolling}
        title="تسجيل طالب في المجموعة"
        description="يدخل الطالب دردشة المجموعة ويصل إلى محتواها فور تسجيله."
        fields={enrollFields}
        record={{ enrolled_at: todayIso() }}
        mode="create"
        submitLabel="سجّل الطالب"
        successMessage="سُجّل الطالب في المجموعة."
        send={(payload) => enrollmentsApi.enroll(group.id, payload)}
        onSaved={() => {
          setEnrolling(false);
          list.reload();
          onChanged();
        }}
        onClose={() => setEnrolling(false)}
      />
      <ConfirmDialog
        open={pending !== null}
        title={confirmCopy?.title ?? ''}
        description={<p>{confirmCopy?.text}</p>}
        confirmLabel={confirmCopy?.label ?? ''}
        tone={pending?.kind === 'withdraw' ? 'danger' : 'primary'}
        successMessage={confirmCopy?.done}
        onConfirm={() => {
          if (!pending) return Promise.resolve();
          if (pending.kind === 'invoice') return financeApi.createInvoice({ enrollment_id: pending.enrollment.id });
          return pending.kind === 'withdraw'
            ? enrollmentsApi.update(pending.enrollment.id, { status: 'withdrawn', withdrawn_at: todayIso() })
            : enrollmentsApi.update(pending.enrollment.id, { status: 'completed' });
        }}
        onDone={() => {
          const kind = pending?.kind;
          setPending(null);
          if (kind !== 'invoice') {
            list.reload();
            onChanged();
          }
        }}
        onClose={() => setPending(null)}
      />
    </div>
  );
}
