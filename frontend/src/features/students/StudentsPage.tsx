import { useEffect, useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CircleAlert, Ellipsis, Eye, Pencil, Plus, RotateCw, SearchX, UsersRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { describeLoadError } from '../../lib/api/messages';
import type { StudentStatus, StudentSummary } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip, Tag } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { Menu } from '../../components/ui/Menu';
import { Select } from '../../components/ui/Select';
import { fetchStudents, STUDENT_STATUS, studentStatus, type StudentFilters } from './api';
import styles from './StudentsPage.module.css';

const STATUS_OPTIONS: Array<{ value: StudentStatus | 'all'; label: string }> = [
  { value: 'all', label: 'جميع الحالات' },
  ...(Object.keys(STUDENT_STATUS) as StudentStatus[]).map((value) => ({ value, label: STUDENT_STATUS[value].label })),
];

/** Screen 11 — students list (GET /api/academic/students: q, status, archived; keyset). */
export function StudentsPage() {
  const { can } = useAuth();
  const navigate = useNavigate();
  const canManage = can('academic.students.manage');

  const [search, setSearch] = useState('');
  const [query, setQuery] = useState('');
  const [status, setStatus] = useState<StudentFilters['status']>('all');
  const [archivedOnly, setArchivedOnly] = useState(false);

  // Remote search is debounced by 250 ms; clearing applies immediately.
  useEffect(() => {
    if (search === '') {
      setQuery('');
      return;
    }
    const timer = window.setTimeout(() => setQuery(search), 250);
    return () => window.clearTimeout(timer);
  }, [search]);

  const filters: StudentFilters = useMemo(() => ({ q: query, status, archived: archivedOnly ? 'only' : 'exclude' }), [query, status, archivedOnly]);
  const filterKey = JSON.stringify(filters);
  const list = useKeyset<StudentSummary>((afterId, signal) => fetchStudents(filters, afterId, signal), filterKey);
  const filtered = query.trim() !== '' || status !== 'all' || archivedOnly;

  const clearFilters = () => {
    setSearch('');
    setQuery('');
    setStatus('all');
    setArchivedOnly(false);
  };

  const columns: Column<StudentSummary>[] = [
    {
      key: 'number',
      header: 'رقم الطالب',
      numeric: true,
      hideOnMobile: true,
      cell: (row) => <bdi dir="ltr">{row.student_number}</bdi>,
    },
    {
      key: 'name',
      header: 'اسم الطالب',
      cell: (row) => (
        <span className={styles.nameCell}>
          <span className={styles.name}>{row.name_ar}</span>
          <bdi dir="ltr" className={styles.mobileNumber}>
            {row.student_number}
          </bdi>
        </span>
      ),
    },
    {
      key: 'status',
      header: 'الحالة',
      cell: (row) => {
        const meta = studentStatus(row.status);
        return (
          <span className={styles.chips}>
            <StatusChip tone={meta.tone} label={meta.label} />
            {archivedOnly ? <Tag>مؤرشف</Tag> : null}
          </span>
        );
      },
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => (
        <Menu
          label={`إجراءات ${row.name_ar}`}
          align="start"
          items={[
            { key: 'view', label: 'عرض الملف الشخصي', icon: Eye, onSelect: () => navigate(`/students/${row.id}`) },
            ...(canManage && !archivedOnly ? [{ key: 'edit', label: 'تعديل البيانات', icon: Pencil, onSelect: () => navigate(`/students/${row.id}/edit`) }] : []),
          ]}
          trigger={(props) => (
            <button type="button" className={styles.rowMenu} aria-label={`إجراءات ${row.name_ar}`} {...props}>
              <Ellipsis size={20} strokeWidth={1.75} aria-hidden="true" />
            </button>
          )}
        />
      ),
    },
  ];

  const emptyState = filtered ? (
    <EmptyState
      icon={archivedOnly && !query && status === 'all' ? UsersRound : SearchX}
      title={archivedOnly && !query && status === 'all' ? 'لا توجد سجلات مؤرشفة' : 'لم نجد نتائج مطابقة'}
      description="غيّر عوامل التصفية أو امسحها لعرض جميع الطلاب."
      action={<Button variant="secondary" onClick={clearFilters}>مسح عوامل التصفية</Button>}
    />
  ) : (
    <EmptyState
      icon={UsersRound}
      title="لا يوجد طلاب بعد"
      description={canManage ? 'أضف أول طالب لبدء بناء سجلات المدرسة.' : 'ستظهر هنا سجلات الطلاب عند إضافتها.'}
      action={canManage ? <Button icon={Plus} onClick={() => navigate('/students/new')}>أضف طالباً</Button> : undefined}
    />
  );

  return (
    <>
      <PageHeader
        title="الطلاب"
        description="استعرض سجلات الطلاب وأدر بياناتهم داخل المدرسة."
        breadcrumbs={[{ label: 'الطلاب' }]}
        actions={canManage ? <Button icon={Plus} onClick={() => navigate('/students/new')}>أضف طالباً</Button> : undefined}
      />
      <Panel>
        <div className={styles.stack}>
          <div className={styles.filters} role="search" aria-label="تصفية الطلاب">
            <div className={styles.search}>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث بالاسم أو رقم الطالب" aria-label="ابحث بالاسم أو رقم الطالب" maxLength={100} />
            </div>
            <div className={styles.status}>
              <Select ariaLabel="حالة الطالب" value={status} onChange={setStatus} options={STATUS_OPTIONS} />
            </div>
            <Checkbox label="عرض الطلاب المؤرشفين" checked={archivedOnly} onChange={(event) => setArchivedOnly(event.target.checked)} />
            {filtered ? (
              <button type="button" className={styles.clear} onClick={clearFilters}>
                مسح عوامل التصفية
              </button>
            ) : null}
          </div>
          <DataTable
            caption="قائمة الطلاب"
            columns={columns}
            rows={list.items}
            rowKey={(row) => row.id}
            status={list.status}
            emptyState={emptyState}
            errorState={
              <EmptyState
                tone="error"
                icon={CircleAlert}
                title="تعذّر تحميل الطلاب"
                description={describeLoadError(list.error)}
                action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
              />
            }
            footer={{
              hasMore: list.hasMore,
              loadingMore: list.loadingMore,
              loadMoreFailed: Boolean(list.loadMoreError),
              onLoadMore: list.loadMore,
              countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'سجل معروض' : 'سجلاً معروضاً'}`,
            }}
          />
        </div>
      </Panel>
    </>
  );
}
