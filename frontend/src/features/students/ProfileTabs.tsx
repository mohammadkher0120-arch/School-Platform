import { useState } from 'react';
import { CalendarCheck, CircleAlert, Clock, Download, FileText, Percent, RotateCw, Scale, ShieldCheck, UserRoundX, UsersRound, Wallet, CreditCard } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useAcademicSelection } from '../../app/shell-data';
import { api, ApiError, downloadFile, type Envelope, type Page } from '../../lib/api/client';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { AcademicTerm, AcademicYear, AttendanceMonth, AttendanceTotals, ClassSection, Enrollment, GuardianLink, Invoice, StudentBalance, StudentDetail } from '../../lib/api/types';
import { formatCount, formatDate, formatMoney, formatPercent, todayIso } from '../../lib/format';
import { useGradeNames } from '../../lib/useGradeNames';
import { useResource } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { Alert, EmptyState, Skeleton, Stat, StatusChip, type StatusTone } from '../../components/ui/Display';
import { useToast } from '../../components/ui/Toast';
import styles from './StudentProfilePage.module.css';

/* ------------------------------------------------------------------ shared */

function LoadError({ error, onRetry, title }: { error: unknown; onRetry: () => void; title: string }) {
  return (
    <EmptyState
      tone="error"
      icon={CircleAlert}
      title={title}
      description={describeLoadError(error)}
      action={<Button variant="secondary" icon={RotateCw} onClick={onRetry}>إعادة المحاولة</Button>}
    />
  );
}

async function allPages<T>(path: string, query: Record<string, string | undefined>, signal: AbortSignal): Promise<T[]> {
  const rows: T[] = [];
  let after: string | null = null;
  do {
    const page: Page<T> = await api.get<Page<T>>(path, { ...query, after_id: after ?? undefined }, signal);
    rows.push(...page.data);
    after = page.meta.next_after_id;
  } while (after);
  return rows;
}

const yesNo = (value: boolean) => (value ? 'نعم' : 'لا');

/* ------------------------------------------------------------------ enrollment */

const ENROLLMENT_STATUS: Record<string, { label: string; tone: StatusTone }> = {
  active: { label: 'نشط', tone: 'success' },
  suspended: { label: 'موقوف', tone: 'warning' },
  transferred: { label: 'منقول', tone: 'neutral' },
  withdrawn: { label: 'منسحب', tone: 'neutral' },
  promoted: { label: 'مُرفَّع', tone: 'neutral' },
  retained: { label: 'معيد', tone: 'neutral' },
  graduated: { label: 'متخرج', tone: 'neutral' },
};

interface EnrollmentRow {
  enrollment: Enrollment;
  year: AcademicYear;
  sectionName: string | null;
}

export function EnrollmentTab({ studentId }: { studentId: string }) {
  const { can } = useAuth();
  const grades = useGradeNames();
  const canSections = can('academic.sections.view');
  const history = useResource(async (signal) => {
    const years = await allPages<AcademicYear>('/api/academic/years', {}, signal);
    const perYear = await Promise.all(
      years.map(async (year) => {
        const page = await api.get<Page<Enrollment>>(`/api/academic/years/${year.id}/enrollments`, { student_id: studentId }, signal);
        return Promise.all(
          page.data.map(async (enrollment): Promise<EnrollmentRow> => {
            let sectionName: string | null = null;
            if (canSections) {
              try {
                const section = await api.get<Envelope<ClassSection>>(`/api/academic/years/${year.id}/sections/${enrollment.class_section_id}`, undefined, signal);
                sectionName = section.data.name_ar;
              } catch {
                sectionName = null;
              }
            }
            return { enrollment, year, sectionName };
          }),
        );
      }),
    );
    return perYear.flat();
  }, `enrollments-${studentId}`);

  if (history.status === 'error') return <LoadError error={history.error} onRetry={history.reload} title="تعذّر تحميل التسجيل الدراسي" />;

  const rows = history.data ?? [];
  const current = rows.find((row) => row.year.is_current && (row.enrollment.status === 'active' || row.enrollment.status === 'suspended'));
  const gradeName = (row: EnrollmentRow) => grades.get(row.enrollment.grade_level_id) ?? 'غير متاح';

  const columns: Column<EnrollmentRow>[] = [
    { key: 'year', header: 'العام الدراسي', numeric: true, cell: (row) => <bdi dir="ltr">{row.year.name}</bdi> },
    { key: 'grade', header: 'الصف الدراسي', cell: gradeName },
    { key: 'section', header: 'الشعبة', cell: (row) => row.sectionName ?? 'غير متاح' },
    { key: 'date', header: 'تاريخ التسجيل', numeric: true, cell: (row) => <bdi dir="ltr">{formatDate(row.enrollment.enrollment_date)}</bdi> },
    {
      key: 'status',
      header: 'حالة التسجيل',
      cell: (row) => <StatusChip {...(ENROLLMENT_STATUS[row.enrollment.status] ?? { label: 'غير معروف', tone: 'neutral' })} />,
    },
  ];

  return (
    <div className={styles.section}>
      <section aria-labelledby="current-enrollment" className={styles.section}>
        <h3 id="current-enrollment" className={styles.sectionTitle}>
          التسجيل الدراسي الحالي
        </h3>
        {history.status === 'loading' ? (
          <Skeleton width="50%" />
        ) : current ? (
          <dl className={styles.details}>
            <div className={styles.detailRow}>
              <dt>العام الدراسي</dt>
              <dd>
                <bdi dir="ltr">{current.year.name}</bdi>
              </dd>
            </div>
            <div className={styles.detailRow}>
              <dt>الصف الدراسي</dt>
              <dd>{gradeName(current)}</dd>
            </div>
            <div className={styles.detailRow}>
              <dt>الشعبة</dt>
              <dd>{current.sectionName ?? 'غير متاح'}</dd>
            </div>
          </dl>
        ) : (
          <p className={styles.muted}>الطالب غير مسجّل في شعبة خلال السنة الدراسية الحالية.</p>
        )}
      </section>
      <section aria-labelledby="enrollment-history" className={styles.section}>
        <h3 id="enrollment-history" className={styles.sectionTitle}>
          سجل التسجيل الدراسي
        </h3>
        <DataTable
          caption="سجل التسجيل الدراسي"
          columns={columns}
          rows={rows}
          rowKey={(row) => row.enrollment.id}
          status={history.status}
          skeletonRows={2}
          emptyState={<EmptyState icon={CalendarCheck} title="لا يوجد تسجيل دراسي لهذا الطالب بعد." />}
        />
      </section>
    </div>
  );
}

/* ------------------------------------------------------------------ guardians */

const RELATIONSHIPS: Record<string, string> = {
  father: 'الأب',
  mother: 'الأم',
  legal_guardian: 'الوصي القانوني',
  brother: 'الأخ',
  sister: 'الأخت',
  uncle: 'العم أو الخال',
  aunt: 'العمة أو الخالة',
  grandfather: 'الجد',
  grandmother: 'الجدة',
  other: 'أخرى',
};

export function GuardiansTab({ studentId }: { studentId: string }) {
  const links = useResource(
    (signal) => allPages<GuardianLink>(`/api/academic/students/${encodeURIComponent(studentId)}/guardians`, {}, signal),
    `guardians-${studentId}`,
  );

  const columns: Column<GuardianLink>[] = [
    { key: 'name', header: 'اسم ولي الأمر', cell: (row) => <span className={styles.strong}>{row.guardian.name_ar}</span> },
    { key: 'relation', header: 'صلة القرابة', cell: (row) => RELATIONSHIPS[row.relationship_type] ?? 'غير معروف' },
    { key: 'phone', header: 'الهاتف', numeric: true, cell: (row) => (row.guardian.primary_phone ? <bdi dir="ltr">{row.guardian.primary_phone}</bdi> : '—') },
    { key: 'primary', header: 'جهة الاتصال الأساسية', cell: (row) => yesNo(row.is_primary_contact) },
    { key: 'emergency', header: 'جهة اتصال للطوارئ', cell: (row) => yesNo(row.is_emergency_contact) },
    { key: 'custody', header: 'الحضانة', cell: (row) => yesNo(row.has_custody) },
    { key: 'pickup', header: 'صلاحية الاستلام', cell: (row) => yesNo(row.can_pickup) },
    { key: 'active', header: 'حالة الربط', cell: (row) => <StatusChip tone={row.is_active ? 'success' : 'neutral'} label={row.is_active ? 'فعّال' : 'غير فعّال'} /> },
  ];

  return (
    <section aria-labelledby="guardians-title" className={styles.section}>
      <h3 id="guardians-title" className={styles.sectionTitle}>
        أولياء الأمور المرتبطون بالطالب
      </h3>
      <DataTable
        caption="أولياء الأمور المرتبطون بالطالب"
        columns={columns}
        rows={links.data ?? []}
        rowKey={(row) => row.id}
        status={links.status}
        skeletonRows={2}
        errorState={<LoadError error={links.error} onRetry={links.reload} title="تعذّر تحميل أولياء الأمور" />}
        emptyState={<EmptyState icon={UsersRound} title="لا يوجد أولياء أمور مرتبطون بهذا الطالب." />}
      />
    </section>
  );
}

/* ------------------------------------------------------------------ attendance */

export function AttendanceTab({ studentId }: { studentId: string }) {
  const { year } = useAcademicSelection();
  const to = year ? (todayIso() < year.end_date ? todayIso() : year.end_date) : null;
  const from = year?.start_date ?? null;
  const ready = Boolean(year && from && to && from <= to);

  const summary = useResource(async (signal) => {
    if (!ready || !from || !to) return null;
    const base = `/api/academic/students/${encodeURIComponent(studentId)}/attendance-summary`;
    const [totals, months] = await Promise.all([
      api.get<Envelope<AttendanceTotals>>(base, { from, to }, signal),
      api.get<Page<AttendanceMonth>>(base, { from, to, group: 'month' }, signal),
    ]);
    return { totals: totals.data, months: months.data };
  }, `attendance-${studentId}-${from}-${to}`);

  if (!year) return <Alert tone="info">اختر السنة الدراسية من شريط الأعلى لعرض ملخص الحضور.</Alert>;
  if (!ready) return <Alert tone="info">لم تبدأ السنة الدراسية المحددة بعد، فلا توجد سجلات حضور.</Alert>;
  if (summary.status === 'error') return <LoadError error={summary.error} onRetry={summary.reload} title="تعذّر تحميل ملخص الحضور" />;

  const totals = summary.data?.totals;
  const value = (number: number | undefined) => (summary.status === 'loading' ? <Skeleton width={48} height={32} /> : number === undefined ? null : formatCount(number));

  const columns: Column<AttendanceMonth>[] = [
    { key: 'month', header: 'الشهر', numeric: true, cell: (row) => <bdi dir="ltr">{row.month}</bdi> },
    { key: 'present', header: 'حاضر', numeric: true, cell: (row) => formatCount(row.present) },
    { key: 'absent', header: 'غائب', numeric: true, cell: (row) => formatCount(row.absent) },
    { key: 'late', header: 'متأخر', numeric: true, cell: (row) => formatCount(row.late) },
    { key: 'excused', header: 'معذور', numeric: true, cell: (row) => formatCount(row.excused) },
    { key: 'rate', header: 'نسبة الحضور', numeric: true, cell: (row) => (row.attendance_rate ? <bdi dir="ltr">{formatPercent(row.attendance_rate)}</bdi> : '—') },
  ];

  return (
    <div className={styles.section}>
      <section aria-labelledby="attendance-summary" className={styles.section}>
        <h3 id="attendance-summary" className={styles.sectionTitle}>
          ملخص حضور الطالب
        </h3>
        <p className={styles.muted}>
          الحضور اليومي من <bdi dir="ltr">{from}</bdi> إلى <bdi dir="ltr">{to}</bdi> (السنة <bdi dir="ltr">{year.name}</bdi>).
        </p>
        <div className={styles.stats}>
          <Stat label="نسبة الحضور" icon={Percent} value={summary.status === 'loading' ? <Skeleton width={64} height={32} /> : totals?.attendance_rate ? formatPercent(totals.attendance_rate) : null} />
          <Stat label="حاضر" icon={CalendarCheck} value={value(totals?.present)} />
          <Stat label="غائب" icon={UserRoundX} value={value(totals?.absent)} />
          <Stat label="متأخر" icon={Clock} value={value(totals?.late)} />
          <Stat label="معذور" icon={ShieldCheck} value={value(totals?.excused)} />
        </div>
      </section>
      <section aria-labelledby="attendance-months" className={styles.section}>
        <h3 id="attendance-months" className={styles.sectionTitle}>
          الحضور حسب الشهر
        </h3>
        <DataTable
          caption="الحضور حسب الشهر"
          columns={columns}
          rows={summary.data?.months ?? []}
          rowKey={(row) => row.month}
          status={summary.status}
          skeletonRows={3}
          emptyState={<EmptyState icon={CalendarCheck} title="لا توجد سجلات حضور لهذا الطالب في الفترة المحددة." />}
        />
      </section>
    </div>
  );
}

/* ------------------------------------------------------------------ finance */

const PAYMENT_STATUS: Record<string, { label: string; tone: StatusTone }> = {
  paid: { label: 'مدفوع', tone: 'success' },
  partial: { label: 'جزئي', tone: 'warning' },
  unpaid: { label: 'غير مدفوع', tone: 'error' },
  void: { label: 'ملغاة', tone: 'neutral' },
};

export function FinanceTab({ studentId }: { studentId: string }) {
  const { can } = useAuth();
  const canBalance = can('finance.accounts.view');
  const canInvoices = can('finance.invoices.view');

  const balance = useResource(
    (signal) =>
      canBalance
        ? api.get<Envelope<StudentBalance>>(`/api/finance/students/${encodeURIComponent(studentId)}/balance`, undefined, signal).then((response) => response.data)
        : Promise.resolve(null),
    `balance-${studentId}`,
  );
  const invoices = useResource(
    (signal) => (canInvoices ? allPages<Invoice>('/api/finance/invoices', { student_id: studentId }, signal) : Promise.resolve([] as Invoice[])),
    `invoices-${studentId}`,
  );

  const currency = balance.data?.currency_code ?? null;
  const money = (amount: string | undefined) =>
    balance.status === 'loading' ? <Skeleton width={96} height={32} /> : amount === undefined ? null : formatMoney(amount, currency);

  const columns: Column<Invoice>[] = [
    { key: 'number', header: 'رقم الفاتورة', numeric: true, cell: (row) => <bdi dir="ltr">{row.invoice_number}</bdi> },
    { key: 'issued', header: 'تاريخ الإصدار', numeric: true, cell: (row) => <bdi dir="ltr">{formatDate(row.issue_date)}</bdi> },
    { key: 'due', header: 'تاريخ الاستحقاق', numeric: true, cell: (row) => <bdi dir="ltr">{formatDate(row.due_date)}</bdi> },
    { key: 'total', header: 'إجمالي الفاتورة', numeric: true, cell: (row) => <bdi dir="ltr">{formatMoney(row.total, row.currency_code)}</bdi> },
    { key: 'paid', header: 'المبلغ المدفوع', numeric: true, cell: (row) => <bdi dir="ltr">{formatMoney(row.amount_paid, row.currency_code)}</bdi> },
    { key: 'remaining', header: 'المبلغ المتبقي', numeric: true, cell: (row) => <bdi dir="ltr">{formatMoney(row.amount_due, row.currency_code)}</bdi> },
    { key: 'status', header: 'حالة الدفع', cell: (row) => <StatusChip {...(PAYMENT_STATUS[row.payment_status] ?? { label: 'غير معروف', tone: 'neutral' })} /> },
  ];

  return (
    <div className={styles.section}>
      {canBalance ? (
        <section aria-labelledby="finance-summary" className={styles.section}>
          <h3 id="finance-summary" className={styles.sectionTitle}>
            ملخص الحساب المالي
          </h3>
          {balance.status === 'error' ? (
            <LoadError error={balance.error} onRetry={balance.reload} title="تعذّر تحميل رصيد الطالب" />
          ) : balance.data && balance.data.currency_code === null ? (
            <p className={styles.muted}>لا توجد قيود مالية لهذا الطالب بعد.</p>
          ) : (
            <div className={styles.stats}>
              <Stat label="الرصيد المستحق على الطالب" icon={Scale} value={money(balance.data?.balance)} />
              <Stat label="المستحق على الفواتير" icon={Wallet} value={money(balance.data?.outstanding)} />
              <Stat label="رصيد غير مخصص" icon={CreditCard} value={money(balance.data?.unapplied_credit)} />
            </div>
          )}
        </section>
      ) : null}
      {canInvoices ? (
        <section aria-labelledby="finance-invoices" className={styles.section}>
          <h3 id="finance-invoices" className={styles.sectionTitle}>
            الفواتير
          </h3>
          <DataTable
            caption="فواتير الطالب"
            columns={columns}
            rows={invoices.data ?? []}
            rowKey={(row) => row.id}
            status={invoices.status}
            skeletonRows={3}
            errorState={<LoadError error={invoices.error} onRetry={invoices.reload} title="تعذّر تحميل الفواتير" />}
            emptyState={<EmptyState icon={FileText} title="لا توجد فواتير لهذا الطالب." />}
          />
        </section>
      ) : null}
    </div>
  );
}

/* ------------------------------------------------------------------ results */

export function ResultsTab({ student }: { student: StudentDetail }) {
  const toast = useToast();
  const { can } = useAuth();
  const selection = useAcademicSelection();
  // Term report cards need the terms list; without `academic.terms.view` only the transcript is offered.
  const year = can('academic.terms.view') ? selection.year : null;
  const [busy, setBusy] = useState<string | null>(null);

  const terms = useResource(
    (signal) => (year ? api.get<Page<AcademicTerm>>(`/api/academic/years/${year.id}/terms`, undefined, signal).then((page) => page.data) : Promise.resolve([] as AcademicTerm[])),
    `terms-${year?.id ?? 'none'}`,
  );

  const download = async (key: string, path: string) => {
    setBusy(key);
    try {
      await downloadFile(path);
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) toast.show('error', 'لا توجد نتائج منشورة لهذه الوثيقة بعد.');
      else toast.show('error', describeError(error, 'تعذّر تنزيل الملف. أعد المحاولة.'));
    } finally {
      setBusy(null);
    }
  };

  const id = encodeURIComponent(student.id);

  return (
    <div className={styles.section}>
      <section aria-labelledby="transcript-title" className={styles.section}>
        <h3 id="transcript-title" className={styles.sectionTitle}>
          كشف الدرجات
        </h3>
        <p className={styles.muted}>النتائج النهائية المنشورة للطالب عبر السنوات، بصيغة PDF.</p>
        <div>
          <Button variant="secondary" icon={Download} loading={busy === 'transcript'} onClick={() => download('transcript', `/api/academic/students/${id}/transcript`)}>
            تحميل كشف الدرجات
          </Button>
        </div>
      </section>
      {year ? (
        <section aria-labelledby="report-cards-title" className={styles.section}>
          <h3 id="report-cards-title" className={styles.sectionTitle}>
            شهادات السنة <bdi dir="ltr">{year.name}</bdi>
          </h3>
          {terms.status === 'error' ? (
            <LoadError error={terms.error} onRetry={terms.reload} title="تعذّر تحميل الفصول الدراسية" />
          ) : (
            <ul className={styles.documents}>
              {terms.status === 'loading'
                ? [0, 1].map((index) => (
                    <li key={index} className={styles.document}>
                      <Skeleton width={160} />
                    </li>
                  ))
                : terms.data?.map((term) => (
                    <li key={term.id} className={styles.document}>
                      <span>شهادة {term.name_ar}</span>
                      <Button
                        variant="secondary"
                        icon={Download}
                        loading={busy === `term-${term.id}`}
                        onClick={() => download(`term-${term.id}`, `/api/academic/years/${year.id}/terms/${term.id}/students/${id}/report-card`)}
                      >
                        تحميل PDF
                      </Button>
                    </li>
                  ))}
              {terms.status === 'ready' ? (
                <li className={styles.document}>
                  <span>الشهادة النهائية للسنة</span>
                  <Button
                    variant="secondary"
                    icon={Download}
                    loading={busy === 'final'}
                    onClick={() => download('final', `/api/academic/years/${year.id}/students/${id}/report-card`)}
                  >
                    تحميل PDF
                  </Button>
                </li>
              ) : null}
            </ul>
          )}
        </section>
      ) : null}
    </div>
  );
}
