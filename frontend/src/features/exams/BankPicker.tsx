import { useState } from 'react';
import { CircleAlert, Library, RotateCw } from 'lucide-react';
import { describeLoadError } from '../../lib/api/messages';
import { questionBankApi } from '../../lib/api/questionBank';
import type { BankQuestion, QuestionKind } from '../../lib/api/types';
import { countOf, NOUNS, pointsOf } from '../../lib/arabicCount';
import { QUESTION_KIND, optionsOf } from '../../lib/labels';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Dialog } from '../../components/ui/Dialog';
import { EmptyState, Skeleton } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { FilterBar, FilterSlot } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';
import styles from './Exams.module.css';

type KindFilter = 'all' | QuestionKind;
const KIND_FILTER: Array<{ value: KindFilter; label: string }> = [{ value: 'all', label: 'كل الأنواع' }, ...optionsOf(QUESTION_KIND)];

interface BankPickerProps {
  open: boolean;
  courseId: number;
  onClose: () => void;
  onPick: (questions: BankQuestion[]) => void;
}

/** Choose questions of the course's bank to copy into the exam. */
export function BankPicker({ open, courseId, onClose, onPick }: BankPickerProps) {
  return (
    <Dialog open={open} title="بنك أسئلة الدورة" description="تُنسخ الأسئلة المختارة إلى الامتحان؛ تعديلها بعدها لا يغيّر البنك." size="wide" onClose={onClose}>
      {open ? <PickerBody courseId={courseId} onClose={onClose} onPick={onPick} /> : null}
    </Dialog>
  );
}

function PickerBody({ courseId, onClose, onPick }: { courseId: number; onClose: () => void; onPick: (questions: BankQuestion[]) => void }) {
  const { search, setSearch, query } = useDebouncedSearch();
  const [kind, setKind] = useState<KindFilter>('all');
  const [chosen, setChosen] = useState<Map<number, BankQuestion>>(new Map());
  const list = useKeyset<BankQuestion>(
    (afterId, signal) => questionBankApi.page({ course_id: courseId, kind: kind === 'all' ? undefined : kind, search: query || undefined }, afterId, signal),
    `bank-picker-${courseId}-${kind}-${query}`,
  );

  const toggle = (question: BankQuestion, on: boolean) =>
    setChosen((current) => {
      const next = new Map(current);
      if (on) next.set(question.id, question);
      else next.delete(question.id);
      return next;
    });

  return (
    <div className={page.stack}>
      <FilterBar label="تصفية بنك الأسئلة">
        <FilterSlot grow>
          <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث في نص السؤال" aria-label="ابحث في نص السؤال" maxLength={100} />
        </FilterSlot>
        <FilterSlot>
          <Select<KindFilter> ariaLabel="نوع السؤال" value={kind} options={KIND_FILTER} onChange={setKind} />
        </FilterSlot>
      </FilterBar>
      {list.status === 'error' ? (
        <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل البنك" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />
      ) : list.status === 'loading' ? (
        <div className={page.stack} aria-hidden="true">
          <Skeleton width="80%" height={40} />
          <Skeleton width="70%" height={40} />
        </div>
      ) : list.items.length === 0 ? (
        <EmptyState icon={Library} title="لا توجد أسئلة مطابقة في بنك هذه الدورة." description="احفظ أسئلة من محرّر الامتحان أو من صفحة بنك الأسئلة." />
      ) : (
        <ul className={styles.questions}>
          {list.items.map((question) => (
            <li key={question.id} className={styles.questionCard}>
              <Checkbox label={question.body} checked={chosen.has(question.id)} onChange={(event) => toggle(question, event.target.checked)} />
              <span className={page.secondaryLine}>
                {QUESTION_KIND[question.kind]} · {pointsOf(question.points)} · {question.created_by.name}
              </span>
            </li>
          ))}
        </ul>
      )}
      {list.hasMore ? (
        <div>
          <Button variant="ghost" loading={list.loadingMore} onClick={list.loadMore}>
            حمّل المزيد
          </Button>
        </div>
      ) : null}
      <div className={page.actionsRow}>
        <Button variant="secondary" onClick={onClose}>
          إلغاء
        </Button>
        <Button icon={Library} disabled={chosen.size === 0} onClick={() => onPick([...chosen.values()])}>
          {chosen.size === 0 ? 'اختر أسئلة' : `أضف المختار (${countOf(chosen.size, NOUNS.question)})`}
        </Button>
      </div>
    </div>
  );
}
