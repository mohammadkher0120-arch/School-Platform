import { useState } from 'react';
import { CircleAlert, ClipboardList, FileCheck2, Megaphone, Paperclip, Pencil, Plus, RotateCw, Send, Trash2 } from 'lucide-react';
import { homeworkApi } from '../../../lib/api/learning';
import { describeLoadError } from '../../../lib/api/messages';
import type { Group, HomeworkAssignment } from '../../../lib/api/types';
import { formatCount, formatDateTime } from '../../../lib/format';
import { HOMEWORK_STATE } from '../../../lib/labels';
import { useResource } from '../../../lib/useKeyset';
import { Button } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { EmptyState, StatusChip } from '../../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../../components/ui/Records';
import page from '../../../components/layout/Page.module.css';
import { HomeworkDetailsDialog } from '../../homework/HomeworkDetailsDialog';
import { HomeworkFormDialog } from '../../homework/HomeworkFormDialog';
import { SubmissionsDialog } from '../../homework/SubmissionsDialog';
import { SubmitHomeworkDialog } from '../../homework/SubmitHomeworkDialog';
import { countOf, NOUNS, formatScore } from '../../../lib/arabicCount';

/** Homework of the group: the teacher sets it, grades and publishes the results; a student hands in work and reads the grade. */
export function HomeworkTab({ group, runs, isStudent }: { group: Group; runs: boolean; isStudent: boolean }) {
  const list = useResource((signal) => homeworkApi.list(group.id, signal), `homework-${group.id}`);
  const [editing, setEditing] = useState<{ open: boolean; assignment: HomeworkAssignment | null }>({ open: false, assignment: null });
  const [removing, setRemoving] = useState<HomeworkAssignment | null>(null);
  const [reviewing, setReviewing] = useState<HomeworkAssignment | null>(null);
  const [submitting, setSubmitting] = useState<HomeworkAssignment | null>(null);
  const [details, setDetails] = useState<HomeworkAssignment | null>(null);
  const [publishing, setPublishing] = useState<HomeworkAssignment | null>(null);

  const columns: Column<HomeworkAssignment>[] = [
    {
      key: 'title',
      header: 'الوظيفة',
      cell: (row) => (
        <span className={page.cellStack}>
          <button type="button" className={page.linkButton} onClick={() => setDetails(row)}>
            {row.title}
          </button>
          {row.attachments && row.attachments.length > 0 ? (
            <span className={page.secondaryLine}>
              <Paperclip size={14} strokeWidth={1.75} aria-hidden="true" /> {countOf(row.attachments.length, NOUNS.file)}
            </span>
          ) : null}
        </span>
      ),
    },
    {
      key: 'due',
      header: 'موعد التسليم',
      numeric: true,
      cell: (row) => (
        <span className={page.cellStack}>
          <bdi dir="ltr">{formatDateTime(row.due_at)}</bdi>
          {row.allow_late ? <span className={page.secondaryLine}>يقبل التأخير</span> : null}
        </span>
      ),
    },
    ...(isStudent
      ? [
          {
            key: 'mine',
            header: 'حالتي',
            cell: (row: HomeworkAssignment) => (row.my_state ? <StatusChip tone={HOMEWORK_STATE[row.my_state].tone} label={HOMEWORK_STATE[row.my_state].label} /> : null),
          },
          {
            key: 'grade',
            header: 'الدرجة',
            numeric: true,
            cell: (row: HomeworkAssignment) =>
              row.my_state === 'graded' && row.my_submission ? (
                <span className={page.cellStack}>
                  <bdi dir="ltr">{row.my_submission.score !== null ? formatScore(row.my_submission.score, row.max_score) : '—'}</bdi>
                  {row.my_submission.feedback ? <span className={page.secondaryLine}>{row.my_submission.feedback}</span> : null}
                </span>
              ) : row.my_submission ? (
                <span className={page.secondaryLine}>{row.my_submission.is_locked ? 'صُحّح — بانتظار نشر النتيجة' : 'بانتظار التصحيح'}</span>
              ) : row.max_score ? (
                <bdi dir="ltr" className={page.secondaryLine}>من {row.max_score}</bdi>
              ) : (
                '—'
              ),
          },
        ]
      : [
          {
            key: 'count',
            header: 'الحلول',
            numeric: true,
            cell: (row: HomeworkAssignment) => (
              <span className={page.cellStack}>
                <bdi dir="ltr">{formatCount(row.submissions_count ?? 0)}</bdi>
                <span className={page.secondaryLine}>صُحّح {formatCount(row.graded_count ?? 0)}</span>
              </span>
            ),
          },
          { key: 'open', header: 'التسليم', hideOnMobile: true, cell: (row: HomeworkAssignment) => <StatusChip tone={row.is_open ? 'success' : 'neutral'} label={row.is_open ? 'مفتوح' : 'مغلق'} /> },
          {
            key: 'results',
            header: 'النتائج',
            cell: (row: HomeworkAssignment) => <StatusChip tone={row.results_published ? 'success' : 'warning'} label={row.results_published ? 'منشورة' : 'غير منشورة'} />,
          },
        ]),
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <span className={page.actionsRow}>
          {isStudent && row.is_open && !row.my_submission?.is_locked ? (
            <Button variant="secondary" icon={Send} onClick={() => setSubmitting(row)}>
              {row.my_submission ? 'عدّل الحل' : 'سلّم الحل'}
            </Button>
          ) : null}
          {runs ? (
            <>
              <Button variant="secondary" icon={FileCheck2} onClick={() => setReviewing(row)}>
                الحلول
              </Button>
              <RowMenu
                label={`إجراءات ${row.title}`}
                items={[
                  ...(row.results_published ? [] : [{ key: 'publish', label: 'انشر النتائج', icon: Megaphone, onSelect: () => setPublishing(row) }]),
                  { key: 'edit', label: 'تعديل وملفات', icon: Pencil, onSelect: () => setEditing({ open: true, assignment: row }) },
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
          <p className={page.muted}>يصل إشعار للطلاب عند نشر الوظيفة، ولك عند كل تسليم. تبقى الدرجات مخفية حتى تنشر النتائج.</p>
          <Button icon={Plus} onClick={() => setEditing({ open: true, assignment: null })}>
            وظيفة جديدة
          </Button>
        </div>
      ) : null}
      <DataTable
        caption="الوظائف"
        columns={columns}
        rows={list.data ?? []}
        rowKey={(row) => String(row.id)}
        status={list.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الوظائف" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={ClipboardList} title="لا توجد وظائف بعد." action={runs ? <Button icon={Plus} onClick={() => setEditing({ open: true, assignment: null })}>وظيفة جديدة</Button> : undefined} />}
      />
      <HomeworkFormDialog
        open={editing.open}
        groupId={group.id}
        assignment={editing.assignment}
        onClose={() => setEditing({ open: false, assignment: null })}
        onSaved={() => {
          setEditing({ open: false, assignment: null });
          list.reload();
        }}
      />
      <HomeworkDetailsDialog assignment={details} onClose={() => setDetails(null)} />
      <SubmissionsDialog
        assignment={reviewing}
        onClose={() => setReviewing(null)}
        onChanged={(saved) => {
          if (saved) setReviewing((current) => (current && current.id === saved.id ? { ...current, ...saved } : current));
          list.reload();
        }}
      />
      <SubmitHomeworkDialog
        open={submitting !== null}
        assignment={submitting}
        onClose={() => setSubmitting(null)}
        onSaved={() => {
          setSubmitting(null);
          list.reload();
        }}
      />
      <ConfirmDialog
        open={publishing !== null}
        title="نشر النتائج"
        description={<p>سيرى طلاب «{publishing?.title}» درجاتهم وملاحظاتك، ويصل إشعار لكل من صُحّح حلّه. ما تصحّحه بعد النشر يظهر للطالب مباشرة.</p>}
        confirmLabel="انشر النتائج"
        successMessage="نُشرت النتائج وأُبلغ الطلاب."
        onConfirm={() => homeworkApi.publish(publishing?.id ?? 0)}
        onDone={() => {
          setPublishing(null);
          list.reload();
        }}
        onClose={() => setPublishing(null)}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف الوظيفة"
        description={<p>ستُحذف «{removing?.title}» وملفاتها. لا يمكن حذف وظيفة سلّم أحد حلاً لها.</p>}
        confirmLabel="احذف الوظيفة"
        tone="danger"
        successMessage="حُذفت الوظيفة."
        onConfirm={() => homeworkApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          list.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </div>
  );
}
