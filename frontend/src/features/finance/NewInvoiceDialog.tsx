import { useEffect, useState, type FormEvent } from 'react';
import { Plus, Trash2 } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { getAllPages } from '../../lib/api/endpoints';
import { financeApi, type InvoiceInput } from '../../lib/api/finance';
import { enrollmentsApi, groupsApi } from '../../lib/api/groups';
import { studentsApi } from '../../lib/api/people';
import type { Invoice } from '../../lib/api/types';
import { formatMoney } from '../../lib/format';
import { useOptionList } from '../../lib/useOptions';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button, IconButton } from '../../components/ui/Button';
import { Alert } from '../../components/ui/Display';
import { Dialog } from '../../components/ui/Dialog';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { isMoneyInput, sumMoney } from './money';
import { selectControl } from './selectControl';

type Source = 'enrollment' | 'free';
interface Line {
  description: string;
  amount: string;
}

const MAX_LINES = 50;
const EMPTY_LINE: Line = { description: '', amount: '' };

/** Issues an invoice: for an enrollment at its agreed price, or a free invoice of lines for any student. */
export function NewInvoiceDialog({ open, onClose, onSaved }: { open: boolean; onClose: () => void; onSaved: (invoice: Invoice) => void }) {
  const toast = useToast();
  const { currency } = useShellData();
  const [source, setSource] = useState<Source>('enrollment');
  const [groupId, setGroupId] = useState('');
  const [enrollmentId, setEnrollmentId] = useState('');
  const [studentId, setStudentId] = useState('');
  const [lines, setLines] = useState<Line[]>([EMPTY_LINE]);
  const [dueDate, setDueDate] = useState('');
  const [notes, setNotes] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const lineFields = lines.flatMap((_, index) => [`lines.${index}.description`, `lines.${index}.amount`]);
  const saving = useSubmission(['enrollment_id', 'student_id', 'lines', 'due_date', 'notes', ...lineFields]);
  const { reset } = saving;

  const groups = useOptionList((signal) => getAllPages((after, s) => groupsApi.page({}, after, s), signal), open && source === 'enrollment', 'invoice-groups');
  const enrollments = useOptionList(
    (signal) => (groupId ? getAllPages((after, s) => enrollmentsApi.page(Number(groupId), 'active', after, s), signal) : Promise.resolve([])),
    open && source === 'enrollment' && groupId !== '',
    `invoice-enrollments-${groupId}`,
  );
  const students = useOptionList((signal) => getAllPages((after, s) => studentsApi.page({}, after, s), signal), open && source === 'free', 'invoice-students');

  useEffect(() => {
    if (!open) return;
    setSource('enrollment');
    setGroupId('');
    setEnrollmentId('');
    setStudentId('');
    setLines([EMPTY_LINE]);
    setDueDate('');
    setNotes('');
    setErrors({});
    reset();
  }, [open, reset]);

  const error = (name: string) => errors[name] || saving.fieldErrors[name];
  const chosenEnrollment = (enrollments.data ?? []).find((item) => String(item.id) === enrollmentId) ?? null;
  const setLine = (index: number, patch: Partial<Line>) => setLines((current) => current.map((line, i) => (i === index ? { ...line, ...patch } : line)));

  const validate = (): Record<string, string> => {
    const found: Record<string, string> = {};
    if (source === 'enrollment') {
      if (!groupId) found.group_id = 'اختر المجموعة.';
      else if (!enrollmentId) found.enrollment_id = 'اختر تسجيل الطالب.';
    } else {
      if (!studentId) found.student_id = 'اختر الطالب.';
      lines.forEach((line, index) => {
        if (!line.description.trim()) found[`lines.${index}.description`] = 'اكتب وصف البند.';
        if (!isMoneyInput(line.amount)) found[`lines.${index}.amount`] = 'أدخل مبلغاً صحيحاً بمنزلتين عشريتين على الأكثر.';
      });
    }
    return found;
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    const found = validate();
    setErrors(found);
    if (Object.keys(found).length > 0) return;
    const common = { due_date: dueDate || null, notes: notes.trim() || null };
    const body: InvoiceInput =
      source === 'enrollment'
        ? { enrollment_id: Number(enrollmentId), ...common }
        : { student_id: Number(studentId), lines: lines.map((line) => ({ description: line.description.trim(), amount: line.amount.trim() })), ...common };
    const saved = await saving.run(() => financeApi.createInvoice(body));
    if (saved) {
      toast.show('success', `صدرت الفاتورة ${saved.invoice_number} وأُبلغ الطالب.`);
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={open}
      title="فاتورة جديدة"
      size="complex"
      busy={saving.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="new-invoice-form" loading={saving.saving}>
            أصدر الفاتورة
          </Button>
        </>
      }
    >
      <form id="new-invoice-form" onSubmit={submit} noValidate className={page.stack}>
        {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
        <SegmentedControl
          label="نوع الفاتورة"
          value={source}
          onChange={(next) => {
            setSource(next);
            setErrors({});
          }}
          options={[
            { value: 'enrollment', label: 'رسوم تسجيل في مجموعة' },
            { value: 'free', label: 'بنود حرّة' },
          ]}
          disabled={saving.saving}
        />
        {source === 'enrollment' ? (
          <div className={page.formGrid}>
            <FormField label="المجموعة" required error={error('group_id')}>
              {(control) => (
                <Select
                  {...selectControl(control)}
                  value={groupId}
                  onChange={(value) => {
                    setGroupId(value);
                    setEnrollmentId('');
                  }}
                  options={[{ value: '', label: groups.status === 'loading' ? 'جارٍ تحميل المجموعات…' : 'اختر المجموعة' }, ...(groups.data ?? []).map((group) => ({ value: String(group.id), label: group.name }))]}
                />
              )}
            </FormField>
            <FormField label="الطالب المسجّل" required error={error('enrollment_id')} hint={chosenEnrollment ? `يُصدر بند واحد بالسعر المتفق عليه ${formatMoney(chosenEnrollment.agreed_price, currency)}.` : undefined}>
              {(control) => (
                <Select
                  {...selectControl(control)}
                  value={enrollmentId}
                  onChange={setEnrollmentId}
                  disabled={!groupId}
                  options={[
                    { value: '', label: !groupId ? 'اختر المجموعة أولاً' : enrollments.status === 'loading' ? 'جارٍ تحميل التسجيلات…' : (enrollments.data ?? []).length === 0 ? 'لا يوجد طلاب مسجّلون' : 'اختر الطالب' },
                    ...(enrollments.data ?? []).map((item) => ({ value: String(item.id), label: `${item.student?.full_name ?? ''} (${item.student?.student_number ?? ''})` })),
                  ]}
                />
              )}
            </FormField>
          </div>
        ) : (
          <>
            <FormField label="الطالب" required error={error('student_id')}>
              {(control) => (
                <Select
                  {...selectControl(control)}
                  value={studentId}
                  onChange={setStudentId}
                  options={[{ value: '', label: students.status === 'loading' ? 'جارٍ تحميل الطلاب…' : 'اختر الطالب' }, ...(students.data ?? []).map((student) => ({ value: String(student.id), label: `${student.full_name} (${student.student_number})` }))]}
                />
              )}
            </FormField>
            <fieldset className={page.stack}>
              <legend className={page.sectionTitle}>البنود</legend>
              {error('lines') ? <Alert tone="error">{error('lines')}</Alert> : null}
              {lines.map((line, index) => (
                <div key={index} className={page.lineRow}>
                  <FormField label={`وصف البند ${index + 1}`} required error={error(`lines.${index}.description`)}>
                    {(control) => <TextInput {...control} maxLength={255} value={line.description} onChange={(event) => setLine(index, { description: event.target.value })} />}
                  </FormField>
                  <FormField label="المبلغ" required error={error(`lines.${index}.amount`)}>
                    {(control) => <TextInput {...control} dir="ltr" inputMode="decimal" value={line.amount} onChange={(event) => setLine(index, { amount: event.target.value })} />}
                  </FormField>
                  {lines.length > 1 ? <IconButton icon={Trash2} label={`احذف البند ${index + 1}`} onClick={() => setLines((current) => current.filter((_, i) => i !== index))} /> : null}
                </div>
              ))}
              <div className={page.sectionHeader}>
                <Button variant="secondary" icon={Plus} disabled={lines.length >= MAX_LINES} onClick={() => setLines((current) => [...current, EMPTY_LINE])}>
                  أضف بنداً
                </Button>
                <span>
                  الإجمالي: <bdi dir="ltr">{formatMoney(sumMoney(lines.map((line) => line.amount)), currency)}</bdi>
                </span>
              </div>
            </fieldset>
          </>
        )}
        <div className={page.formGrid}>
          <FormField label="تاريخ الاستحقاق" error={error('due_date')}>
            {(control) => <TextInput {...control} type="date" dir="ltr" value={dueDate} onChange={(event) => setDueDate(event.target.value)} />}
          </FormField>
          <div className={page.wide}>
            <FormField label="ملاحظات" error={error('notes')}>
              {(control) => <Textarea {...control} rows={2} maxLength={2000} value={notes} onChange={(event) => setNotes(event.target.value)} />}
            </FormField>
          </div>
        </div>
      </form>
    </Dialog>
  );
}
