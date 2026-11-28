import { useMemo, useRef, useState } from 'react';
import { CircleAlert, CircleCheck, CircleDot, Library, ListChecks, PenLine, Pencil, Plus, RotateCw, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { coursesApi } from '../../lib/api/courses';
import { getAllPages } from '../../lib/api/endpoints';
import { describeLoadError } from '../../lib/api/messages';
import { questionBankApi } from '../../lib/api/questionBank';
import { groupsApi } from '../../lib/api/groups';
import type { BankQuestion, QuestionKind } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { useReveal } from '../../lib/motion/useReveal';
import { countOf, NOUNS, pointsOf } from '../../lib/arabicCount';
import { QUESTION_KIND } from '../../lib/labels';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import { useOptionList } from '../../lib/useOptions';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ConfirmDialog, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import { BankQuestionDialog } from './BankQuestionDialog';
import styles from './QuestionBank.module.css';

type KindFilter = 'all' | QuestionKind;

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
  const cardsRef = useRef<HTMLUListElement>(null);
  useReveal(cardsRef, [list.items.length]);

  const kindSegments = [{ value: 'all' as const, label: 'الكل' }, { value: 'single' as const, label: 'إجابة واحدة' }, { value: 'multiple' as const, label: 'عدة إجابات' }, { value: 'text' as const, label: 'مكتوبة' }];
  const quickCourses = (courseList.data ?? []).length > 1 && (courseList.data ?? []).length <= 8;

  return (
    <>
      <PageHeader
        title="بنك الأسئلة"
        description="أسئلة جاهزة لكل دورة، يشاركها مدرّسوها ويضيفونها إلى امتحاناتهم."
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
            {quickCourses ? null : (
              <FilterSlot>
                <Select ariaLabel="الدورة" value={course} options={[{ value: 'all', label: 'كل الدورات' }, ...courseOptions]} onChange={setCourse} />
              </FilterSlot>
            )}
            <SegmentedControl<KindFilter> label="نوع السؤال" value={kind} options={kindSegments} onChange={setKind} size="compact" />
          </FilterBar>
          {quickCourses ? (
            <div className={styles.chips} role="radiogroup" aria-label="الدورة">
              {[{ value: 'all', label: 'كل الدورات' }, ...(courseList.data ?? []).map((item) => ({ value: String(item.id), label: item.name }))].map((chip) => (
                <button key={chip.value} type="button" role="radio" aria-checked={course === chip.value} className={cx(styles.chip, course === chip.value && styles.chipOn)} onClick={() => setCourse(chip.value)}>
                  {chip.label}
                </button>
              ))}
            </div>
          ) : null}
          {list.status === 'error' && list.items.length === 0 ? (
            <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل بنك الأسئلة" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />
          ) : list.status === 'loading' && list.items.length === 0 ? (
            <div className={styles.cards} aria-hidden="true">
              <Skeleton height={180} />
              <Skeleton height={180} />
            </div>
          ) : list.items.length === 0 ? (
            <EmptyState icon={Library} title={filtered ? 'لا توجد أسئلة مطابقة.' : 'البنك فارغ بعد.'} description="أضف أسئلة هنا، أو احفظها من محرّر أسئلة أي امتحان." />
          ) : (
            <>
              <p className={page.muted} aria-live="polite">
                {countOf(list.items.length, NOUNS.question)}
                {list.hasMore ? ' معروضة، وغيرها في الصفحات التالية' : ''}
              </p>
              <ul ref={cardsRef} className={styles.cards} aria-label="أسئلة البنك">
                {list.items.map((question) => (
                  <BankCard
                    key={question.id}
                    question={question}
                    onEdit={() => setEditing({ open: true, question })}
                    onRemove={() => setRemoving(question)}
                  />
                ))}
              </ul>
              {list.hasMore ? (
                <div>
                  <Button variant="secondary" loading={list.loadingMore} onClick={list.loadMore}>
                    عرض المزيد
                  </Button>
                </div>
              ) : null}
            </>
          )}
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

const KIND_ICON = { single: CircleDot, multiple: ListChecks, text: PenLine } as const;

/** One bank question as a card: kind, points and course; the text; the options with the right ones marked in words. */
function BankCard({ question, onEdit, onRemove }: { question: BankQuestion; onEdit: () => void; onRemove: () => void }) {
  const Icon = KIND_ICON[question.kind];
  return (
    <li className={styles.card} data-reveal>
      <div className={styles.cardHead}>
        <span className={styles.kind}>
          <Icon size={16} strokeWidth={1.75} aria-hidden="true" />
          {QUESTION_KIND[question.kind]}
        </span>
        <span className={styles.points}>{pointsOf(question.points)}</span>
        {question.can_edit ? (
          <span className={styles.cardMenu}>
            <RowMenu
              label="إجراءات السؤال"
              items={[
                { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: onEdit },
                { key: 'delete', label: 'حذف', icon: Trash2, tone: 'danger', onSelect: onRemove },
              ]}
            />
          </span>
        ) : null}
      </div>
      <p className={cx(page.preserved, styles.cardBody)}>{question.body}</p>
      {question.kind !== 'text' ? (
        <ul className={styles.cardOptions} aria-label="الخيارات">
          {question.options.map((option, index) => (
            <li key={index} className={cx(styles.cardOption, option.is_correct && styles.cardOptionRight)}>
              {option.is_correct ? <CircleCheck size={16} strokeWidth={1.75} aria-hidden="true" /> : <span className={styles.optionDot} aria-hidden="true" />}
              <span>{option.body}</span>
              {option.is_correct ? <span className={styles.rightWord}>صحيحة</span> : null}
            </li>
          ))}
        </ul>
      ) : (
        <p className={page.muted}>يجيب الطالب كتابةً، ويصحّحه المدرّس.</p>
      )}
      <div className={styles.cardFoot}>
        <span>{question.course.name}</span>
        <span>{question.created_by.name}</span>
      </div>
    </li>
  );
}
