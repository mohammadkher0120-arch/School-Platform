import { useMemo, useState } from 'react';
import { useQueryAction } from '../../lib/useQueryAction';
import { Link, useNavigate } from 'react-router-dom';
import { CircleAlert, Eye, Pencil, Plus, RotateCw, SearchX, UsersRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { getAllPages } from '../../lib/api/endpoints';
import { groupsApi } from '../../lib/api/groups';
import { studentsApi } from '../../lib/api/people';
import { describeLoadError } from '../../lib/api/messages';
import type { Student, StudentStatus } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { optionsOf, STUDENT_STATUS } from '../../lib/labels';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import { useOptionList } from '../../lib/useOptions';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import { sendWithAccount, STUDENT_FIELDS } from './fields';

const STATUS_FILTER: Array<{ value: 'all' | StudentStatus; label: string }> = [{ value: 'all', label: 'جميع الحالات' }, ...optionsOf(STUDENT_STATUS)];

/** Screen: every student for the administrator; the students of their own groups for a teacher (read-only). */
export function StudentsPage() {
  const { can, perspective } = useAuth();
  const navigate = useNavigate();
  const canManage = can('students.manage');
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [status, setStatus] = useState<'all' | StudentStatus>('all');
  const [groupId, setGroupId] = useState('all');
  const [editing, setEditing] = useState<{ open: boolean; student: Student | null }>({ open: false, student: null });
  useQueryAction('1', () => setEditing({ open: true, student: null }), canManage);

  const groups = useOptionList((signal) => getAllPages((after, s) => groupsApi.page({}, after, s), signal), true, 'students-groups');
  const groupOptions = useMemo(
    () => [{ value: 'all', label: 'جميع المجموعات' }, ...(groups.data ?? []).map((group) => ({ value: String(group.id), label: group.name }))],
    [groups.data],
  );

  const list = useKeyset<Student>(
    (afterId, signal) =>
      studentsApi.page(
        { search: query || undefined, status: status === 'all' ? undefined : status, group_id: groupId === 'all' ? undefined : Number(groupId) },
        afterId,
        signal,
      ),
    JSON.stringify({ query, status, groupId }),
  );
  const filtered = query !== '' || status !== 'all' || groupId !== 'all';
  const resetFilters = () => {
    clear();
    setStatus('all');
    setGroupId('all');
  };
  const title = perspective === 'teacher' ? 'طلابي' : 'الطلاب';

  const columns: Column<Student>[] = [
    { key: 'number', header: 'رقم الطالب', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.student_number}</bdi> },
    {
      key: 'name',
      header: 'الطالب',
      cell: (row) => (
        <Link to={`/students/${row.id}`} className={page.link}>
          {row.full_name}
        </Link>
      ),
    },
    { key: 'phone', header: 'الهاتف', numeric: true, hideOnMobile: true, cell: (row) => (row.phone ? <bdi dir="ltr">{row.phone}</bdi> : '—') },
    { key: 'guardian', header: 'ولي الأمر', hideOnMobile: true, cell: (row) => row.guardian_name ?? '—' },
    { key: 'status', header: 'الحالة', cell: (row) => <StatusChip tone={STUDENT_STATUS[row.status].tone} label={STUDENT_STATUS[row.status].label} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.full_name}`}
          items={[
            { key: 'view', label: 'عرض الملف', icon: Eye, onSelect: () => navigate(`/students/${row.id}`) },
            ...(canManage ? [{ key: 'edit', label: 'تعديل البيانات', icon: Pencil, onSelect: () => setEditing({ open: true, student: row }) }] : []),
          ]}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title={title}
        description={perspective === 'teacher' ? 'طلاب مجموعاتك. للتسجيل أو التعديل تواصل مع إدارة المعهد.' : 'سجلات الطلاب وحساباتهم وأولياء أمورهم.'}
        breadcrumbs={[{ label: title }]}
        actions={canManage ? <Button icon={Plus} onClick={() => setEditing({ open: true, student: null })}>أضف طالباً</Button> : undefined}
      />
      <Panel>
        <div className={page.stack}>
          <FilterBar label="تصفية الطلاب" onClear={filtered ? resetFilters : null}>
            <FilterSlot grow>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث بالاسم أو رقم الطالب" aria-label="ابحث بالاسم أو رقم الطالب" maxLength={100} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="المجموعة" value={groupId} onChange={setGroupId} options={groupOptions} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="حالة الطالب" value={status} onChange={setStatus} options={STATUS_FILTER} />
            </FilterSlot>
          </FilterBar>
          <DataTable
            caption={title}
            columns={columns}
            rows={list.items}
            rowKey={(row) => String(row.id)}
            status={list.status}
            errorState={
              <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الطلاب" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />
            }
            emptyState={
              filtered ? (
                <EmptyState icon={SearchX} title="لم نجد طلاباً مطابقين" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={resetFilters}>مسح عوامل التصفية</Button>} />
              ) : (
                <EmptyState
                  icon={UsersRound}
                  title={perspective === 'teacher' ? 'لا يوجد طلاب في مجموعاتك بعد.' : 'لا يوجد طلاب بعد.'}
                  action={canManage ? <Button icon={Plus} onClick={() => setEditing({ open: true, student: null })}>أضف طالباً</Button> : undefined}
                />
              )
            }
            footer={{
              hasMore: list.hasMore,
              loadingMore: list.loadingMore,
              loadMoreFailed: Boolean(list.loadMoreError),
              onLoadMore: list.loadMore,
              countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'طالب معروض' : 'طلاب معروضون'}`,
            }}
          />
        </div>
      </Panel>
      <EntityFormDialog
        open={editing.open}
        title={editing.student ? 'تعديل بيانات الطالب' : 'أضف طالباً'}
        fields={STUDENT_FIELDS}
        record={editing.student ? { ...editing.student } : null}
        mode={editing.student ? 'edit' : 'create'}
        submitLabel={editing.student ? 'احفظ التغييرات' : 'أضف الطالب'}
        successMessage={editing.student ? 'حُفظت بيانات الطالب.' : 'أُضيف الطالب.'}
        send={(payload) => (editing.student ? studentsApi.update(editing.student.id, payload) : sendWithAccount(payload, studentsApi.create))}
        onSaved={(saved) => {
          const wasEdit = editing.student !== null;
          setEditing({ open: false, student: null });
          if (wasEdit) list.update((items) => items.map((item) => (item.id === saved.id ? saved : item)));
          else navigate(`/students/${saved.id}`);
        }}
        onClose={() => setEditing({ open: false, student: null })}
      />
    </>
  );
}
