import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { CircleAlert, Eye, Plus, RotateCw, SearchX, UsersRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, type Page } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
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
import { GUARDIAN_FIELDS, guardiansApi, type GuardianSummary } from './guardians';
import styles from './People.module.css';

/** Screen 15 — guardians list (GET /api/academic/guardians: q, is_active; keyset). */
export function GuardiansPage() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const canManage = can('academic.guardians.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [active, setActive] = useState('all');
  const [adding, setAdding] = useState(false);
  const filters = { q: query || undefined, is_active: active === 'all' ? undefined : active };
  const list = useKeyset<GuardianSummary>((afterId, signal) => api.get<Page<GuardianSummary>>('/api/academic/guardians', { ...filters, after_id: afterId ?? undefined }, signal), JSON.stringify(filters));
  const filtered = Boolean(query) || active !== 'all';
  const clearAll = () => {
    clear();
    setActive('all');
  };

  const columns: Column<GuardianSummary>[] = [
    {
      key: 'name',
      header: 'اسم ولي الأمر',
      cell: (row) => (
        <Link to={`/guardians/${row.id}`} className={styles.link}>
          {row.name_ar}
        </Link>
      ),
    },
    { key: 'name_en', header: 'الاسم بالإنجليزية', hideOnMobile: true, cell: (row) => (row.name_en ? <bdi dir="ltr">{row.name_en}</bdi> : '—') },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => <RowMenu label={`إجراءات ${row.name_ar}`} items={[{ key: 'view', label: 'عرض الملف الشخصي', icon: Eye, onSelect: () => navigate(`/guardians/${row.id}`) }]} />,
    },
  ];

  return (
    <>
      <PageHeader
        title="أولياء الأمور"
        description="استعرض سجلات أولياء الأمور والطلاب المرتبطين بهم."
        breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'أولياء الأمور' }]}
        actions={canManage ? <Button icon={Plus} onClick={() => setAdding(true)}>أضف ولي أمر</Button> : undefined}
      />
      <Panel>
        <div className={styles.stack}>
          <FilterBar label="تصفية أولياء الأمور" onClear={filtered ? clearAll : null}>
            <FilterSlot grow>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث بالاسم أو الهاتف أو البريد" aria-label="ابحث باسم ولي الأمر أو هاتفه أو بريده" maxLength={100} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="حالة ولي الأمر" value={active} onChange={setActive} options={ACTIVE_FILTER_OPTIONS} />
            </FilterSlot>
          </FilterBar>
          <DataTable
            caption="أولياء الأمور"
            columns={columns}
            rows={list.items}
            rowKey={(row) => row.id}
            status={list.status}
            errorState={
              <EmptyState
                tone="error"
                icon={CircleAlert}
                title="تعذّر تحميل أولياء الأمور"
                description={describeLoadError(list.error)}
                action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
              />
            }
            emptyState={
              filtered ? (
                <EmptyState icon={SearchX} title="لم نجد نتائج مطابقة" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={clearAll}>مسح عوامل التصفية</Button>} />
              ) : (
                <EmptyState icon={UsersRound} title="لا يوجد أولياء أمور بعد" />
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
        open={adding}
        title="أضف ولي أمر"
        description="يُنشأ ملف ولي الأمر فقط؛ يُربط بالطلاب وبحساب البوابة من ملفه الشخصي."
        fields={GUARDIAN_FIELDS}
        record={null}
        mode="create"
        submitLabel="أضف ولي الأمر"
        successMessage="أُضيف ولي الأمر."
        send={guardiansApi.create}
        onSaved={(saved) => {
          setAdding(false);
          navigate(`/guardians/${saved.id}`);
        }}
        onClose={() => setAdding(false)}
      />
    </>
  );
}
