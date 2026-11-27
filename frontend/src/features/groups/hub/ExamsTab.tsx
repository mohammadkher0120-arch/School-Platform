import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { CircleAlert, ClipboardList, FilePen, FileText, History, ListChecks, Megaphone, Pencil, Plus, RotateCw, Trash2, UsersRound } from 'lucide-react';
import { examsApi } from '../../../lib/api/learning';
import { describeLoadError } from '../../../lib/api/messages';
import type { Exam, Group } from '../../../lib/api/types';
import { formatCount, formatDateTime } from '../../../lib/format';
import { EXAM_MODE } from '../../../lib/labels';
import { useResource } from '../../../lib/useKeyset';
import { Button } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { EmptyState, StatusChip, Tag } from '../../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../../components/ui/Records';
import page from '../../../components/layout/Page.module.css';
import { AttemptsDialog } from '../../exams/AttemptsDialog';
import { ExamFormDialog } from '../../exams/ExamFormDialog';
import { ExamPaperDialog } from '../../exams/ExamPaperDialog';
import { QuestionsEditor } from '../../exams/QuestionsEditor';
import { studentExamAction, studentExamState, studentScore } from '../../exams/examStatus';
import { CorrectionHistory } from './CorrectionHistory';
import { MarksSheet } from './MarksSheet';
import { countOf, NOUNS } from '../../../lib/arabicCount';

/**
 * Exams of the group. Offline: the teacher records marks (corrections need a reason). Online: the teacher writes the
 * questions or uploads the exam paper, students take it in the window, the teacher grades the attempts. Results are
 * published by the teacher; a student opens an online exam from here.
 */
export function ExamsTab({ group, runs, isStudent }: { group: Group; runs: boolean; isStudent: boolean }) {
  const navigate = useNavigate();
  const list = useResource((signal) => examsApi.list(group.id, signal), `exams-${group.id}`);
  const [editing, setEditing] = useState<{ open: boolean; exam: Exam | null }>({ open: false, exam: null });
  const [removing, setRemoving] = useState<Exam | null>(null);
  const [marking, setMarking] = useState<Exam | null>(null);
  const [questions, setQuestions] = useState<Exam | null>(null);
  const [paper, setPaper] = useState<Exam | null>(null);
  const [attempts, setAttempts] = useState<Exam | null>(null);
  const [publishing, setPublishing] = useState<Exam | null>(null);
  const [history, setHistory] = useState<Exam | null>(null);
  const historyMarkId = history?.my_mark?.id ?? 0;
  const loadHistory = useMemo(() => (signal: AbortSignal) => examsApi.corrections(historyMarkId, signal), [historyMarkId]);

  const columns: Column<Exam>[] = [
    {
      key: 'title',
      header: 'الامتحان',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.title}</span>
          <span className={page.actionsRow}>
            <Tag>{EXAM_MODE[row.mode]}</Tag>
            {row.mode === 'online' && runs ? (
              <span className={page.secondaryLine}>
                {row.questions_count ? countOf(row.questions_count, NOUNS.question) : 'لا أسئلة بعد'}{row.attachments && row.attachments.length > 0 ? ` · ورقة امتحان (${formatCount(row.attachments.length)})` : ''}
              </span>
            ) : null}
          </span>
        </span>
      ),
    },
    {
      key: 'when',
      header: 'الموعد',
      numeric: true,
      cell: (row) =>
        row.mode === 'online' && row.opens_at && row.closes_at ? (
          <span className={page.cellStack}>
            <bdi dir="ltr">{formatDateTime(row.opens_at)}</bdi>
            <span className={page.secondaryLine}>
              حتى <bdi dir="ltr">{formatDateTime(row.closes_at)}</bdi> · {countOf(row.duration_minutes ?? 0, NOUNS.minute)}
            </span>
          </span>
        ) : (
          <bdi dir="ltr">{row.exam_date}</bdi>
        ),
    },
    ...(isStudent
      ? [
          {
            key: 'state',
            header: 'حالتي',
            cell: (row: Exam) => {
              const state = studentExamState(row);
              return <StatusChip tone={state.tone} label={state.label} />;
            },
          },
          { key: 'mine', header: 'درجتي', numeric: true, cell: (row: Exam) => (studentScore(row) ? <bdi dir="ltr">{studentScore(row)}</bdi> : '—') },
        ]
      : [
          {
            key: 'progress',
            header: 'التقدّم',
            numeric: true,
            cell: (row: Exam) =>
              row.mode === 'online' ? (
                <span className={page.cellStack}>
                  <span>{row.attempts_count ? countOf(row.attempts_count, NOUNS.attempt) : 'لا محاولات بعد'}</span>
                  <span className={page.secondaryLine}>صُحّح {formatCount(row.graded_attempts_count ?? 0)}</span>
                </span>
              ) : (
                <span>{row.marks_count ? `رُصد ${countOf(row.marks_count, NOUNS.mark)}` : 'لم تُرصد درجات بعد'}</span>
              ),
          },
          {
            key: 'state',
            header: 'الحالة',
            cell: (row: Exam) => (
              <span className={page.cellStack}>
                {row.mode === 'online' ? <StatusChip tone={row.is_open ? 'success' : 'neutral'} label={row.is_open ? 'مفتوح الآن' : row.opens_at && new Date(row.opens_at) > new Date() ? 'لم يبدأ' : 'مغلق'} /> : null}
                <StatusChip tone={row.results_published ? 'success' : 'warning'} label={row.results_published ? 'النتائج منشورة' : 'النتائج غير منشورة'} />
              </span>
            ),
          },
        ]),
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <span className={page.actionsRow}>
          {isStudent && studentExamAction(row) ? (
            <Button variant={row.is_open && row.my_attempt?.status !== 'graded' ? 'primary' : 'secondary'} icon={FilePen} onClick={() => navigate(`/exams/${row.id}`)}>
              {studentExamAction(row)}
            </Button>
          ) : null}
          {isStudent && row.my_mark ? (
            <Button variant="ghost" icon={History} onClick={() => setHistory(row)}>
              سجل التصحيح
            </Button>
          ) : null}
          {runs ? (
            <>
              {row.mode === 'online' ? (
                <Button variant="secondary" icon={UsersRound} onClick={() => setAttempts(row)}>
                  المحاولات
                </Button>
              ) : (
                <Button variant="secondary" icon={ListChecks} onClick={() => setMarking(row)}>
                  الدرجات
                </Button>
              )}
              <RowMenu
                label={`إجراءات ${row.title}`}
                items={[
                  ...(row.mode === 'online'
                    ? [
                        { key: 'questions', label: 'الأسئلة', icon: ListChecks, onSelect: () => setQuestions(row) },
                        { key: 'paper', label: 'ورقة الامتحان', icon: FileText, onSelect: () => setPaper(row) },
                      ]
                    : []),
                  { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: () => setEditing({ open: true, exam: row }) },
                  ...(row.results_published ? [] : [{ key: 'publish', label: 'انشر النتائج', icon: Megaphone, onSelect: () => setPublishing(row) }]),
                  { key: 'delete', label: 'حذف', icon: Trash2, tone: 'danger' as const, onSelect: () => setRemoving(row) },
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
          <p className={page.muted}>الإلكتروني يحلّه الطالب في المنصة ضمن وقت محدد، والحضوري ترصد درجاته بعده. لا يرى الطلاب النتائج حتى تنشرها.</p>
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
      <ExamFormDialog
        open={editing.open}
        groupId={group.id}
        exam={editing.exam}
        onClose={() => setEditing({ open: false, exam: null })}
        onSaved={(saved) => {
          setEditing({ open: false, exam: null });
          list.reload();
          if (saved.mode === 'online' && (saved.questions_count ?? 0) === 0 && !editing.exam) setQuestions(saved);
        }}
      />
      <QuestionsEditor exam={questions} courseId={group.course_id} onClose={() => setQuestions(null)} onSaved={list.reload} />
      <ExamPaperDialog exam={paper} onClose={() => setPaper(null)} onChanged={list.reload} />
      <AttemptsDialog exam={attempts} onClose={() => setAttempts(null)} onPublish={(exam) => setPublishing(exam)} onChanged={list.reload} />
      <MarksSheet exam={marking} onClose={() => setMarking(null)} onChanged={list.reload} />
      <ConfirmDialog
        open={publishing !== null}
        title="نشر النتائج"
        description={<p>سيرى طلاب «{publishing?.title}» نتائجهم{publishing?.mode === 'online' ? ' وإجاباتهم الصحيحة' : ''}، ويصل إشعار لكل من له نتيجة. ما تصحّحه بعد النشر يظهر للطالب مباشرة.</p>}
        confirmLabel="انشر النتائج"
        successMessage="نُشرت النتائج وأُبلغ الطلاب."
        onConfirm={async () => {
          const saved = await examsApi.publish(publishing?.id ?? 0);
          setAttempts((current) => (current && current.id === saved.id ? saved : current));
        }}
        onDone={() => {
          setPublishing(null);
          list.reload();
        }}
        onClose={() => setPublishing(null)}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف الامتحان"
        description={<p>سيُحذف «{removing?.title}» مع أسئلته وملفاته. لا يمكن حذف امتحان له درجات أو محاولات.</p>}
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
