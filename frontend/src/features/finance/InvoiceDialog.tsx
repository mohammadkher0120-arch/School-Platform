import { useEffect, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { Ban, CircleAlert, RotateCw } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { financeApi } from '../../lib/api/finance';
import { describeLoadError } from '../../lib/api/messages';
import type { Invoice } from '../../lib/api/types';
import { formatDate, formatMoney } from '../../lib/format';
import { INVOICE_STATUS } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { DataTable } from '../../components/ui/DataTable';
import { Alert, EmptyState, Skeleton, StatusChip } from '../../components/ui/Display';
import { Dialog } from '../../components/ui/Dialog';
import { FormField } from '../../components/ui/FormField';
import { Textarea } from '../../components/ui/Input';
import { DetailList } from '../../components/ui/Records';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { toCents } from './money';

interface InvoiceDialogProps {
  invoiceId: number | null;
  onClose: () => void;
  onChanged?: (invoice: Invoice) => void;
}

/** An invoice with its lines, the payments applied to it and refunds; the administrator voids an unpaid one. */
export function InvoiceDialog({ invoiceId, onClose, onChanged }: InvoiceDialogProps) {
  const { can } = useAuth();
  const { currency } = useShellData();
  const toast = useToast();
  const canManage = can('finance.manage');
  const open = invoiceId !== null;
  const invoice = useResource<Invoice | null>((signal) => (invoiceId === null ? Promise.resolve(null) : financeApi.invoice(invoiceId, signal)), `invoice-${invoiceId ?? 'none'}`);
  const saving = useSubmission(['reason']);
  const [voiding, setVoiding] = useState(false);
  const [reason, setReason] = useState('');
  const [reasonError, setReasonError] = useState('');
  const { reset } = saving;

  useEffect(() => {
    if (!open) return;
    setVoiding(false);
    setReason('');
    setReasonError('');
    reset();
  }, [open, invoiceId, reset]);

  const data = invoice.data && invoice.data.id === invoiceId ? invoice.data : null;
  const money = (amount: string) => <bdi dir="ltr">{formatMoney(amount, currency)}</bdi>;
  const voidable = canManage && data !== null && data.status === 'issued' && toCents(data.amount_paid) === 0;

  const submitVoid = async (event: FormEvent) => {
    event.preventDefault();
    if (!data) return;
    const text = reason.trim();
    if (text.length < 3) return setReasonError('اكتب سبب الإلغاء (3 أحرف على الأقل).');
    setReasonError('');
    const saved = await saving.run(() => financeApi.voidInvoice(data.id, text));
    if (saved) {
      toast.show('success', 'أُلغيت الفاتورة وقُيّد عكسها في كشف الحساب.');
      invoice.setData(saved);
      setVoiding(false);
      onChanged?.(saved);
    }
  };

  return (
    <Dialog
      open={open}
      title={data ? `الفاتورة ${data.invoice_number}` : 'الفاتورة'}
      size="complex"
      busy={saving.saving}
      onClose={onClose}
      footer={
        voiding ? (
          <>
            <Button variant="secondary" onClick={() => setVoiding(false)} disabled={saving.saving}>
              تراجع
            </Button>
            <Button type="submit" form="void-invoice-form" variant="danger" loading={saving.saving}>
              ألغِ الفاتورة
            </Button>
          </>
        ) : (
          <>
            <Button variant="secondary" onClick={onClose}>
              إغلاق
            </Button>
            {voidable ? (
              <Button variant="secondary" icon={Ban} onClick={() => setVoiding(true)}>
                إلغاء الفاتورة
              </Button>
            ) : null}
          </>
        )
      }
    >
      {invoice.status === 'error' ? (
        <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الفاتورة" description={describeLoadError(invoice.error)} action={<Button variant="secondary" icon={RotateCw} onClick={invoice.reload}>إعادة المحاولة</Button>} />
      ) : !data ? (
        <div className={page.stack} aria-hidden="true">
          <Skeleton width="50%" height={20} />
          <Skeleton width="80%" />
          <Skeleton width="70%" />
        </div>
      ) : (
        <div className={page.stack}>
          <DetailList
            items={[
              { label: 'الطالب', value: data.student ? (canManage ? <Link to={`/students/${data.student.id}`} className={page.link}>{data.student.full_name}</Link> : data.student.full_name) : null },
              { label: 'الحالة', value: <StatusChip tone={INVOICE_STATUS[data.status].tone} label={INVOICE_STATUS[data.status].label} /> },
              { label: 'الإجمالي', value: money(data.total_amount) },
              { label: 'المدفوع', value: money(data.amount_paid) },
              { label: 'المتبقي', value: money(data.balance_due) },
              { label: 'تاريخ الاستحقاق', value: data.due_date ? <bdi dir="ltr">{formatDate(data.due_date)}</bdi> : null },
              { label: 'تاريخ الإصدار', value: data.created_at ? <bdi dir="ltr">{formatDate(data.created_at)}</bdi> : null },
              { label: 'ملاحظات', value: data.notes },
            ]}
          />
          {data.status === 'void' ? (
            <Alert tone="warning" title="فاتورة ملغاة">
              {data.void_reason}
            </Alert>
          ) : null}
          <DataTable
            caption="بنود الفاتورة"
            columns={[
              { key: 'description', header: 'البند', cell: (line) => line.description },
              { key: 'amount', header: 'المبلغ', numeric: true, cell: (line) => formatMoney(line.amount, currency) },
            ]}
            rows={data.lines ?? []}
            rowKey={(line) => String(line.id)}
            status="ready"
            emptyState={<EmptyState icon={CircleAlert} title="لا توجد بنود." />}
          />
          {data.allocations && data.allocations.length > 0 ? (
            <DataTable
              caption="الدفعات المطبّقة"
              columns={[
                { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => formatDate(row.created_at) },
                { key: 'amount', header: 'المبلغ', numeric: true, cell: (row) => formatMoney(row.amount, currency) },
              ]}
              rows={data.allocations}
              rowKey={(row) => String(row.id)}
              status="ready"
              emptyState={null}
            />
          ) : null}
          {data.refunds && data.refunds.length > 0 ? (
            <DataTable
              caption="المبالغ المستردة"
              columns={[
                { key: 'number', header: 'رقم الاسترداد', numeric: true, cell: (row) => row.refund_number },
                { key: 'amount', header: 'المبلغ', numeric: true, cell: (row) => formatMoney(row.amount, currency) },
                { key: 'reason', header: 'السبب', cell: (row) => row.reason },
              ]}
              rows={data.refunds}
              rowKey={(row) => String(row.id)}
              status="ready"
              emptyState={null}
            />
          ) : null}
          {voiding ? (
            <form id="void-invoice-form" onSubmit={submitVoid} noValidate className={page.stack}>
              {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
              <FormField label="سبب الإلغاء" required error={reasonError || saving.fieldErrors.reason}>
                {(control) => <Textarea {...control} rows={3} maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />}
              </FormField>
            </form>
          ) : null}
        </div>
      )}
    </Dialog>
  );
}
