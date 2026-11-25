import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Briefcase, Building2, CircleAlert, Pencil, Plus, RotateCw, SearchX, UsersRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, type Page } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import { formatCount } from '../../lib/format';
import { useCatalog } from '../../lib/useCatalog';
import { ACTIVE_FILTER_OPTIONS, useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import type { FieldSpec } from '../../components/forms/entityForm';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ActiveChip, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import { Tabs } from '../../components/ui/Tabs';
import type { LucideIcon } from 'lucide-react';
import { DEPARTMENT_FIELDS, departmentsApi, positionFields, positionsApi, staffApi, staffFields, type Department, type Position, type StaffMember } from './staff';
import styles from './People.module.css';

type Section = 'staff' | 'departments' | 'positions';

const SECTIONS: Record<Section, { path: string; title: string; description: string; tab: string }> = {
  staff: { path: '/staff', title: 'الموظفون', description: 'استعرض سجلات الموظفين وأدر بياناتهم وأقسامهم ومناصبهم الوظيفية.', tab: 'الموظفون' },
  departments: { path: '/staff/departments', title: 'الأقسام', description: 'استعرض الأقسام الإدارية ونظّم بياناتها داخل المدرسة.', tab: 'الأقسام' },
  positions: { path: '/staff/positions', title: 'المناصب الوظيفية', description: 'استعرض المناصب الوظيفية وأدر بياناتها.', tab: 'المناصب الوظيفية' },
};

/** Screen 18 — staff, departments and positions share one header, tab strip and list pattern. */
function StaffSection({ section, addLabel, onAdd, children }: { section: Section; addLabel: string; onAdd: (() => void) | null; children: React.ReactNode }) {
  const navigate = useNavigate();
  const meta = SECTIONS[section];
  return (
    <>
      <PageHeader
        title={meta.title}
        description={meta.description}
        breadcrumbs={[{ label: 'المعلمون والموظفون', to: '/teachers' }, { label: meta.title }]}
        actions={onAdd ? <Button icon={Plus} onClick={onAdd}>{addLabel}</Button> : undefined}
      />
      <div className={styles.subNav}>
        <Tabs
          label="أقسام شؤون الموظفين"
          idPrefix="staff"
          value={section}
          onChange={(key) => navigate(SECTIONS[key].path)}
          items={(Object.keys(SECTIONS) as Section[]).map((key) => ({ key, label: SECTIONS[key].tab }))}
        />
      </div>
      <Panel>
        <div id="staff-panel" role="tabpanel" aria-labelledby={`staff-tab-${section}`} className={styles.stack}>
          {children}
        </div>
      </Panel>
    </>
  );
}

function LoadFailed({ error, onRetry, title }: { error: unknown; onRetry: () => void; title: string }) {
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

function emptyFor(filtered: boolean, icon: LucideIcon, title: string, clear: () => void) {
  return filtered ? (
    <EmptyState icon={SearchX} title="لم نجد نتائج مطابقة" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={clear}>مسح عوامل التصفية</Button>} />
  ) : (
    <EmptyState icon={icon} title={title} />
  );
}

const countLabel = (count: number) => `${formatCount(count)} ${count === 1 ? 'سجل معروض' : 'سجلات معروضة'}`;

/* ------------------------------------------------------------------ staff */

export function StaffPage() {
  const { can } = useAuth();
  const canManage = can('academic.staff.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [department, setDepartment] = useState('all');
  const [position, setPosition] = useState('all');
  const [active, setActive] = useState('all');
  const [dialog, setDialog] = useState<{ open: boolean; record: StaffMember | null }>({ open: false, record: null });
  const departments = useCatalog<Department>('/api/academic/departments');
  const positions = useCatalog<Position>('/api/academic/staff-positions');

  const filters = { q: query || undefined, department_id: department === 'all' ? undefined : department, position_id: position === 'all' ? undefined : position, is_active: active === 'all' ? undefined : active };
  const list = useKeyset<StaffMember>((afterId, signal) => api.get<Page<StaffMember>>('/api/academic/staff', { ...filters, after_id: afterId ?? undefined }, signal), JSON.stringify(filters));
  const filtered = Boolean(query) || department !== 'all' || position !== 'all' || active !== 'all';
  const clearAll = () => {
    clear();
    setDepartment('all');
    setPosition('all');
    setActive('all');
  };

  const departmentOptions = departments.items.map((item) => ({ value: item.id, label: item.name_ar }));
  const positionOptions = positions.items.map((item) => ({ value: item.id, label: item.name_ar }));
  const fields: FieldSpec[] = staffFields(departmentOptions, positionOptions);

  const columns: Column<StaffMember>[] = [
    { key: 'number', header: 'رقم الموظف', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.employee_number}</bdi> },
    { key: 'name', header: 'اسم الموظف', cell: (row) => <span className={styles.link}>{row.name_ar}</span> },
    { key: 'department', header: 'القسم', hideOnMobile: true, cell: (row) => (row.department_id ? departments.byId.get(row.department_id)?.name_ar ?? '—' : '—') },
    { key: 'position', header: 'المنصب الوظيفي', cell: (row) => (row.position_id ? positions.byId.get(row.position_id)?.name_ar ?? '—' : '—') },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => <RowMenu label={`إجراءات ${row.name_ar}`} items={canManage ? [{ key: 'edit', label: 'تعديل البيانات', icon: Pencil, onSelect: () => setDialog({ open: true, record: row }) }] : []} />,
    },
  ];

  return (
    <StaffSection section="staff" addLabel="أضف موظفاً" onAdd={canManage ? () => setDialog({ open: true, record: null }) : null}>
      <FilterBar label="تصفية الموظفين" onClear={filtered ? clearAll : null}>
        <FilterSlot grow>
          <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم الموظف أو رقمه" aria-label="ابحث باسم الموظف أو رقمه" maxLength={100} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="القسم" value={department} onChange={setDepartment} options={[{ value: 'all', label: 'جميع الأقسام' }, ...departmentOptions]} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="المنصب الوظيفي" value={position} onChange={setPosition} options={[{ value: 'all', label: 'جميع المناصب' }, ...positionOptions]} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="حالة الموظف" value={active} onChange={setActive} options={ACTIVE_FILTER_OPTIONS} />
        </FilterSlot>
      </FilterBar>
      <DataTable
        caption="الموظفون"
        columns={columns}
        rows={list.items}
        rowKey={(row) => row.id}
        status={list.status}
        errorState={<LoadFailed error={list.error} onRetry={list.reload} title="تعذّر تحميل الموظفين" />}
        emptyState={emptyFor(filtered, UsersRound, 'لا يوجد موظفون بعد', clearAll)}
        footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore, countLabel: countLabel(list.items.length) }}
      />
      <EntityFormDialog
        open={dialog.open}
        title={dialog.record ? 'تعديل بيانات الموظف' : 'أضف موظفاً'}
        fields={fields}
        record={dialog.record as unknown as Record<string, unknown> | null}
        mode={dialog.record ? 'edit' : 'create'}
        submitLabel={dialog.record ? 'احفظ التغييرات' : 'أضف الموظف'}
        successMessage={dialog.record ? 'حُفظت بيانات الموظف.' : 'أُضيف الموظف.'}
        send={(payload) => (dialog.record ? staffApi.update(dialog.record.id, payload) : staffApi.create(payload))}
        onSaved={() => {
          setDialog({ open: false, record: null });
          list.reload();
        }}
        onClose={() => setDialog({ open: false, record: null })}
      />
    </StaffSection>
  );
}

/* ------------------------------------------------------------------ departments */

export function DepartmentsPage() {
  const { can } = useAuth();
  const canManage = can('academic.staff.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [active, setActive] = useState('all');
  const [dialog, setDialog] = useState<{ open: boolean; record: Department | null }>({ open: false, record: null });
  const filters = { q: query || undefined, is_active: active === 'all' ? undefined : active };
  const list = useKeyset<Department>((afterId, signal) => api.get<Page<Department>>('/api/academic/departments', { ...filters, after_id: afterId ?? undefined }, signal), JSON.stringify(filters));
  const filtered = Boolean(query) || active !== 'all';
  const clearAll = () => {
    clear();
    setActive('all');
  };

  const columns: Column<Department>[] = [
    { key: 'name', header: 'اسم القسم', cell: (row) => <span className={styles.link}>{row.name_ar}</span> },
    { key: 'code', header: 'رمز القسم', numeric: true, cell: (row) => <bdi dir="ltr">{row.code}</bdi> },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => <RowMenu label={`إجراءات ${row.name_ar}`} items={canManage ? [{ key: 'edit', label: 'تعديل القسم', icon: Pencil, onSelect: () => setDialog({ open: true, record: row }) }] : []} />,
    },
  ];

  return (
    <StaffSection section="departments" addLabel="أضف قسماً" onAdd={canManage ? () => setDialog({ open: true, record: null }) : null}>
      <FilterBar label="تصفية الأقسام" onClear={filtered ? clearAll : null}>
        <FilterSlot grow>
          <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم القسم أو رمزه" aria-label="ابحث باسم القسم أو رمزه" maxLength={100} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="حالة القسم" value={active} onChange={setActive} options={ACTIVE_FILTER_OPTIONS} />
        </FilterSlot>
      </FilterBar>
      <DataTable
        caption="الأقسام"
        columns={columns}
        rows={list.items}
        rowKey={(row) => row.id}
        status={list.status}
        errorState={<LoadFailed error={list.error} onRetry={list.reload} title="تعذّر تحميل الأقسام" />}
        emptyState={emptyFor(filtered, Building2, 'لا توجد أقسام بعد', clearAll)}
        footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore, countLabel: countLabel(list.items.length) }}
      />
      <EntityFormDialog
        open={dialog.open}
        title={dialog.record ? 'تعديل القسم' : 'أضف قسماً'}
        fields={DEPARTMENT_FIELDS}
        record={dialog.record as unknown as Record<string, unknown> | null}
        mode={dialog.record ? 'edit' : 'create'}
        submitLabel={dialog.record ? 'احفظ التغييرات' : 'أضف القسم'}
        successMessage={dialog.record ? 'حُفظ القسم.' : 'أُضيف القسم.'}
        send={(payload) => (dialog.record ? departmentsApi.update(dialog.record.id, payload) : departmentsApi.create(payload))}
        onSaved={() => {
          setDialog({ open: false, record: null });
          list.reload();
        }}
        onClose={() => setDialog({ open: false, record: null })}
        size="standard"
        columns={1}
      />
    </StaffSection>
  );
}

/* ------------------------------------------------------------------ positions */

export function PositionsPage() {
  const { can } = useAuth();
  const canManage = can('academic.staff.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [department, setDepartment] = useState('all');
  const [dialog, setDialog] = useState<{ open: boolean; record: Position | null }>({ open: false, record: null });
  const departments = useCatalog<Department>('/api/academic/departments');
  const filters = { q: query || undefined, department_id: department === 'all' ? undefined : department };
  const list = useKeyset<Position>((afterId, signal) => api.get<Page<Position>>('/api/academic/staff-positions', { ...filters, after_id: afterId ?? undefined }, signal), JSON.stringify(filters));
  const filtered = Boolean(query) || department !== 'all';
  const clearAll = () => {
    clear();
    setDepartment('all');
  };
  const departmentOptions = departments.items.map((item) => ({ value: item.id, label: item.name_ar }));

  const columns: Column<Position>[] = [
    { key: 'name', header: 'اسم المنصب', cell: (row) => <span className={styles.link}>{row.name_ar}</span> },
    { key: 'department', header: 'القسم', cell: (row) => (row.department_id ? departments.byId.get(row.department_id)?.name_ar ?? '—' : '—') },
    { key: 'code', header: 'رمز المنصب', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.code}</bdi> },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => <RowMenu label={`إجراءات ${row.name_ar}`} items={canManage ? [{ key: 'edit', label: 'تعديل المنصب', icon: Pencil, onSelect: () => setDialog({ open: true, record: row }) }] : []} />,
    },
  ];

  return (
    <StaffSection section="positions" addLabel="أضف منصباً" onAdd={canManage ? () => setDialog({ open: true, record: null }) : null}>
      <FilterBar label="تصفية المناصب" onClear={filtered ? clearAll : null}>
        <FilterSlot grow>
          <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم المنصب أو رمزه" aria-label="ابحث باسم المنصب أو رمزه" maxLength={100} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="القسم" value={department} onChange={setDepartment} options={[{ value: 'all', label: 'جميع الأقسام' }, ...departmentOptions]} />
        </FilterSlot>
      </FilterBar>
      <DataTable
        caption="المناصب الوظيفية"
        columns={columns}
        rows={list.items}
        rowKey={(row) => row.id}
        status={list.status}
        errorState={<LoadFailed error={list.error} onRetry={list.reload} title="تعذّر تحميل المناصب" />}
        emptyState={emptyFor(filtered, Briefcase, 'لا توجد مناصب وظيفية بعد', clearAll)}
        footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore, countLabel: countLabel(list.items.length) }}
      />
      <EntityFormDialog
        open={dialog.open}
        title={dialog.record ? 'تعديل المنصب الوظيفي' : 'أضف منصباً'}
        fields={positionFields(departmentOptions)}
        record={dialog.record as unknown as Record<string, unknown> | null}
        mode={dialog.record ? 'edit' : 'create'}
        submitLabel={dialog.record ? 'احفظ التغييرات' : 'أضف المنصب'}
        successMessage={dialog.record ? 'حُفظ المنصب.' : 'أُضيف المنصب.'}
        send={(payload) => (dialog.record ? positionsApi.update(dialog.record.id, payload) : positionsApi.create(payload))}
        onSaved={() => {
          setDialog({ open: false, record: null });
          list.reload();
        }}
        onClose={() => setDialog({ open: false, record: null })}
        size="standard"
        columns={1}
      />
    </StaffSection>
  );
}
