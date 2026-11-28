import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { CircleAlert, ContactRound, Eye, Pencil, Plus, RotateCw, SearchX } from 'lucide-react';
import { teachersApi } from '../../lib/api/people';
import { describeLoadError } from '../../lib/api/messages';
import type { Teacher } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { ACTIVE_FILTER_OPTIONS, useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ActiveChip, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import { sendWithAccount, TEACHER_FIELDS } from './fields';

/** Screen: the teachers of the institute (administrator only). */
export function TeachersPage() {
  const navigate = useNavigate();
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [active, setActive] = useState('all');
  const [editing, setEditing] = useState<{ open: boolean; teacher: Teacher | null }>({ open: false, teacher: null });

  const list = useKeyset<Teacher>(
    (afterId, signal) => teachersApi.page({ search: query || undefined, is_active: active === 'all' ? undefined : active }, afterId, signal),
    JSON.stringify({ query, active }),
  );
  const filtered = query !== '' || active !== 'all';
  const resetFilters = () => {
    clear();
    setActive('all');
  };

  const columns: Column<Teacher>[] = [
    {
      key: 'name',
      header: 'المدرّس',
      cell: (row) => (
        <span className={page.cellStack}>
          <Link to={`/teachers/${row.id}`} className={page.link}>
            {row.full_name}
          </Link>
          {row.specialization ? <span className={page.secondaryLine}>{row.specialization}</span> : null}
        </span>
      ),
    },
    { key: 'phone', header: 'الهاتف', numeric: true, hideOnMobile: true, cell: (row) => (row.phone ? <bdi dir="ltr">{row.phone}</bdi> : '—') },
    { key: 'email', header: 'حساب الدخول', hideOnMobile: true, cell: (row) => (row.email ? <bdi dir="ltr">{row.email}</bdi> : <span className={page.muted}>بلا حساب</span>) },
    { key: 'groups', header: 'المجموعات', numeric: true, cell: (row) => <bdi dir="ltr">{row.groups_count ?? 0}</bdi> },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.full_name}`}
          items={[
            { key: 'view', label: 'عرض الملف', icon: Eye, onSelect: () => navigate(`/teachers/${row.id}`) },
            { key: 'edit', label: 'تعديل البيانات', icon: Pencil, onSelect: () => setEditing({ open: true, teacher: row }) },
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="المدرّسون"
        description="ملفات المدرّسين وحسابات دخولهم والمجموعات المسندة إليهم."
        breadcrumbs={[{ label: 'المدرّسون' }]}
        actions={<Button icon={Plus} onClick={() => setEditing({ open: true, teacher: null })}>أضف مدرّساً</Button>}
      />
      <Panel>
        <div className={page.stack}>
          <FilterBar label="تصفية المدرّسين" onClear={filtered ? resetFilters : null}>
            <FilterSlot grow>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم المدرّس" aria-label="ابحث باسم المدرّس" maxLength={100} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="حالة المدرّس" value={active} onChange={setActive} options={ACTIVE_FILTER_OPTIONS} />
            </FilterSlot>
          </FilterBar>
          <DataTable
            caption="المدرّسون"
            columns={columns}
            rows={list.items}
            rowKey={(row) => String(row.id)}
            status={list.status}
            errorState={
              <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل المدرّسين" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />
            }
            emptyState={
              filtered ? (
                <EmptyState icon={SearchX} title="لم نجد مدرّسين مطابقين" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={resetFilters}>مسح عوامل التصفية</Button>} />
              ) : (
                <EmptyState icon={ContactRound} title="لا يوجد مدرّسون بعد." action={<Button icon={Plus} onClick={() => setEditing({ open: true, teacher: null })}>أضف مدرّساً</Button>} />
              )
            }
            footer={{
              hasMore: list.hasMore,
              loadingMore: list.loadingMore,
              loadMoreFailed: Boolean(list.loadMoreError),
              onLoadMore: list.loadMore,
              countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'سجل معروض' : 'سجلات معروضة'}`,
            }}
          />
        </div>
      </Panel>
      <EntityFormDialog
        open={editing.open}
        title={editing.teacher ? 'تعديل بيانات المدرّس' : 'أضف مدرّساً'}
        fields={TEACHER_FIELDS}
        record={editing.teacher ? { ...editing.teacher } : null}
        mode={editing.teacher ? 'edit' : 'create'}
        submitLabel={editing.teacher ? 'احفظ التغييرات' : 'أضف المدرّس'}
        successMessage={editing.teacher ? 'حُفظت بيانات المدرّس.' : 'أُضيف المدرّس.'}
        send={(payload) => (editing.teacher ? teachersApi.update(editing.teacher.id, payload) : sendWithAccount(payload, teachersApi.create))}
        onSaved={(saved) => {
          const wasEdit = editing.teacher !== null;
          setEditing({ open: false, teacher: null });
          if (wasEdit) list.update((items) => items.map((item) => (item.id === saved.id ? { ...item, ...saved } : item)));
          else navigate(`/teachers/${saved.id}`);
        }}
        onClose={() => setEditing({ open: false, teacher: null })}
      />
    </>
  );
}
