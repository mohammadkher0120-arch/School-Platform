import { useState } from 'react';
import { CircleAlert, ClipboardList, Download, FileCheck2, Pencil, Plus, RotateCw, Send, Trash2 } from 'lucide-react';
import { homeworkApi } from '../../../lib/api/learning';
import { describeError, describeLoadError } from '../../../lib/api/messages';
import type { Group, HomeworkAssignment } from '../../../lib/api/types';
import { formatDateTime } from '../../../lib/format';
import { HOMEWORK_STATE } from '../../../lib/labels';
import { useResource } from '../../../lib/useKeyset';
import { Button, IconButton } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { EmptyState, StatusChip } from '../../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../../components/ui/Records';
import { useToast } from '../../../components/ui/Toast';
import page from '../../../components/layout/Page.module.css';
import { HomeworkFormDialog } from '../../homework/HomeworkFormDialog';
import { SubmissionsDialog } from '../../homework/SubmissionsDialog';
import { SubmitHomeworkDialog } from '../../homework/SubmitHomeworkDialog';

/** Homework of the group: the teacher publishes and grades; a student hands in work and reads the grade. */
export function HomeworkTab({ group, runs, isStudent }: { group: Group; runs: boolean; isStudent: boolean }) {
  const toast = useToast();
  const list = useResource((signal) => homeworkApi.list(group.id, signal), `homework-${group.id}`);
  const [editing, setEditing] = useState<{ open: boolean; assignment: HomeworkAssignment | null }>({ open: false, assignment: null });
  const [removing, setRemoving] = useState<HomeworkAssignment | null>(null);
  const [reviewing, setReviewing] = useState<HomeworkAssignment | null>(null);
  const [submitting, setSubmitting] = useState<HomeworkAssignment | null>(null);

  const downloadAttachment = async (assignment: HomeworkAssignment) => {
    if (!assignment.download_path) return;
    try {
      await homeworkApi.download(assignment.download_path);
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل المرفق. أعد المحاولة.'));
    }
  };

  const columns: Column<HomeworkAssignment>[] = [
    {
      key: 'title',
      header: 'الوظيفة',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.title}</span>
          <span className={page.secondaryLine}>{row.description}</span>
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
              row.my_submission?.graded_at ? (
                <span className={page.cellStack}>
                  <bdi dir="ltr">{row.my_submission.score !== null ? (row.max_score ? `${row.my_submission.score} / ${row.max_score}` : row.my_submission.score) : '—'}</bdi>
                  {row.my_submission.feedback ? <span className={page.secondaryLine}>{row.my_submission.feedback}</span> : null}
                </span>
              ) : row.max_score ? (
                <bdi dir="ltr" className={page.secondaryLine}>من {row.max_score}</bdi>
              ) : (
                '—'
              ),
          },
        ]
      : [
          { key: 'max', header: 'الدرجة القصوى', numeric: true, hideOnMobile: true, cell: (row: HomeworkAssignment) => (row.max_score ? <bdi dir="ltr">{row.max_score}</bdi> : '—') },
          { key: 'count', header: 'الحلول', numeric: true, cell: (row: HomeworkAssignment) => <bdi dir="ltr">{row.submissions_count ?? 0}</bdi> },
          { key: 'open', header: 'التسليم', cell: (row: HomeworkAssignment) => <StatusChip tone={row.is_open ? 'success' : 'neutral'} label={row.is_open ? 'مفتوح' : 'مغلق'} /> },
        ]),
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <span className={page.actionsRow}>
          {row.download_path ? <IconButton icon={Download} label={`تنزيل مرفق ${row.title}`} onClick={() => void downloadAttachment(row)} /> : null}
          {isStudent && row.is_open && row.my_state !== 'graded' ? (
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
                  { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: () => setEditing({ open: true, assignment: row }) },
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
          <p className={page.muted}>يصل إشعار للطلاب عند نشر الوظيفة وعند تصحيح حلولهم.</p>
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
      <SubmissionsDialog assignment={reviewing} onClose={() => setReviewing(null)} onGraded={list.reload} />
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
        open={removing !== null}
        title="حذف الوظيفة"
        description={<p>ستُحذف «{removing?.title}». لا يمكن حذف وظيفة سلّم أحد حلاً لها.</p>}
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
