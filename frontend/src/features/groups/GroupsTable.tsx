import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { BookOpen, CircleAlert, Eye, Pencil, Plus, RotateCw, SearchX, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { groupsApi } from '../../lib/api/groups';
import { describeLoadError } from '../../lib/api/messages';
import type { Group, GroupStatus } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { GROUP_STATUS, optionsOf, weekdayList } from '../../lib/labels';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, StatusChip } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ConfirmDialog, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import { GroupFormDialog } from './GroupFormDialog';

const STATUS_FILTER: Array<{ value: 'all' | GroupStatus; label: string }> = [{ value: 'all', label: 'جميع الحالات' }, ...optionsOf(GROUP_STATUS)];

/** The groups the caller may open (the server scopes the list), with create, edit and delete for the administrator. */
export function GroupsTable({ teacherId }: { teacherId?: number }) {
  const { can, perspective } = useAuth();
  const navigate = useNavigate();
  const canManage = can('groups.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [status, setStatus] = useState<'all' | GroupStatus>('all');
  const [editing, setEditing] = useState<{ open: boolean; group: Group | null }>({ open: false, group: null });
  const [removing, setRemoving] = useState<Group | null>(null);

  const list = useKeyset<Group>(
    (afterId, signal) => groupsApi.page({ search: query || undefined, status: status === 'all' ? undefined : status, teacher_id: teacherId }, afterId, signal),
    JSON.stringify({ query, status, teacherId }),
  );
  const filtered = query !== '' || status !== 'all';
  const resetFilters = () => {
    clear();
    setStatus('all');
  };

  const columns: Column<Group>[] = [
    {
      key: 'name',
      header: 'المجموعة',
      width: '30%',
      cell: (row) => (
        <span className={page.cellStack}>
          <Link to={`/groups/${row.id}`} className={page.link}>
            {row.name}
          </Link>
          <span className={page.secondaryLine}>{row.course?.name}</span>
        </span>
      ),
    },
    ...(perspective === 'teacher' || teacherId !== undefined
      ? []
      : [{ key: 'teacher', header: 'المدرّس', hideOnMobile: true, cell: (row: Group) => <span className={page.nowrap}>{row.teacher?.full_name ?? ''}</span> }]),
    {
      key: 'schedule',
      header: 'المواعيد',
      hideOnMobile: true,
      cell: (row) => (
        <span className={page.cellStack}>
          <span className={page.nowrap}>{weekdayList(row.schedule_days)}</span>
          <bdi dir="ltr" className={page.secondaryLine}>
            {row.start_time}–{row.end_time}
          </bdi>
        </span>
      ),
    },
    {
      key: 'seats',
      header: 'الطلاب',
      numeric: true,
      cell: (row) => {
        const enrolled = row.active_enrollments_count ?? 0;
        return (
          <span className={page.seats}>
            <bdi dir="ltr">
              {enrolled} / {row.capacity}
            </bdi>
            <span className={page.seatsBar} aria-hidden="true">
              <span style={{ inlineSize: `${row.capacity > 0 ? Math.min(100, (enrolled / row.capacity) * 100) : 0}%` }} />
            </span>
          </span>
        );
      },
    },
    {
      key: 'dates',
      header: 'الفترة',
      hideOnMobile: true,
      cell: (row) => (
        <span className={page.cellStack}>
          <bdi dir="ltr" className={page.nowrap}>
            {row.start_date}
          </bdi>
          <bdi dir="ltr" className={page.secondaryLine}>
            {row.end_date}
          </bdi>
        </span>
      ),
    },
    { key: 'status', header: 'الحالة', cell: (row) => <StatusChip tone={GROUP_STATUS[row.status].tone} label={GROUP_STATUS[row.status].label} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.name}`}
          items={[
            { key: 'open', label: 'فتح صفحة المجموعة', icon: Eye, onSelect: () => navigate(`/groups/${row.id}`) },
            ...(canManage
              ? [
                  { key: 'edit', label: 'تعديل المجموعة', icon: Pencil, onSelect: () => setEditing({ open: true, group: row }) },
                  { key: 'delete', label: 'حذف المجموعة', icon: Trash2, tone: 'danger' as const, onSelect: () => setRemoving(row) },
                ]
              : []),
          ]}
        />
      ),
    },
  ];

  return (
    <div className={page.stack}>
      <div className={page.sectionHeader}>
        <FilterBar label="تصفية المجموعات" onClear={filtered ? resetFilters : null}>
          <FilterSlot grow>
            <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث باسم المجموعة" aria-label="ابحث باسم المجموعة" maxLength={100} />
          </FilterSlot>
          <FilterSlot>
            <Select ariaLabel="حالة المجموعة" value={status} onChange={setStatus} options={STATUS_FILTER} />
          </FilterSlot>
        </FilterBar>
        {canManage ? (
          <Button icon={Plus} onClick={() => setEditing({ open: true, group: null })}>
            مجموعة جديدة
          </Button>
        ) : null}
      </div>
      <DataTable
        caption="المجموعات"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        errorState={
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل المجموعات"
            description={describeLoadError(list.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
          />
        }
        emptyState={
          filtered ? (
            <EmptyState icon={SearchX} title="لم نجد مجموعات مطابقة" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={resetFilters}>مسح عوامل التصفية</Button>} />
          ) : (
            <EmptyState
              icon={BookOpen}
              title={perspective === 'student' ? 'لست مسجّلاً في أي مجموعة بعد.' : perspective === 'teacher' ? 'لا توجد مجموعات مسندة إليك بعد.' : 'لا توجد مجموعات بعد.'}
              action={canManage ? <Button icon={Plus} onClick={() => setEditing({ open: true, group: null })}>مجموعة جديدة</Button> : undefined}
            />
          )
        }
        footer={{
          hasMore: list.hasMore,
          loadingMore: list.loadingMore,
          loadMoreFailed: Boolean(list.loadMoreError),
          onLoadMore: list.loadMore,
          countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'مجموعة معروضة' : 'مجموعات معروضة'}`,
        }}
      />
      <GroupFormDialog
        open={editing.open}
        group={editing.group}
        onClose={() => setEditing({ open: false, group: null })}
        onSaved={(saved) => {
          setEditing({ open: false, group: null });
          if (editing.group) list.reload();
          else navigate(`/groups/${saved.id}`);
        }}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف المجموعة"
        description={
          <p>
            ستُحذف المجموعة «{removing?.name}» وغرفة الدردشة الخاصة بها. لا يمكن حذف مجموعة سجّل فيها طالب؛ غيّر حالتها إلى «ملغاة» بدلاً من ذلك.
          </p>
        }
        confirmLabel="احذف المجموعة"
        tone="danger"
        successMessage="حُذفت المجموعة."
        onConfirm={() => groupsApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          list.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </div>
  );
}
