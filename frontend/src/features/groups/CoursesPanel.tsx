import { useState } from 'react';
import { CircleAlert, GraduationCap, Pencil, Plus, RotateCw, SearchX, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { coursesApi } from '../../lib/api/courses';
import { describeLoadError } from '../../lib/api/messages';
import type { Course } from '../../lib/api/types';
import { formatCount, formatMoney } from '../../lib/format';
import { ACTIVE_FILTER_OPTIONS, useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import type { FieldSpec } from '../../components/forms/entityForm';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ActiveChip, ConfirmDialog, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';

const COURSE_FIELDS: FieldSpec[] = [
  { name: 'code', label: 'رمز الدورة', required: true, dir: 'ltr', maxLength: 30, hint: 'حروف إنجليزية وأرقام و- أو _ فقط، مثل PY-101.' },
  { name: 'name', label: 'اسم الدورة', required: true, maxLength: 200 },
  { name: 'default_price', label: 'السعر الافتراضي', kind: 'money', required: true, hint: 'يُقترح عند التسجيل ويمكن تعديله لكل طالب.' },
  { name: 'duration_hours', label: 'المدة بالساعات', kind: 'integer' },
  { name: 'description', label: 'الوصف', kind: 'textarea', wide: true, maxLength: 5000 },
  { name: 'is_active', label: 'الدورة فعّالة وتقبل مجموعات جديدة', kind: 'boolean', wide: true, editOnly: true },
];

/** The course catalog: the administrator adds, edits, deactivates and deletes courses. */
export function CoursesPanel() {
  const { can } = useAuth();
  const { currency } = useShellData();
  const canManage = can('courses.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [active, setActive] = useState('all');
  const [editing, setEditing] = useState<{ open: boolean; course: Course | null }>({ open: false, course: null });
  const [removing, setRemoving] = useState<Course | null>(null);

  const list = useKeyset<Course>(
    (afterId, signal) => coursesApi.page({ search: query || undefined, is_active: active === 'all' ? undefined : active }, afterId, signal),
    JSON.stringify({ query, active }),
  );
  const filtered = query !== '' || active !== 'all';
  const resetFilters = () => {
    clear();
    setActive('all');
  };

  const columns: Column<Course>[] = [
    { key: 'code', header: 'الرمز', numeric: true, cell: (row) => <bdi dir="ltr">{row.code}</bdi> },
    {
      key: 'name',
      header: 'الدورة',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.name}</span>
          {row.description ? <span className={page.secondaryLine}>{row.description}</span> : null}
        </span>
      ),
    },
    { key: 'price', header: 'السعر', numeric: true, cell: (row) => <bdi dir="ltr">{formatMoney(row.default_price, currency)}</bdi> },
    { key: 'hours', header: 'الساعات', numeric: true, hideOnMobile: true, cell: (row) => (row.duration_hours === null ? '—' : <bdi dir="ltr">{row.duration_hours}</bdi>) },
    { key: 'groups', header: 'المجموعات', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.groups_count ?? 0}</bdi> },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} activeLabel="فعّالة" inactiveLabel="موقوفة" /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.name}`}
          items={
            canManage
              ? [
                  { key: 'edit', label: 'تعديل الدورة', icon: Pencil, onSelect: () => setEditing({ open: true, course: row }) },
                  { key: 'delete', label: 'حذف الدورة', icon: Trash2, tone: 'danger', onSelect: () => setRemoving(row) },
                ]
              : []
          }
        />
      ),
    },
  ];

  return (
    <div className={page.stack}>
      <div className={page.sectionHeader}>
        <FilterBar label="تصفية الدورات" onClear={filtered ? resetFilters : null}>
          <FilterSlot grow>
            <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم الدورة أو رمزها" aria-label="ابحث باسم الدورة أو رمزها" maxLength={100} />
          </FilterSlot>
          <FilterSlot>
            <Select ariaLabel="حالة الدورة" value={active} onChange={setActive} options={ACTIVE_FILTER_OPTIONS} />
          </FilterSlot>
        </FilterBar>
        {canManage ? (
          <Button icon={Plus} onClick={() => setEditing({ open: true, course: null })}>
            دورة جديدة
          </Button>
        ) : null}
      </div>
      <DataTable
        caption="الدورات"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        errorState={
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل الدورات"
            description={describeLoadError(list.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
          />
        }
        emptyState={
          filtered ? (
            <EmptyState icon={SearchX} title="لم نجد دورات مطابقة" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={resetFilters}>مسح عوامل التصفية</Button>} />
          ) : (
            <EmptyState icon={GraduationCap} title="لا توجد دورات بعد." action={canManage ? <Button icon={Plus} onClick={() => setEditing({ open: true, course: null })}>دورة جديدة</Button> : undefined} />
          )
        }
        footer={{
          hasMore: list.hasMore,
          loadingMore: list.loadingMore,
          loadMoreFailed: Boolean(list.loadMoreError),
          onLoadMore: list.loadMore,
          countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'دورة معروضة' : 'دورات معروضة'}`,
        }}
      />
      <EntityFormDialog
        open={editing.open}
        title={editing.course ? 'تعديل الدورة' : 'دورة جديدة'}
        fields={COURSE_FIELDS}
        record={editing.course ? { ...editing.course } : null}
        mode={editing.course ? 'edit' : 'create'}
        submitLabel={editing.course ? 'احفظ التغييرات' : 'أضف الدورة'}
        successMessage={editing.course ? 'حُفظت بيانات الدورة.' : 'أُضيفت الدورة.'}
        send={(payload) => (editing.course ? coursesApi.update(editing.course.id, payload) : coursesApi.create(payload))}
        onSaved={() => {
          setEditing({ open: false, course: null });
          list.reload();
        }}
        onClose={() => setEditing({ open: false, course: null })}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف الدورة"
        description={<p>ستُحذف الدورة «{removing?.name}». لا يمكن حذف دورة فُتحت لها مجموعات؛ أوقفها بدلاً من ذلك.</p>}
        confirmLabel="احذف الدورة"
        tone="danger"
        successMessage="حُذفت الدورة."
        onConfirm={() => coursesApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          list.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </div>
  );
}
