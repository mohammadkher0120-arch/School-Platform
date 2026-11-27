import { useMemo, useState } from 'react';
import { CircleAlert, Library, Pencil, Plus, RotateCw, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { coursesApi } from '../../lib/api/courses';
import { getAllPages } from '../../lib/api/endpoints';
import { describeLoadError } from '../../lib/api/messages';
import { questionBankApi } from '../../lib/api/questionBank';
import { groupsApi } from '../../lib/api/groups';
import type { BankQuestion, QuestionKind } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { pointsOf } from '../../lib/arabicCount';
import { QUESTION_KIND, optionsOf } from '../../lib/labels';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import { useOptionList } from '../../lib/useOptions';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ConfirmDialog, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import { BankQuestionDialog } from './BankQuestionDialog';

type KindFilter = 'all' | QuestionKind;
const KIND_FILTER: Array<{ value: KindFilter; label: string }> = [{ value: 'all', label: 'كل الأنواع' }, ...optionsOf(QUESTION_KIND)];

/** Screen: the question banks of the courses the teacher teaches (every course for the administration). */
export function QuestionBankPage() {
  const { perspective } = useAuth();
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [course, setCourse] = useState('all');
  const [kind, setKind] = useState<KindFilter>('all');
  const [editing, setEditing] = useState<{ open: boolean; question: BankQuestion | null }>({ open: false, question: null });
  const [removing, setRemoving] = useState<BankQuestion | null>(null);
  // A teacher's courses are those of the groups they teach; the administration has every course.
  const courseList = useOptionList(
    async (signal) => {
      if (perspective === 'admin') return (await getAllPages((after, s) => coursesApi.page({}, after, s), signal)).map((item) => ({ id: item.id, name: item.name, code: item.code }));
      const groups = await getAllPages((after, s) => groupsApi.page({}, after, s), signal);
      const byId = new Map(groups.filter((group) => group.course).map((group) => [group.course!.id, { id: group.course!.id, name: group.course!.name, code: group.course!.code }]));
      return [...byId.values()];
    },
    true,
    `bank-courses-${perspective}`,
  );
  const courseOptions = useMemo(() => (courseList.data ?? []).map((item) => ({ value: String(item.id), label: `${item.name} (${item.code})` })), [courseList.data]);
  const list = useKeyset<BankQuestion>(
    (afterId, signal) => questionBankApi.page({ course_id: course === 'all' ? undefined : Number(course), kind: kind === 'all' ? undefined : kind, search: query || undefined }, afterId, signal),
    `bank-${course}-${kind}-${query}`,
  );
  const filtered = course !== 'all' || kind !== 'all' || query !== '';

  const columns: Column<BankQuestion>[] = [
    {
      key: 'body',
      header: 'السؤال',
      cell: (row) => (
        <span className={page.cellStack}>
          <span className={page.preserved}>{row.body}</span>
          {row.kind !== 'text' ? <span className={page.secondaryLine}>{row.options.map((option) => (option.is_correct ? `✓ ${option.body}` : option.body)).join(' · ')}</span> : null}
        </span>
      ),
    },
    { key: 'kind', header: 'النوع', hideOnMobile: true, cell: (row) => QUESTION_KIND[row.kind] },
    { key: 'points', header: 'الدرجة', cell: (row) => pointsOf(row.points) },
    {
      key: 'course',
      header: 'الدورة',
      hideOnMobile: true,
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.course.name}</span>
          <span className={page.secondaryLine}>{row.created_by.name}</span>
        </span>
      ),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.can_edit ? (
          <RowMenu
            label={`إجراءات السؤال`}
            items={[
              { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: () => setEditing({ open: true, question: row }) },
              { key: 'delete', label: 'حذف', icon: Trash2, tone: 'danger', onSelect: () => setRemoving(row) },
            ]}
          />
        ) : null,
    },
  ];

  return (
    <>
      <PageHeader
        title="بنك الأسئلة"
        description="أسئلة جاهزة لكل دورة، يشاركها أساتذتها ويضيفونها إلى امتحاناتهم."
        breadcrumbs={[{ label: 'بنك الأسئلة' }]}
        actions={<Button icon={Plus} onClick={() => setEditing({ open: true, question: null })}>سؤال جديد</Button>}
      />
      <Panel>
        <div className={page.stack}>
          <FilterBar
            label="تصفية بنك الأسئلة"
            onClear={
              filtered
                ? () => {
                    clear();
                    setCourse('all');
                    setKind('all');
                  }
                : null
            }
          >
            <FilterSlot grow>
              <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث في نص السؤال" aria-label="ابحث في نص السؤال" maxLength={100} />
            </FilterSlot>
            <FilterSlot>
              <Select ariaLabel="الدورة" value={course} options={[{ value: 'all', label: 'كل الدورات' }, ...courseOptions]} onChange={setCourse} />
            </FilterSlot>
            <FilterSlot>
              <Select<KindFilter> ariaLabel="نوع السؤال" value={kind} options={KIND_FILTER} onChange={setKind} />
            </FilterSlot>
          </FilterBar>
          <DataTable
            caption="بنك الأسئلة"
            columns={columns}
            rows={list.items}
            rowKey={(row) => String(row.id)}
            status={list.status}
            errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل بنك الأسئلة" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
            emptyState={<EmptyState icon={Library} title={filtered ? 'لا توجد أسئلة مطابقة.' : 'البنك فارغ بعد.'} description="أضف أسئلة هنا، أو احفظها من محرّر أسئلة أي امتحان." />}
            footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore, countLabel: `${formatCount(list.items.length)} معروض` }}
          />
        </div>
      </Panel>
      <BankQuestionDialog
        open={editing.open}
        question={editing.question}
        courses={courseOptions}
        defaultCourseId={course !== 'all' ? course : courseOptions.length === 1 ? courseOptions[0]!.value : ''}
        onClose={() => setEditing({ open: false, question: null })}
        onSaved={() => {
          setEditing({ open: false, question: null });
          list.reload();
        }}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف سؤال من البنك"
        description={<p>سيُحذف السؤال من بنك الدورة. الامتحانات التي نُسخ إليها لا تتأثر.</p>}
        confirmLabel="احذف السؤال"
        tone="danger"
        successMessage="حُذف السؤال من البنك."
        onConfirm={() => questionBankApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          list.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </>
  );
}
