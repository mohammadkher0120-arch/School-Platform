import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { Split, Undo2, Wand2 } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { getAllPages } from '../../lib/api/endpoints';
import { financeApi } from '../../lib/api/finance';
import type { Payment } from '../../lib/api/types';
import { formatDate, formatMoney } from '../../lib/format';
import { PAYMENT_METHOD } from '../../lib/labels';
import { useOptionList } from '../../lib/useOptions';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { DataTable } from '../../components/ui/DataTable';
import { Alert } from '../../components/ui/Display';
import { Dialog } from '../../components/ui/Dialog';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { DetailList } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { isMoneyInput, isPositive, minMoney, toCents } from './money';
import { selectControl } from './selectControl';

type Mode = 'view' | 'allocate' | 'refund';
/** The refund source: the unallocated part of the payment, or an invoice it was applied to. */
const UNALLOCATED = 'unallocated';

interface PaymentDialogProps {
  payment: Payment | null;
  /** Administrator actions (allocate, refund); a student only reads. */
  canManage: boolean;
  onClose: () => void;
  onChanged?: (payment: Payment) => void;
}

/** A payment with where it went; the administrator applies its remainder to invoices or refunds part of it. */
export function PaymentDialog({ payment, canManage, onClose, onChanged }: PaymentDialogProps) {
  const toast = useToast();
  const { currency } = useShellData();
  const [current, setCurrent] = useState<Payment | null>(payment);
  const [mode, setMode] = useState<Mode>('view');
  const [invoiceId, setInvoiceId] = useState('');
  const [amount, setAmount] = useState('');
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const saving = useSubmission(['amount', 'reason', 'invoice_id', 'allocations', 'allocations.0.amount', 'allocations.0.invoice_id']);
  const { reset } = saving;
  const open = payment !== null;

  useEffect(() => {
    setCurrent(payment);
    setMode('view');
    reset();
  }, [payment, reset]);

  const openInvoices = useOptionList(
    (signal) =>
      current
        ? getAllPages((after, s) => financeApi.invoices({ student_id: current.student_id }, after, s), signal).then((items) => items.filter((item) => item.status === 'issued' || item.status === 'partially_paid'))
        : Promise.resolve([]),
    open && mode === 'allocate',
    `open-invoices-${current?.student_id ?? 'none'}`,
  );

  /** Money applied to each invoice and not yet refunded, the most a refund against that invoice may return. */
  const refundable = useMemo(() => {
    const byInvoice = new Map<number, { number: string; cents: number }>();
    for (const allocation of current?.allocations ?? []) {
      const entry = byInvoice.get(allocation.invoice_id) ?? { number: allocation.invoice_number ?? String(allocation.invoice_id), cents: 0 };
      entry.cents += toCents(allocation.amount);
      byInvoice.set(allocation.invoice_id, entry);
    }
    for (const refund of current?.refunds ?? []) {
      if (refund.invoice_id === null) continue;
      const entry = byInvoice.get(refund.invoice_id);
      if (entry) entry.cents -= toCents(refund.amount);
    }
    return [...byInvoice.entries()].filter(([, entry]) => entry.cents > 0);
  }, [current]);

  const unallocated = current?.unallocated_amount ?? '0.00';
  const canAllocate = canManage && isPositive(unallocated);
  const canRefund = canManage && (isPositive(unallocated) || refundable.length > 0);
  const money = (value: string | undefined) => (value === undefined ? null : <bdi dir="ltr">{formatMoney(value, currency)}</bdi>);

  const start = (next: Mode) => {
    setMode(next);
    setInvoiceId(next === 'refund' && !isPositive(unallocated) && refundable[0] ? String(refundable[0][0]) : next === 'refund' ? UNALLOCATED : '');
    setAmount(next === 'allocate' || next === 'refund' ? (isPositive(unallocated) && next === 'allocate' ? unallocated : '') : '');
    setReason('');
    setErrors({});
    reset();
  };

  const done = (saved: Payment, message: string) => {
    toast.show('success', message);
    setCurrent(saved);
    setMode('view');
    onChanged?.(saved);
  };

  const autoAllocate = async () => {
    if (!current) return;
    const saved = await saving.run(() => financeApi.allocate(current.id, { auto_allocate: true }));
    if (saved) done(saved, 'وُزّعت الدفعة على الفواتير المفتوحة.');
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!current) return;
    const found: Record<string, string> = {};
    if (mode === 'allocate' && !invoiceId) found.invoice_id = 'اختر الفاتورة.';
    if (!isMoneyInput(amount) || !isPositive(amount)) found.amount = 'أدخل مبلغاً أكبر من صفر بمنزلتين عشريتين على الأكثر.';
    if (mode === 'refund' && reason.trim().length < 3) found.reason = 'اكتب سبب الاسترداد (3 أحرف على الأقل).';
    setErrors(found);
    if (Object.keys(found).length > 0) return;

    if (mode === 'allocate') {
      const saved = await saving.run(() => financeApi.allocate(current.id, { allocations: [{ invoice_id: Number(invoiceId), amount: amount.trim() }] }));
      if (saved) done(saved, 'طُبّق المبلغ على الفاتورة.');
    } else {
      const saved = await saving.run(() =>
        financeApi.refund(current.id, { amount: amount.trim(), reason: reason.trim(), invoice_id: invoiceId === UNALLOCATED ? null : Number(invoiceId) }),
      );
      if (saved) done(saved, 'سُجّل الاسترداد.');
    }
  };

  const error = (name: string) => errors[name] || saving.fieldErrors[name] || (name === 'amount' ? saving.fieldErrors['allocations.0.amount'] : undefined);
  const chosenInvoice = (openInvoices.data ?? []).find((item) => String(item.id) === invoiceId) ?? null;

  return (
    <Dialog
      open={open}
      title={current ? `الدفعة ${current.receipt_number}` : 'الدفعة'}
      size="complex"
      busy={saving.saving}
      onClose={onClose}
      footer={
        mode === 'view' ? (
          <>
            <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
              إغلاق
            </Button>
            {canAllocate ? (
              <>
                <Button variant="secondary" icon={Wand2} loading={saving.saving} onClick={autoAllocate}>
                  توزيع تلقائي
                </Button>
                <Button variant="secondary" icon={Split} onClick={() => start('allocate')} disabled={saving.saving}>
                  تطبيق على فاتورة
                </Button>
              </>
            ) : null}
            {canRefund ? (
              <Button variant="secondary" icon={Undo2} onClick={() => start('refund')} disabled={saving.saving}>
                استرداد
              </Button>
            ) : null}
          </>
        ) : (
          <>
            <Button variant="secondary" onClick={() => setMode('view')} disabled={saving.saving}>
              تراجع
            </Button>
            <Button type="submit" form="payment-action-form" variant={mode === 'refund' ? 'danger' : 'primary'} loading={saving.saving}>
              {mode === 'refund' ? 'سجّل الاسترداد' : 'طبّق المبلغ'}
            </Button>
          </>
        )
      }
    >
      {current ? (
        <div className={page.stack}>
          {mode === 'view' && saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
          <DetailList
            items={[
              ...(current.student ? [{ label: 'الطالب', value: canManage ? <Link to={`/students/${current.student.id}`} className={page.link}>{current.student.full_name}</Link> : current.student.full_name }] : []),
              { label: 'تاريخ الدفع', value: <bdi dir="ltr">{formatDate(current.paid_on)}</bdi> },
              { label: 'المبلغ', value: money(current.amount) },
              { label: 'طريقة الدفع', value: PAYMENT_METHOD[current.method] },
              // The student's own finance view carries the payment without its allocation figures: omit them there.
              ...(current.allocated_amount !== undefined
                ? [
                    { label: 'المطبّق على الفواتير', value: money(current.allocated_amount) },
                    { label: 'المسترد', value: money(current.refunded_amount) },
                    { label: 'رصيد غير موزّع', value: money(current.unallocated_amount) },
                  ]
                : []),
              { label: 'المرجع', value: current.reference ? <bdi dir="ltr">{current.reference}</bdi> : null },
              { label: 'ملاحظات', value: current.notes },
            ]}
          />
          {current.allocations && current.allocations.length > 0 ? (
            <DataTable
              caption="الفواتير المسدّدة بهذه الدفعة"
              columns={[
                { key: 'invoice', header: 'الفاتورة', numeric: true, cell: (row) => row.invoice_number ?? row.invoice_id },
                { key: 'amount', header: 'المبلغ', numeric: true, cell: (row) => formatMoney(row.amount, currency) },
              ]}
              rows={current.allocations}
              rowKey={(row) => String(row.id)}
              status="ready"
              emptyState={null}
            />
          ) : null}
          {current.refunds && current.refunds.length > 0 ? (
            <DataTable
              caption="المبالغ المستردة"
              columns={[
                { key: 'number', header: 'رقم الاسترداد', numeric: true, cell: (row) => row.refund_number },
                { key: 'amount', header: 'المبلغ', numeric: true, cell: (row) => formatMoney(row.amount, currency) },
                { key: 'reason', header: 'السبب', cell: (row) => row.reason },
              ]}
              rows={current.refunds}
              rowKey={(row) => String(row.id)}
              status="ready"
              emptyState={null}
            />
          ) : null}
          {mode !== 'view' ? (
            <form id="payment-action-form" onSubmit={submit} noValidate className={page.stack}>
              <h3 className={page.sectionTitle}>{mode === 'allocate' ? 'تطبيق على فاتورة' : 'استرداد'}</h3>
              {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
              <div className={page.formGrid}>
                {mode === 'allocate' ? (
                  <FormField label="الفاتورة" required error={error('invoice_id')} hint={chosenInvoice ? `المتبقي عليها ${formatMoney(chosenInvoice.balance_due, currency)}.` : undefined}>
                    {(control) => (
                      <Select
                        {...selectControl(control)}
                        value={invoiceId}
                        onChange={(value) => {
                          setInvoiceId(value);
                          const invoice = (openInvoices.data ?? []).find((item) => String(item.id) === value);
                          if (invoice) setAmount(minMoney(unallocated, invoice.balance_due));
                        }}
                        options={[
                          { value: '', label: openInvoices.status === 'loading' ? 'جارٍ تحميل الفواتير…' : (openInvoices.data ?? []).length === 0 ? 'لا توجد فواتير مفتوحة' : 'اختر الفاتورة' },
                          ...(openInvoices.data ?? []).map((item) => ({ value: String(item.id), label: `${item.invoice_number} — ${formatMoney(item.balance_due, currency)}` })),
                        ]}
                      />
                    )}
                  </FormField>
                ) : (
                  <FormField label="مصدر المبلغ المسترد" required error={error('invoice_id')}>
                    {(control) => (
                      <Select
                        {...selectControl(control)}
                        value={invoiceId}
                        onChange={setInvoiceId}
                        options={[
                          ...(isPositive(unallocated) ? [{ value: UNALLOCATED, label: `الرصيد غير الموزّع — ${formatMoney(unallocated, currency)}` }] : []),
                          ...refundable.map(([id, entry]) => ({ value: String(id), label: `الفاتورة ${entry.number} — حتى ${formatMoney((entry.cents / 100).toFixed(2), currency)}` })),
                        ]}
                      />
                    )}
                  </FormField>
                )}
                <FormField label="المبلغ" required error={error('amount')}>
                  {(control) => <TextInput {...control} dir="ltr" inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} />}
                </FormField>
                {mode === 'refund' ? (
                  <div className={page.wide}>
                    <FormField label="سبب الاسترداد" required error={error('reason')} hint={invoiceId !== UNALLOCATED ? 'تعود الفاتورة مفتوحة بقدر المبلغ المسترد.' : undefined}>
                      {(control) => <Textarea {...control} rows={2} maxLength={500} value={reason} onChange={(event) => setReason(event.target.value)} />}
                    </FormField>
                  </div>
                ) : null}
              </div>
            </form>
          ) : null}
        </div>
      ) : null}
    </Dialog>
  );
}
