import { useState } from 'react';
import { CircleAlert, ReceiptText, RotateCw, Wallet } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { financeApi } from '../../lib/api/finance';
import { describeLoadError } from '../../lib/api/messages';
import type { Invoice, Payment } from '../../lib/api/types';
import { formatDate, formatMoney, todayIso } from '../../lib/format';
import { INVOICE_STATUS, PAYMENT_METHOD } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip } from '../../components/ui/Display';
import { Tabs } from '../../components/ui/Tabs';
import page from '../../components/layout/Page.module.css';
import { InvoiceDialog } from './InvoiceDialog';
import { PaymentDialog } from './PaymentDialog';
import { StatementPanel, SummaryStats } from './StatementPanel';
import styles from './Finance.module.css';

type Tab = 'invoices' | 'payments' | 'statement';

/** Screen (student): what they owe, their invoices, payments and ledger. */
export function MyFinancePage() {
  const { user } = useAuth();
  const { currency } = useShellData();
  const [tab, setTab] = useState<Tab>('invoices');
  const [openInvoice, setOpenInvoice] = useState<number | null>(null);
  const [openPayment, setOpenPayment] = useState<Payment | null>(null);
  const finance = useResource((signal) => financeApi.mine(signal), 'my-finance');
  const status = finance.status === 'error' ? 'error' : finance.data ? 'ready' : 'loading';
  const today = todayIso();
  const nextDue = (finance.data?.invoices ?? [])
    .filter((invoice) => invoice.status !== 'paid' && invoice.status !== 'void' && Number(invoice.balance_due) > 0)
    .sort((a, b) => (a.due_date ?? '9999').localeCompare(b.due_date ?? '9999'))[0];
  const errorState = <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل حسابك المالي" description={describeLoadError(finance.error)} action={<Button variant="secondary" icon={RotateCw} onClick={finance.reload}>إعادة المحاولة</Button>} />;

  const invoiceColumns: Column<Invoice>[] = [
    { key: 'number', header: 'رقم الفاتورة', numeric: true, cell: (row) => row.invoice_number },
    { key: 'item', header: 'البند', cell: (row) => row.lines?.[0]?.description ?? '—', hideOnMobile: true },
    {
      key: 'status',
      header: 'الحالة',
      cell: (row) => (
        <span className={page.cellStack}>
          <StatusChip tone={INVOICE_STATUS[row.status].tone} label={INVOICE_STATUS[row.status].label} />
          {row.status !== 'paid' && row.due_date && row.due_date < today ? <StatusChip tone="error" label="متأخرة" /> : null}
        </span>
      ),
    },
    { key: 'total', header: 'الإجمالي', numeric: true, cell: (row) => formatMoney(row.total_amount, currency) },
    { key: 'balance', header: 'المتبقي', numeric: true, cell: (row) => formatMoney(row.balance_due, currency) },
    { key: 'due', header: 'الاستحقاق', numeric: true, cell: (row) => (row.due_date ? formatDate(row.due_date) : '—'), hideOnMobile: true },
    { key: 'actions', header: 'الإجراءات', action: true, hideHeader: true, cell: (row) => <Button variant="ghost" onClick={() => setOpenInvoice(row.id)}>عرض</Button> },
  ];

  const paymentColumns: Column<Payment>[] = [
    { key: 'receipt', header: 'رقم الإيصال', numeric: true, cell: (row) => row.receipt_number },
    { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => formatDate(row.paid_on) },
    { key: 'amount', header: 'المبلغ', numeric: true, cell: (row) => formatMoney(row.amount, currency) },
    { key: 'method', header: 'الطريقة', cell: (row) => PAYMENT_METHOD[row.method], hideOnMobile: true },
    { key: 'actions', header: 'الإجراءات', action: true, hideHeader: true, cell: (row) => <Button variant="ghost" onClick={() => setOpenPayment(row)}>عرض</Button> },
  ];

  return (
    <>
      <PageHeader title="حسابي المالي" description="فواتيرك ودفعاتك ورصيدك لدى المعهد." breadcrumbs={[{ label: 'حسابي المالي' }]} />
      <div className={page.sections}>
        {finance.status === 'error' ? <Panel>{errorState}</Panel> : <SummaryStats summary={finance.data?.summary ?? null} />}
        {nextDue ? (
          <div className={styles.nextDue}>
            <span className={styles.nextDueText}>
              <strong>
                أقرب استحقاق: فاتورة <bdi dir="ltr">{nextDue.invoice_number}</bdi>
              </strong>
              <span className={page.muted}>
                المتبقي <bdi dir="ltr">{formatMoney(nextDue.balance_due, currency)}</bdi>
                {nextDue.due_date ? (
                  <>
                    {nextDue.due_date < today ? '، تجاوزت موعدها ' : '، تستحق في '}
                    <bdi dir="ltr">{formatDate(nextDue.due_date)}</bdi>
                  </>
                ) : null}
              </span>
            </span>
            <Button variant="secondary" onClick={() => setOpenInvoice(nextDue.id)}>
              اعرض الفاتورة
            </Button>
          </div>
        ) : null}
        <Panel>
          <div className={page.stack}>
            <Tabs
              label="حسابي المالي"
              idPrefix="my-finance"
              value={tab}
              onChange={setTab}
              items={[
                { key: 'invoices', label: 'الفواتير' },
                { key: 'payments', label: 'الدفعات' },
                ...(user?.student_id ? [{ key: 'statement' as const, label: 'كشف الحساب' }] : []),
              ]}
            />
            <div id="my-finance-panel" role="tabpanel" aria-labelledby={`my-finance-tab-${tab}`}>
              {tab === 'invoices' ? (
                <DataTable
                  caption="فواتيري"
                  columns={invoiceColumns}
                  rows={finance.data?.invoices ?? []}
                  rowKey={(row) => String(row.id)}
                  status={status}
                  skeletonRows={4}
                  errorState={errorState}
                  emptyState={<EmptyState icon={ReceiptText} title="لا توجد فواتير." />}
                />
              ) : tab === 'payments' ? (
                <DataTable
                  caption="دفعاتي"
                  columns={paymentColumns}
                  rows={finance.data?.payments ?? []}
                  rowKey={(row) => String(row.id)}
                  status={status}
                  skeletonRows={4}
                  errorState={errorState}
                  emptyState={<EmptyState icon={Wallet} title="لا توجد دفعات مسجّلة." />}
                />
              ) : user?.student_id ? (
                <StatementPanel studentId={user.student_id} />
              ) : null}
            </div>
          </div>
        </Panel>
      </div>
      <InvoiceDialog invoiceId={openInvoice} onClose={() => setOpenInvoice(null)} />
      <PaymentDialog payment={openPayment} canManage={false} onClose={() => setOpenPayment(null)} />
    </>
  );
}
