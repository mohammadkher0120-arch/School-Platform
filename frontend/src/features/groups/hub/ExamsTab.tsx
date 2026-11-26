import { useMemo, useState } from 'react';
import { CircleAlert, ClipboardList, History, ListChecks, Pencil, Plus, RotateCw, Trash2 } from 'lucide-react';
import { examsApi } from '../../../lib/api/learning';
import { describeLoadError } from '../../../lib/api/messages';
import type { Exam, Group } from '../../../lib/api/types';
import { todayIso } from '../../../lib/format';
import { useResource } from '../../../lib/useKeyset';
import type { FieldSpec } from '../../../components/forms/entityForm';
import { EntityFormDialog } from '../../../components/forms/EntityFormDialog';
import { Button } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { EmptyState, StatusChip } from '../../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../../components/ui/Records';
import page from '../../../components/layout/Page.module.css';
import { CorrectionHistory } from './CorrectionHistory';
import { MarksSheet } from './MarksSheet';

const EXAM_FIELDS: FieldSpec[] = [
  { name: 'title', label: 'عنوان الامتحان', required: true, maxLength: 200, wide: true },
  { name: 'exam_date', label: 'تاريخ الامتحان', kind: 'date', required: true },
  { name: 'max_score', label: 'الدرجة القصوى', kind: 'money', required: true, hint: 'مثل 20 أو 100.' },
];

/** Exams of the group: the teacher records marks and corrects them with a reason; a student reads their own mark. */
export function ExamsTab({ group, runs, isStudent }: { group: Group; runs: boolean; isStudent: boolean }) {
  const list = useResource((signal) => examsApi.list(group.id, signal), `exams-${group.id}`);
  const [editing, setEditing] = useState<{ open: boolean; exam: Exam | null }>({ open: false, exam: null });
  const [removing, setRemoving] = useState<Exam | null>(null);
  const [marking, setMarking] = useState<Exam | null>(null);
  const [history, setHistory] = useState<Exam | null>(null);
  const historyMarkId = history?.my_mark?.id ?? 0;
  const loadHistory = useMemo(() => (signal: AbortSignal) => examsApi.corrections(historyMarkId, signal), [historyMarkId]);

  const columns: Column<Exam>[] = [
    { key: 'title', header: 'الامتحان', cell: (row) => row.title },
    { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => <bdi dir="ltr">{row.exam_date}</bdi> },
    ...(isStudent
      ? [
          {
            key: 'mine',
            header: 'درجتي',
            numeric: true,
            cell: (row: Exam) =>
              !row.my_mark ? (
                <span className={page.muted}>لم تُرصد بعد</span>
              ) : row.my_mark.is_absent ? (
                <StatusChip tone="error" label="غائب" />
              ) : (
                <bdi dir="ltr">{`${row.my_mark.score} / ${row.max_score}`}</bdi>
              ),
          },
        ]
      : [
          { key: 'max', header: 'الدرجة القصوى', numeric: true, cell: (row: Exam) => <bdi dir="ltr">{row.max_score}</bdi> },
          { key: 'count', header: 'المرصود', numeric: true, cell: (row: Exam) => <bdi dir="ltr">{row.marks_count ?? 0}</bdi> },
        ]),
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <span className={page.actionsRow}>
          {isStudent && row.my_mark ? (
            <Button variant="ghost" icon={History} onClick={() => setHistory(row)}>
              سجل التصحيح
            </Button>
          ) : null}
          {runs ? (
            <>
              <Button variant="secondary" icon={ListChecks} onClick={() => setMarking(row)}>
                الدرجات
              </Button>
              <RowMenu
                label={`إجراءات ${row.title}`}
                items={[
                  { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: () => setEditing({ open: true, exam: row }) },
                  { key: 'delete', label: 'حذف', icon: Trash2, tone: 'danger', onSelect: () => setRemoving(row) },
                ]}
              />
            </>
          ) : null}
        </span>
      ),
    },
  ];

  return (
    <div className={page.stack}>
      {runs ? (
        <div className={page.sectionHeader}>
          <p className={page.muted}>تُرصد الدرجة مرة واحدة؛ أي تغيير بعدها تصحيح بسبب يُحفظ في السجل.</p>
          <Button icon={Plus} onClick={() => setEditing({ open: true, exam: null })}>
            امتحان جديد
          </Button>
        </div>
      ) : null}
      <DataTable
        caption="الامتحانات"
        columns={columns}
        rows={list.data ?? []}
        rowKey={(row) => String(row.id)}
        status={list.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الامتحانات" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={ClipboardList} title="لا توجد امتحانات بعد." action={runs ? <Button icon={Plus} onClick={() => setEditing({ open: true, exam: null })}>امتحان جديد</Button> : undefined} />}
      />
      <EntityFormDialog
        open={editing.open}
        title={editing.exam ? 'تعديل الامتحان' : 'امتحان جديد'}
        fields={EXAM_FIELDS}
        record={editing.exam ? { ...editing.exam } : { exam_date: todayIso() }}
        mode={editing.exam ? 'edit' : 'create'}
        size="standard"
        submitLabel={editing.exam ? 'احفظ التغييرات' : 'أضف الامتحان'}
        successMessage={editing.exam ? 'حُفظ الامتحان.' : 'أُضيف الامتحان.'}
        send={(payload) => (editing.exam ? examsApi.update(editing.exam.id, payload) : examsApi.create(group.id, payload))}
        onSaved={() => {
          setEditing({ open: false, exam: null });
          list.reload();
        }}
        onClose={() => setEditing({ open: false, exam: null })}
      />
      <MarksSheet exam={marking} onClose={() => setMarking(null)} onChanged={list.reload} />
      <ConfirmDialog
        open={removing !== null}
        title="حذف الامتحان"
        description={<p>سيُحذف «{removing?.title}». لا يمكن حذف امتحان رُصدت له درجات.</p>}
        confirmLabel="احذف الامتحان"
        tone="danger"
        successMessage="حُذف الامتحان."
        onConfirm={() => examsApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          list.reload();
        }}
        onClose={() => setRemoving(null)}
      />
      <CorrectionHistory
        open={history !== null}
        title={`سجل تصحيح «${history?.title ?? ''}»`}
        load={loadHistory}
        cacheKey={`mark-history-${historyMarkId}`}
        present={(value) => (value === null ? 'غائب' : value)}
        onClose={() => setHistory(null)}
      />
    </div>
  );
}
