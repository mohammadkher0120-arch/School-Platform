import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { ArrowRight, CalendarRange, CircleAlert, Lock, LockOpen, Pencil, Plus, RotateCw, Star } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { api, type Envelope } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import type { AcademicTerm, AcademicYear } from '../../lib/api/types';
import { formatCount, ltr } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { Alert, EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../components/ui/Records';
import type { MenuItem } from '../../components/ui/Menu';
import { CurrentMarker, LockChip } from './CalendarBits';
import { fetchTerms, TERM_FIELDS, termsApi, YEAR_FIELDS, yearsApi } from './years';
import styles from './Academic.module.css';

type Pending =
  | { kind: 'year' }
  | { kind: 'term'; term: AcademicTerm | null }
  | { kind: 'current'; term: AcademicTerm }
  | { kind: 'lock'; term: AcademicTerm }
  | null;

/** Screen 19 (detail) — one academic year and its terms. */
export function AcademicYearPage() {
  const { yearId = '' } = useParams();
  const id = Number(yearId);
  const navigate = useNavigate();
  const { can } = useAuth();
  const { refreshCalendar } = useShellData();
  const [pending, setPending] = useState<Pending>(null);
  const canManageYear = can('academic.years.manage');
  const canManageTerms = can('academic.terms.manage');
  const canLock = can('academic.calendar.lock');

  const year = useResource((signal) => api.get<Envelope<AcademicYear>>(`/api/academic/years/${id}`, undefined, signal).then((r) => r.data), `year-${id}`);
  const terms = useResource((signal) => (can('academic.terms.view') ? fetchTerms(id, signal) : Promise.resolve([] as AcademicTerm[])), `terms-${id}`);

  const afterChange = () => {
    setPending(null);
    year.reload();
    terms.reload();
    refreshCalendar();
  };

  const data = year.data;
  const locked = data?.is_locked ?? false;

  const menuFor = (term: AcademicTerm): MenuItem[] => {
    const items: MenuItem[] = [];
    if (canManageTerms && !locked && !term.is_locked) items.push({ key: 'edit', label: 'تعديل الفصل', icon: Pencil, onSelect: () => setPending({ kind: 'term', term }) });
    if (canManageTerms && !locked && !term.is_current && !term.is_locked)
      items.push({ key: 'current', label: 'تعيين كفصل حالي', icon: Star, onSelect: () => setPending({ kind: 'current', term }) });
    if (canLock && !locked)
      items.push({ key: 'lock', label: term.is_locked ? 'فتح قفل الفصل' : 'قفل الفصل', icon: term.is_locked ? LockOpen : Lock, onSelect: () => setPending({ kind: 'lock', term }) });
    return items;
  };

  const columns: Column<AcademicTerm>[] = [
    { key: 'name', header: 'اسم الفصل الدراسي', cell: (term) => <span className={styles.current}>{term.name_ar}</span> },
    { key: 'order', header: 'الترتيب', numeric: true, cell: (term) => formatCount(term.term_order) },
    { key: 'start', header: 'تاريخ البداية', numeric: true, hideOnMobile: true, cell: (term) => <bdi dir="ltr">{term.start_date}</bdi> },
    { key: 'end', header: 'تاريخ النهاية', numeric: true, hideOnMobile: true, cell: (term) => <bdi dir="ltr">{term.end_date}</bdi> },
    { key: 'current', header: 'السياق الحالي', cell: (term) => <CurrentMarker current={Boolean(data?.is_current && term.is_current)} currentLabel="الحالي" otherLabel="غير الحالي" /> },
    { key: 'lock', header: 'حالة القفل', cell: (term) => <LockChip locked={term.is_locked} /> },
    { key: 'actions', header: 'الإجراءات', action: true, cell: (term) => <RowMenu label={`إجراءات ${term.name_ar}`} items={menuFor(term)} /> },
  ];

  const title = data ? `السنة الدراسية ${data.name}` : 'السنة الدراسية';

  return (
    <>
      <PageHeader
        title={title}
        description="استعرض بيانات السنة الدراسية والفصول المرتبطة بها."
        breadcrumbs={[{ label: 'البنية الأكاديمية', to: '/academic-years' }, { label: 'السنوات الدراسية', to: '/academic-years' }, { label: data?.name ?? '…' }]}
        actions={
          <>
            <Button variant="secondary" icon={ArrowRight} onClick={() => navigate('/academic-years')}>
              العودة إلى السنوات الدراسية
            </Button>
            {canManageYear && data && !locked ? (
              <Button icon={Pencil} onClick={() => setPending({ kind: 'year' })}>
                تعديل السنة الدراسية
              </Button>
            ) : null}
          </>
        }
      />

      {year.status === 'error' ? (
        <Panel>
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل السنة الدراسية"
            description={describeLoadError(year.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={year.reload}>إعادة المحاولة</Button>}
          />
        </Panel>
      ) : (
        <>
          <Panel>
            {!data ? (
              <Skeleton width="70%" height={20} />
            ) : (
              <dl className={styles.context}>
                <div className={styles.contextItem}>
                  <dt>اسم السنة الدراسية</dt>
                  <dd>
                    <bdi dir="ltr">{data.name}</bdi>
                  </dd>
                </div>
                <div className={styles.contextItem}>
                  <dt>تاريخ البداية</dt>
                  <dd>
                    <bdi dir="ltr">{data.start_date}</bdi>
                  </dd>
                </div>
                <div className={styles.contextItem}>
                  <dt>تاريخ النهاية</dt>
                  <dd>
                    <bdi dir="ltr">{data.end_date}</bdi>
                  </dd>
                </div>
                <div className={styles.contextItem}>
                  <dt>السياق الحالي</dt>
                  <dd>
                    <CurrentMarker current={data.is_current} currentLabel="الحالية" otherLabel="ليست الحالية" />
                  </dd>
                </div>
                <div className={styles.contextItem}>
                  <dt>حالة القفل</dt>
                  <dd>
                    <LockChip locked={data.is_locked} />
                  </dd>
                </div>
              </dl>
            )}
          </Panel>

          <Panel
            title="الفصول الدراسية"
            titleId="terms-title"
            actions={canManageTerms && data && !locked ? <Button icon={Plus} onClick={() => setPending({ kind: 'term', term: null })}>أضف فصلاً دراسياً</Button> : undefined}
          >
            <div className={styles.stack}>
              {locked ? <Alert tone="info">السنة مقفلة؛ الفصول للقراءة فقط حتى يُفتح القفل.</Alert> : null}
              <DataTable
                caption="الفصول الدراسية"
                columns={columns}
                rows={terms.data ?? []}
                rowKey={(term) => String(term.id)}
                status={terms.status}
                skeletonRows={2}
                errorState={
                  <EmptyState
                    tone="error"
                    icon={CircleAlert}
                    title="تعذّر تحميل الفصول"
                    description={describeLoadError(terms.error)}
                    action={<Button variant="secondary" icon={RotateCw} onClick={terms.reload}>إعادة المحاولة</Button>}
                  />
                }
                emptyState={<EmptyState icon={CalendarRange} title="لا توجد فصول دراسية في هذه السنة بعد" />}
                footer={{
                  hasMore: false,
                  loadingMore: false,
                  loadMoreFailed: false,
                  onLoadMore: () => undefined,
                  countLabel: `${formatCount(terms.data?.length ?? 0)} ${(terms.data?.length ?? 0) === 2 ? 'فصلان دراسيان' : 'فصول دراسية'}`,
                }}
              />
            </div>
          </Panel>
        </>
      )}

      <EntityFormDialog
        open={pending?.kind === 'year'}
        title="تعديل السنة الدراسية"
        description="لا يمكن تغيير التواريخ بعد إضافة فصول أو شعب إلى السنة."
        fields={YEAR_FIELDS}
        record={data as unknown as Record<string, unknown> | null}
        mode="edit"
        submitLabel="احفظ التغييرات"
        successMessage="حُفظت السنة الدراسية."
        send={(payload) => yearsApi.update(id, payload)}
        onSaved={afterChange}
        onClose={() => setPending(null)}
        size="standard"
      />

      <EntityFormDialog
        open={pending?.kind === 'term'}
        title={pending?.kind === 'term' && pending.term ? 'تعديل الفصل الدراسي' : 'أضف فصلاً دراسياً'}
        description={data ? `ضمن تواريخ السنة من ${ltr(data.start_date)} إلى ${ltr(data.end_date)}.` : undefined}
        fields={TERM_FIELDS}
        record={pending?.kind === 'term' ? (pending.term as unknown as Record<string, unknown> | null) : null}
        mode={pending?.kind === 'term' && pending.term ? 'edit' : 'create'}
        submitLabel={pending?.kind === 'term' && pending.term ? 'احفظ التغييرات' : 'أضف الفصل'}
        successMessage={pending?.kind === 'term' && pending.term ? 'حُفظ الفصل الدراسي.' : 'أُضيف الفصل الدراسي.'}
        send={(payload) => (pending?.kind === 'term' && pending.term ? termsApi.update(id, pending.term.id, payload) : termsApi.create(id, payload))}
        onSaved={afterChange}
        onClose={() => setPending(null)}
      />

      <ConfirmDialog
        open={pending?.kind === 'current'}
        title="تعيين الفصل الحالي"
        description={pending?.kind === 'current' ? <p>سيصبح «{pending.term.name_ar}» الفصل الحالي في هذه السنة.</p> : null}
        confirmLabel="عيّن الفصل الحالي"
        successMessage="عُيّن الفصل الحالي."
        onConfirm={() => (pending?.kind === 'current' ? termsApi.makeCurrent(id, pending.term.id) : Promise.resolve())}
        onDone={afterChange}
        onClose={() => setPending(null)}
      />

      <ConfirmDialog
        open={pending?.kind === 'lock'}
        title={pending?.kind === 'lock' && pending.term.is_locked ? 'فتح قفل الفصل' : 'قفل الفصل'}
        description={
          pending?.kind === 'lock' ? (
            <p>{pending.term.is_locked ? `سيُسمح من جديد بتعديل «${pending.term.name_ar}».` : `بعد القفل يُجمَّد «${pending.term.name_ar}» فلا تُعدَّل بياناته حتى يُفتح القفل.`}</p>
          ) : null
        }
        confirmLabel={pending?.kind === 'lock' && pending.term.is_locked ? 'افتح القفل' : 'اقفل الفصل'}
        successMessage={pending?.kind === 'lock' && pending.term.is_locked ? 'فُتح قفل الفصل.' : 'قُفل الفصل.'}
        onConfirm={() => (pending?.kind === 'lock' ? termsApi.setLocked(id, pending.term.id, !pending.term.is_locked) : Promise.resolve())}
        onDone={afterChange}
        onClose={() => setPending(null)}
      />
    </>
  );
}
