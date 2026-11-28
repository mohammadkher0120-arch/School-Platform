import { useMemo, useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQueryAction } from '../../lib/useQueryAction';
import { Banknote, CircleAlert, FilePlus2, ReceiptText, RotateCw, Wallet } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { dashboardApi } from '../../lib/api/dashboard';
import { getAllPages } from '../../lib/api/endpoints';
import { financeApi } from '../../lib/api/finance';
import { describeLoadError } from '../../lib/api/messages';
import { studentsApi } from '../../lib/api/people';
import type { Invoice, InvoiceStatus, Payment } from '../../lib/api/types';
import { formatCount, formatDate, formatMoney, todayIso } from '../../lib/format';
import { INVOICE_STATUS, optionsOf, PAYMENT_METHOD } from '../../lib/labels';
import { useKeyset, useResource } from '../../lib/useKeyset';
import { useOptionList } from '../../lib/useOptions';
import type { FieldSpec } from '../../components/forms/entityForm';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip } from '../../components/ui/Display';
import { FilterBar, FilterSlot } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import { Tabs } from '../../components/ui/Tabs';
import page from '../../components/layout/Page.module.css';
import { InvoiceDialog } from './InvoiceDialog';
import { MoneyBand } from './MoneyBand';
import { NewInvoiceDialog } from './NewInvoiceDialog';
import { PaymentDialog } from './PaymentDialog';

type Tab = 'invoices' | 'payments';
type StatusFilter = 'all' | InvoiceStatus;
const STATUS_FILTER: Array<{ value: StatusFilter; label: string }> = [{ value: 'all', label: 'جميع الحالات' }, ...optionsOf(INVOICE_STATUS)];

/** Screen (administrator): the institute's finance figures, invoices and payments, filterable by student. */
export function FinancePage() {
  const { currency } = useShellData();
  const [params, setParams] = useSearchParams();
  const tab: Tab = params.get('tab') === 'payments' ? 'payments' : 'invoices';
  const studentFilter = params.get('student_id') ?? 'all';
  const [creating, setCreating] = useState<'invoice' | 'payment' | null>(null);
  const [generation, setGeneration] = useState(0);
  useQueryAction('invoice', () => setCreating('invoice'));
  const dashboard = useResource((signal) => dashboardApi.get(signal), `finance-figures-${generation}`);
  const students = useOptionList((signal) => getAllPages((after, s) => studentsApi.page({}, after, s), signal), true, 'finance-students');
  const figures = dashboard.data?.perspective === 'institute_admin' ? dashboard.data.metrics.finance : null;
  const money = (value: string | undefined) => (value !== undefined ? <bdi dir="ltr">{formatMoney(value, currency)}</bdi> : null);

  const setParam = (name: string, value: string | null) => {
    const next = new URLSearchParams(params);
    if (value === null) next.delete(name);
    else next.set(name, value);
    setParams(next, { replace: true });
  };

  const studentOptions = useMemo(
    () => [{ value: 'all', label: 'جميع الطلاب' }, ...(students.data ?? []).map((student) => ({ value: String(student.id), label: `${student.full_name} (${student.student_number})` }))],
    [students.data],
  );
  const changed = () => setGeneration((value) => value + 1);
  const studentId = studentFilter === 'all' ? undefined : Number(studentFilter);

  return (
    <>
      <PageHeader
        title="المالية"
        description="الفواتير والدفعات وأرصدة الطلاب."
        breadcrumbs={[{ label: 'المالية' }]}
        actions={
          <div className={page.actionsRow}>
            <Button variant="secondary" icon={Banknote} onClick={() => setCreating('payment')}>
              تسجيل دفعة
            </Button>
            <Button icon={FilePlus2} onClick={() => setCreating('invoice')}>
              فاتورة جديدة
            </Button>
          </div>
        }
      />
      <div className={page.sections}>
        {dashboard.status === 'error' ? (
          <Panel>
            <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الأرقام المالية" description={describeLoadError(dashboard.error)} action={<Button variant="secondary" icon={RotateCw} onClick={dashboard.reload}>إعادة المحاولة</Button>} />
          </Panel>
        ) : (
          <MoneyBand
            lead={{ label: 'المحصّل حتى اليوم', value: figures ? money(figures.collected) : undefined }}
            note={figures ? (Number(figures.outstanding) > 0 ? 'المبالغ المستحقة تنتظر التحصيل؛ سجّل الدفعات من «تسجيل دفعة».' : 'لا مبالغ مستحقة على الطلاب الآن.') : undefined}
            bar={figures && Number(figures.invoiced) > 0 ? { ratio: Number(figures.collected) / Number(figures.invoiced), label: `حُصّل ${Math.round((Number(figures.collected) / Number(figures.invoiced)) * 100)}% من إجمالي المفوتر` } : null}
            figures={[
              { key: 'invoiced', label: 'إجمالي المفوتر', value: figures ? money(figures.invoiced) : undefined },
              { key: 'outstanding', label: 'المستحق على الطلاب', value: figures ? money(figures.outstanding) : undefined, attention: figures ? Number(figures.outstanding) > 0 : false },
              { key: 'overdue', label: 'فواتير متأخرة', value: figures ? formatCount(figures.overdue_invoices) : undefined, attention: figures ? figures.overdue_invoices > 0 : false },
              { key: 'collected', label: 'المحصّل', value: figures ? money(figures.collected) : undefined },
            ]}
          />
        )}
        <Panel>
          <div className={page.stack}>
            <Tabs
              label="المالية"
              idPrefix="finance"
              value={tab}
              onChange={(next) => setParam('tab', next === 'payments' ? 'payments' : null)}
              items={[
                { key: 'invoices', label: 'الفواتير' },
                { key: 'payments', label: 'الدفعات' },
              ]}
            />
            <div id="finance-panel" role="tabpanel" aria-labelledby={`finance-tab-${tab}`} className={page.stack}>
              {tab === 'invoices' ? (
                <InvoicesTable refreshKey={generation} studentId={studentId} studentFilter={studentFilter} studentOptions={studentOptions} onStudent={(value) => setParam('student_id', value === 'all' ? null : value)} onChanged={changed} />
              ) : (
                <PaymentsTable refreshKey={generation} studentId={studentId} studentFilter={studentFilter} studentOptions={studentOptions} onStudent={(value) => setParam('student_id', value === 'all' ? null : value)} onChanged={changed} />
              )}
            </div>
          </div>
        </Panel>
      </div>
      <NewInvoiceDialog
        open={creating === 'invoice'}
        onClose={() => setCreating(null)}
        onSaved={() => {
          setCreating(null);
          setParam('tab', null);
          changed();
        }}
      />
      <RecordPaymentDialog
        open={creating === 'payment'}
        studentId={studentId}
        studentOptions={studentOptions.slice(1)}
        onClose={() => setCreating(null)}
        onSaved={() => {
          setCreating(null);
          setParam('tab', 'payments');
          changed();
        }}
      />
    </>
  );
}

interface TableProps {
  /** Changes after any write, so the list reloads without losing an open dialog. */
  refreshKey: number;
  studentId: number | undefined;
  studentFilter: string;
  studentOptions: Array<{ value: string; label: string }>;
  onStudent: (value: string) => void;
  onChanged: () => void;
}

function InvoicesTable({ refreshKey, studentId, studentFilter, studentOptions, onStudent, onChanged }: TableProps) {
  const { currency } = useShellData();
  const [status, setStatus] = useState<StatusFilter>('all');
  const [openId, setOpenId] = useState<number | null>(null);
  const list = useKeyset<Invoice>((afterId, signal) => financeApi.invoices({ student_id: studentId, status: status === 'all' ? undefined : status }, afterId, signal), `invoices-${studentId ?? 'all'}-${status}-${refreshKey}`);
  const today = todayIso();

  const columns: Column<Invoice>[] = [
    { key: 'number', header: 'رقم الفاتورة', numeric: true, cell: (row) => row.invoice_number },
    { key: 'student', header: 'الطالب', cell: (row) => (row.student ? <Link to={`/students/${row.student.id}`} className={page.link}>{row.student.full_name}</Link> : null) },
    {
      key: 'status',
      header: 'الحالة',
      cell: (row) => (
        <span className={page.cellStack}>
          <StatusChip tone={INVOICE_STATUS[row.status].tone} label={INVOICE_STATUS[row.status].label} />
          {row.status !== 'paid' && row.status !== 'void' && row.due_date && row.due_date < today ? <StatusChip tone="error" label="متأخرة" /> : null}
        </span>
      ),
    },
    { key: 'total', header: 'الإجمالي', numeric: true, cell: (row) => formatMoney(row.total_amount, currency) },
    { key: 'balance', header: 'المتبقي', numeric: true, cell: (row) => formatMoney(row.balance_due, currency), hideOnMobile: true },
    { key: 'due', header: 'الاستحقاق', numeric: true, cell: (row) => (row.due_date ? formatDate(row.due_date) : '—'), hideOnMobile: true },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <Button variant="ghost" onClick={() => setOpenId(row.id)}>
          عرض
        </Button>
      ),
    },
  ];

  return (
    <>
      <FilterBar
        label="تصفية الفواتير"
        onClear={studentFilter !== 'all' || status !== 'all' ? () => { setStatus('all'); onStudent('all'); } : null}
      >
        <FilterSlot>
          <Select ariaLabel="الطالب" value={studentFilter} options={studentOptions} onChange={onStudent} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="حالة الفاتورة" value={status} options={STATUS_FILTER} onChange={setStatus} />
        </FilterSlot>
      </FilterBar>
      <DataTable
        caption="الفواتير"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        selectedKey={openId !== null ? String(openId) : null}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الفواتير" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={ReceiptText} title="لا توجد فواتير مطابقة." description="أصدر فاتورة جديدة أو غيّر عوامل التصفية." />}
        footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore }}
      />
      <InvoiceDialog
        invoiceId={openId}
        onClose={() => setOpenId(null)}
        onChanged={(saved) => {
          list.update((items) => items.map((item) => (item.id === saved.id ? { ...item, ...saved } : item)));
          onChanged();
        }}
      />
    </>
  );
}

function PaymentsTable({ refreshKey, studentId, studentFilter, studentOptions, onStudent, onChanged }: TableProps) {
  const { currency } = useShellData();
  const [opened, setOpened] = useState<Payment | null>(null);
  const list = useKeyset<Payment>((afterId, signal) => financeApi.payments(studentId, afterId, signal), `payments-${studentId ?? 'all'}-${refreshKey}`);

  const columns: Column<Payment>[] = [
    { key: 'receipt', header: 'رقم الإيصال', numeric: true, cell: (row) => row.receipt_number },
    { key: 'student', header: 'الطالب', cell: (row) => (row.student ? <Link to={`/students/${row.student.id}`} className={page.link}>{row.student.full_name}</Link> : null) },
    { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => formatDate(row.paid_on) },
    { key: 'amount', header: 'المبلغ', numeric: true, cell: (row) => formatMoney(row.amount, currency) },
    { key: 'method', header: 'الطريقة', cell: (row) => PAYMENT_METHOD[row.method], hideOnMobile: true },
    { key: 'unallocated', header: 'غير موزّع', numeric: true, cell: (row) => formatMoney(row.unallocated_amount ?? '0.00', currency), hideOnMobile: true },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <Button variant="ghost" onClick={() => setOpened(row)}>
          عرض
        </Button>
      ),
    },
  ];

  return (
    <>
      <FilterBar label="تصفية الدفعات" onClear={studentFilter !== 'all' ? () => onStudent('all') : null}>
        <FilterSlot>
          <Select ariaLabel="الطالب" value={studentFilter} options={studentOptions} onChange={onStudent} />
        </FilterSlot>
      </FilterBar>
      <DataTable
        caption="الدفعات"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        selectedKey={opened ? String(opened.id) : null}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الدفعات" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={Wallet} title="لا توجد دفعات مسجّلة." />}
        footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore }}
      />
      <PaymentDialog
        payment={opened}
        canManage
        onClose={() => setOpened(null)}
        onChanged={(saved) => {
          list.update((items) => items.map((item) => (item.id === saved.id ? saved : item)));
          onChanged();
        }}
      />
    </>
  );
}

interface RecordPaymentDialogProps {
  open: boolean;
  studentId: number | undefined;
  studentOptions: Array<{ value: string; label: string }>;
  onClose: () => void;
  onSaved: (payment: Payment) => void;
}

function RecordPaymentDialog({ open, studentId, studentOptions, onClose, onSaved }: RecordPaymentDialogProps) {
  const fields = useMemo<FieldSpec[]>(
    () => [
      { name: 'student_id', label: 'الطالب', kind: 'select', required: true, as: 'integer', wide: true, options: [{ value: '', label: 'اختر الطالب' }, ...studentOptions] },
      { name: 'amount', label: 'المبلغ', kind: 'money', required: true },
      { name: 'method', label: 'طريقة الدفع', kind: 'select', required: true, options: optionsOf(PAYMENT_METHOD) },
      { name: 'paid_on', label: 'تاريخ الدفع', kind: 'date', hint: 'لا يكون في المستقبل.' },
      { name: 'reference', label: 'المرجع', dir: 'ltr', maxLength: 100, hint: 'رقم الحوالة أو الشيك إن وُجد.' },
      { name: 'notes', label: 'ملاحظات', kind: 'textarea', wide: true, maxLength: 500 },
      { name: 'auto_allocate', label: 'وزّع الدفعة على الفواتير المفتوحة تلقائياً (الأقدم استحقاقاً أولاً)', kind: 'boolean', wide: true },
    ],
    [studentOptions],
  );
  const record = useMemo(() => ({ student_id: studentId ?? '', method: 'cash', paid_on: todayIso(), auto_allocate: true }), [studentId]);

  return (
    <EntityFormDialog
      open={open}
      title="تسجيل دفعة"
      fields={fields}
      record={record}
      mode="create"
      submitLabel="سجّل الدفعة"
      successMessage="سُجّلت الدفعة."
      send={({ auto_allocate: autoAllocate, ...rest }) => financeApi.recordPayment(autoAllocate === true ? { ...rest, auto_allocate: true } : rest)}
      onSaved={onSaved}
      onClose={onClose}
    />
  );
}
