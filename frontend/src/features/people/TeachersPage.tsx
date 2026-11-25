import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { CircleAlert, ContactRound, Eye, Pencil, Plus, RotateCw, SearchX } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, type Page } from '../../lib/api/client';
import { describeError, describeLoadError } from '../../lib/api/messages';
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
import { useToast } from '../../components/ui/Toast';
import { TEACHER_FIELDS, teachersApi, type TeacherDetail, type TeacherSummary } from './teachers';
import styles from './People.module.css';

/** Screen 16 — teachers list (GET /api/academic/teachers: q, is_active; keyset). */
export function TeachersPage() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const toast = useToast();
  const canManage = can('academic.teachers.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [active, setActive] = useState('all');
  const [dialog, setDialog] = useState<{ open: boolean; teacher: TeacherDetail | null }>({ open: false, teacher: null });

  const filterKey = JSON.stringify({ query, active });
  const list = useKeyset<TeacherSummary>(
    (afterId, signal) =>
      api.get<Page<TeacherSummary>>('/api/academic/teachers', { after_id: afterId ?? undefined, q: query || undefined, is_active: active === 'all' ? undefined : active }, signal),
    filterKey,
  );
  const filtered = query !== '' || active !== 'all';

  const openEdit = async (row: TeacherSummary) => {
    try {
      setDialog({ open: true, teacher: await teachersApi.show(row.id) });
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر فتح بيانات المعلم. أعد المحاولة.'));
    }
  };

  const columns: Column<TeacherSummary>[] = [
    { key: 'number', header: 'رقم المعلم', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.employee_number}</bdi> },
    {
      key: 'name',
      header: 'اسم المعلم',
      cell: (row) => (
        <Link to={`/teachers/${row.id}`} className={styles.link}>
          {row.name_ar}
        </Link>
      ),
    },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.name_ar}`}
          items={[
            { key: 'view', label: 'عرض الملف الشخصي', icon: Eye, onSelect: () => navigate(`/teachers/${row.id}`) },
            ...(canManage ? [{ key: 'edit', label: 'تعديل البيانات', icon: Pencil, onSelect: () => void openEdit(row) }] : []),
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="المعلمون"
        description="استعرض سجلات المعلمين وأدر بياناتهم وتكليفاتهم التدريسية."
        breadcrumbs={[{ label: 'المعلمون والموظفون', to: '/teachers' }, { label: 'المعلمون' }]}
        actions={canManage ? <Button icon={Plus} onClick={() => setDialog({ open: true, teacher: null })}>أضف معلماً</Button> : undefined}
      />
      <Panel>
        <div className={styles.stack}>
          <FilterBar
            label="تصفية المعلمين"
            onClear={
              filtered
                ? () => {
                    clear();
                    setActive('all');
                  }
                : null
            }
          >
            <FilterSlot grow>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم المعلم أو رقمه" aria-label="ابحث باسم المعلم أو رقمه" maxLength={100} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="حالة المعلم" value={active} onChange={setActive} options={ACTIVE_FILTER_OPTIONS} />
            </FilterSlot>
          </FilterBar>
          <DataTable
            caption="المعلمون"
            columns={columns}
            rows={list.items}
            rowKey={(row) => row.id}
            status={list.status}
            errorState={
              <EmptyState
                tone="error"
                icon={CircleAlert}
                title="تعذّر تحميل المعلمين"
                description={describeLoadError(list.error)}
                action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
              />
            }
            emptyState={
              filtered ? (
                <EmptyState icon={SearchX} title="لم نجد نتائج مطابقة" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={() => { clear(); setActive('all'); }}>مسح عوامل التصفية</Button>} />
              ) : (
                <EmptyState icon={ContactRound} title="لا يوجد معلمون بعد" action={canManage ? <Button icon={Plus} onClick={() => setDialog({ open: true, teacher: null })}>أضف معلماً</Button> : undefined} />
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
        open={dialog.open}
        title={dialog.teacher ? 'تعديل بيانات المعلم' : 'أضف معلماً'}
        fields={TEACHER_FIELDS}
        record={dialog.teacher as unknown as Record<string, unknown> | null}
        mode={dialog.teacher ? 'edit' : 'create'}
        submitLabel={dialog.teacher ? 'احفظ التغييرات' : 'أضف المعلم'}
        successMessage={dialog.teacher ? 'حُفظت بيانات المعلم.' : 'أُضيف المعلم.'}
        send={(payload) => (dialog.teacher ? teachersApi.update(dialog.teacher.id, payload) : teachersApi.create(payload))}
        onSaved={(saved) => {
          setDialog({ open: false, teacher: null });
          if (dialog.teacher) list.update((items) => items.map((item) => (item.id === saved.id ? saved : item)));
          else navigate(`/teachers/${saved.id}`);
        }}
        onClose={() => setDialog({ open: false, teacher: null })}
      />
    </>
  );
}
