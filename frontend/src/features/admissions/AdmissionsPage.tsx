import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { CircleAlert, Eye, FileText, RotateCw, SearchX } from 'lucide-react';
import { api, type Page } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import { formatCount } from '../../lib/format';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useGradeNames } from '../../lib/useGradeNames';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, StatusChip } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import { ADMISSION_STATUS, admissionStatus, type AdmissionStatus, type AdmissionSummary } from './admissions';
import styles from './Admissions.module.css';

const STATUS_OPTIONS = [{ value: 'all', label: 'جميع الحالات' }, ...(Object.keys(ADMISSION_STATUS) as AdmissionStatus[]).map((value) => ({ value, label: ADMISSION_STATUS[value].label }))];

/** Screen 14 — admission applications (GET /api/academic/admissions: q, status; keyset). */
export function AdmissionsPage() {
  const navigate = useNavigate();
  const grades = useGradeNames();
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [status, setStatus] = useState('all');
  const filters = { q: query || undefined, status: status === 'all' ? undefined : status };
  const list = useKeyset<AdmissionSummary>((afterId, signal) => api.get<Page<AdmissionSummary>>('/api/academic/admissions', { ...filters, after_id: afterId ?? undefined }, signal), JSON.stringify(filters));
  const filtered = Boolean(query) || status !== 'all';
  const clearAll = () => {
    clear();
    setStatus('all');
  };

  const columns: Column<AdmissionSummary>[] = [
    { key: 'number', header: 'رقم الطلب', numeric: true, hideOnMobile: true, cell: (row) => <bdi dir="ltr">{row.application_number}</bdi> },
    {
      key: 'student',
      header: 'اسم الطالب',
      cell: (row) => (
        <Link to={`/admissions/${row.id}`} className={styles.link}>
          {row.student_name_ar}
        </Link>
      ),
    },
    { key: 'grade', header: 'الصف المطلوب', hideOnMobile: true, cell: (row) => grades.get(row.grade_level_id) ?? '—' },
    { key: 'guardian', header: 'ولي الأمر', hideOnMobile: true, cell: (row) => row.guardian_name_ar },
    { key: 'status', header: 'حالة الطلب', cell: (row) => <StatusChip {...admissionStatus(row.status)} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => <RowMenu label={`إجراءات طلب ${row.student_name_ar}`} items={[{ key: 'view', label: 'عرض تفاصيل الطلب', icon: Eye, onSelect: () => navigate(`/admissions/${row.id}`) }]} />,
    },
  ];

  return (
    <>
      <PageHeader title="طلبات القبول" description="تابع طلبات قبول الطلاب وحالاتها قبل التسجيل الدراسي." breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'طلبات القبول' }]} />
      <Panel>
        <div className={styles.stack}>
          <FilterBar label="تصفية طلبات القبول" onClear={filtered ? clearAll : null}>
            <FilterSlot grow>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث برقم الطلب أو اسم الطالب أو ولي الأمر" aria-label="ابحث برقم الطلب أو اسم الطالب أو ولي الأمر" maxLength={100} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="حالة الطلب" value={status} onChange={setStatus} options={STATUS_OPTIONS} />
            </FilterSlot>
          </FilterBar>
          <DataTable
            caption="طلبات القبول"
            columns={columns}
            rows={list.items}
            rowKey={(row) => row.id}
            status={list.status}
            errorState={
              <EmptyState
                tone="error"
                icon={CircleAlert}
                title="تعذّر تحميل طلبات القبول"
                description={describeLoadError(list.error)}
                action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
              />
            }
            emptyState={
              filtered ? (
                <EmptyState icon={SearchX} title="لم نجد طلبات مطابقة" description="غيّر عوامل التصفية أو امسحها." action={<Button variant="secondary" onClick={clearAll}>مسح عوامل التصفية</Button>} />
              ) : (
                <EmptyState icon={FileText} title="لا توجد طلبات قبول بعد" />
              )
            }
            footer={{
              hasMore: list.hasMore,
              loadingMore: list.loadingMore,
              loadMoreFailed: Boolean(list.loadMoreError),
              onLoadMore: list.loadMore,
              countLabel: `${formatCount(list.items.length)} ${list.items.length === 1 ? 'طلب معروض' : 'طلبات معروضة'}`,
            }}
          />
        </div>
      </Panel>
    </>
  );
}
