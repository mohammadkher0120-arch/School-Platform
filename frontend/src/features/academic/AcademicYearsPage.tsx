import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { CalendarDays, CircleAlert, Eye, Lock, LockOpen, Pencil, Plus, RotateCw, Star } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { describeLoadError } from '../../lib/api/messages';
import type { AcademicTerm, AcademicYear } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../components/ui/Records';
import type { MenuItem } from '../../components/ui/Menu';
import { CurrentMarker, LockChip } from './CalendarBits';
import { fetchAllYears, fetchTerms, YEAR_FIELDS, yearsApi } from './years';
import styles from './Academic.module.css';

interface YearRow {
  year: AcademicYear;
  terms: AcademicTerm[] | null;
}

type Pending =
  | { kind: 'form'; year: AcademicYear | null }
  | { kind: 'current'; year: AcademicYear }
  | { kind: 'lock'; year: AcademicYear }
  | null;

/** Screen 19 — academic years with their term counts and the current academic context. */
export function AcademicYearsPage() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const { refreshCalendar } = useShellData();
  const canManage = can('academic.years.manage');
  const canLock = can('academic.calendar.lock');
  const canTerms = can('academic.terms.view');
  const [pending, setPending] = useState<Pending>(null);

  const data = useResource(async (signal): Promise<YearRow[]> => {
    const years = await fetchAllYears(signal);
    return Promise.all(years.map(async (year) => ({ year, terms: canTerms ? await fetchTerms(year.id, signal) : null })));
  }, `years-${canTerms}`);

  const rows = data.data ?? [];
  const current = rows.find((row) => row.year.is_current) ?? null;
  const currentTerm = current?.terms?.find((term) => term.is_current) ?? null;

  const afterChange = () => {
    setPending(null);
    data.reload();
    refreshCalendar();
  };

  const menuFor = (year: AcademicYear): MenuItem[] => {
    const items: MenuItem[] = [{ key: 'view', label: 'عرض التفاصيل', icon: Eye, onSelect: () => navigate(`/academic-years/${year.id}`) }];
    if (canManage && !year.is_locked) items.push({ key: 'edit', label: 'تعديل السنة', icon: Pencil, onSelect: () => setPending({ kind: 'form', year }) });
    if (canManage && !year.is_current && !year.is_locked)
      items.push({ key: 'current', label: 'تعيين كسنة حالية', icon: Star, onSelect: () => setPending({ kind: 'current', year }) });
    if (canLock)
      items.push({
        key: 'lock',
        label: year.is_locked ? 'فتح قفل السنة' : 'قفل السنة',
        icon: year.is_locked ? LockOpen : Lock,
        onSelect: () => setPending({ kind: 'lock', year }),
      });
    return items;
  };

  const columns: Column<YearRow>[] = [
    {
      key: 'name',
      header: 'السنة الدراسية',
      numeric: true,
      cell: ({ year }) => (
        <Link to={`/academic-years/${year.id}`} className={styles.link}>
          <bdi dir="ltr">{year.name}</bdi>
        </Link>
      ),
    },
    { key: 'start', header: 'تاريخ البداية', numeric: true, hideOnMobile: true, cell: ({ year }) => <bdi dir="ltr">{year.start_date}</bdi> },
    { key: 'end', header: 'تاريخ النهاية', numeric: true, hideOnMobile: true, cell: ({ year }) => <bdi dir="ltr">{year.end_date}</bdi> },
    ...(canTerms
      ? [{ key: 'terms', header: 'عدد الفصول', numeric: true, hideOnMobile: true, cell: (row: YearRow) => formatCount(row.terms?.length ?? 0) }]
      : []),
    { key: 'current', header: 'السياق الحالي', cell: ({ year }) => <CurrentMarker current={year.is_current} currentLabel="الحالية" otherLabel="ليست الحالية" /> },
    { key: 'lock', header: 'حالة القفل', cell: ({ year }) => <LockChip locked={year.is_locked} /> },
    { key: 'actions', header: 'الإجراءات', action: true, cell: ({ year }) => <RowMenu label={`إجراءات السنة ${year.name}`} items={menuFor(year)} /> },
  ];

  return (
    <>
      <PageHeader
        title="السنوات الدراسية والفصول"
        description="نظّم السنوات الدراسية والفصول وحدّد السياق الأكاديمي الحالي للمدرسة."
        breadcrumbs={[{ label: 'البنية الأكاديمية', to: '/academic-years' }, { label: 'السنوات الدراسية والفصول' }]}
        actions={canManage ? <Button icon={Plus} onClick={() => setPending({ kind: 'form', year: null })}>أضف سنة دراسية</Button> : undefined}
      />

      <Panel title="السياق الأكاديمي الحالي" titleId="current-context">
        {data.status === 'loading' ? (
          <Skeleton width="60%" height={20} />
        ) : data.status === 'error' ? null : current ? (
          <dl className={styles.context}>
            <div className={styles.contextItem}>
              <dt>السنة الدراسية</dt>
              <dd>
                <bdi dir="ltr">{current.year.name}</bdi>
                <CurrentMarker current currentLabel="السنة الحالية" otherLabel="" />
              </dd>
            </div>
            {canTerms ? (
              <div className={styles.contextItem}>
                <dt>الفصل الدراسي</dt>
                <dd>{currentTerm ? <>{currentTerm.name_ar} <CurrentMarker current currentLabel="الفصل الحالي" otherLabel="" /></> : <span className={styles.muted}>لم يُحدَّد فصل حالي</span>}</dd>
              </div>
            ) : null}
            <div className={styles.contextItem}>
              <dt>بداية السنة</dt>
              <dd>
                <bdi dir="ltr">{current.year.start_date}</bdi>
              </dd>
            </div>
            <div className={styles.contextItem}>
              <dt>نهاية السنة</dt>
              <dd>
                <bdi dir="ltr">{current.year.end_date}</bdi>
              </dd>
            </div>
          </dl>
        ) : (
          <p className={styles.muted}>لم تُحدَّد سنة دراسية حالية بعد{canManage ? '. اختر «تعيين كسنة حالية» من قائمة إجراءات السنة.' : '.'}</p>
        )}
      </Panel>

      <Panel>
        <DataTable
          caption="السنوات الدراسية"
          columns={columns}
          rows={rows}
          rowKey={(row) => String(row.year.id)}
          status={data.status}
          skeletonRows={4}
          errorState={
            <EmptyState
              tone="error"
              icon={CircleAlert}
              title="تعذّر تحميل السنوات الدراسية"
              description={describeLoadError(data.error)}
              action={<Button variant="secondary" icon={RotateCw} onClick={data.reload}>إعادة المحاولة</Button>}
            />
          }
          emptyState={
            <EmptyState
              icon={CalendarDays}
              title="لا توجد سنوات دراسية بعد"
              description={canManage ? 'أضف أول سنة دراسية لبدء تنظيم الفصول والشعب.' : undefined}
              action={canManage ? <Button icon={Plus} onClick={() => setPending({ kind: 'form', year: null })}>أضف سنة دراسية</Button> : undefined}
            />
          }
          footer={{ hasMore: false, loadingMore: false, loadMoreFailed: false, onLoadMore: () => undefined, countLabel: `${formatCount(rows.length)} ${rows.length === 1 ? 'سنة معروضة' : 'سنوات معروضة'}` }}
        />
      </Panel>

      <EntityFormDialog
        open={pending?.kind === 'form'}
        title={pending?.kind === 'form' && pending.year ? 'تعديل السنة الدراسية' : 'أضف سنة دراسية'}
        description={pending?.kind === 'form' && pending.year ? 'لا يمكن تغيير التواريخ بعد إضافة فصول أو شعب إلى السنة.' : undefined}
        fields={YEAR_FIELDS}
        record={pending?.kind === 'form' ? (pending.year as unknown as Record<string, unknown> | null) : null}
        mode={pending?.kind === 'form' && pending.year ? 'edit' : 'create'}
        submitLabel={pending?.kind === 'form' && pending.year ? 'احفظ التغييرات' : 'أضف السنة'}
        successMessage={pending?.kind === 'form' && pending.year ? 'حُفظت السنة الدراسية.' : 'أُضيفت السنة الدراسية.'}
        send={(payload) => (pending?.kind === 'form' && pending.year ? yearsApi.update(pending.year.id, payload) : yearsApi.create(payload))}
        onSaved={afterChange}
        onClose={() => setPending(null)}
        size="standard"
      />

      <ConfirmDialog
        open={pending?.kind === 'current'}
        title="تعيين السنة الحالية"
        description={
          pending?.kind === 'current' ? (
            <p>
              ستصبح السنة <bdi dir="ltr">{pending.year.name}</bdi> السنة الحالية للمدرسة بدلاً من {current ? <bdi dir="ltr">{current.year.name}</bdi> : 'لا شيء'}. تعتمد شاشات التسجيل والحضور والنتائج على السنة الحالية.
            </p>
          ) : null
        }
        confirmLabel="عيّن السنة الحالية"
        successMessage="عُيّنت السنة الحالية."
        onConfirm={() => (pending?.kind === 'current' ? yearsApi.makeCurrent(pending.year.id) : Promise.resolve())}
        onDone={afterChange}
        onClose={() => setPending(null)}
      />

      <ConfirmDialog
        open={pending?.kind === 'lock'}
        title={pending?.kind === 'lock' && pending.year.is_locked ? 'فتح قفل السنة' : 'قفل السنة'}
        description={
          pending?.kind === 'lock' ? (
            pending.year.is_locked ? (
              <p>
                سيُسمح من جديد بتعديل فصول وشعب وعطل السنة <bdi dir="ltr">{pending.year.name}</bdi> والسجلات المرتبطة بها.
              </p>
            ) : (
              <p>
                بعد القفل تُجمَّد السنة <bdi dir="ltr">{pending.year.name}</bdi>: لا تعديل على فصولها وشعبها وعطلها ومعظم السجلات المرتبطة بها حتى يُفتح القفل.
              </p>
            )
          ) : null
        }
        confirmLabel={pending?.kind === 'lock' && pending.year.is_locked ? 'افتح القفل' : 'اقفل السنة'}
        successMessage={pending?.kind === 'lock' && pending.year.is_locked ? 'فُتح قفل السنة.' : 'قُفلت السنة.'}
        onConfirm={() => (pending?.kind === 'lock' ? yearsApi.setLocked(pending.year.id, !pending.year.is_locked) : Promise.resolve())}
        onDone={afterChange}
        onClose={() => setPending(null)}
      />
    </>
  );
}
