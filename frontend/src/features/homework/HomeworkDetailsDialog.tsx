import type { HomeworkAssignment } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { HOMEWORK_STATE } from '../../lib/labels';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { StatusChip } from '../../components/ui/Display';
import { DetailList } from '../../components/ui/Records';
import page from '../../components/layout/Page.module.css';
import { formatScore } from '../../lib/arabicCount';

/** The full homework: what is asked, its files, and for a student their submission, files and published grade. */
export function HomeworkDetailsDialog({ assignment, onClose }: { assignment: HomeworkAssignment | null; onClose: () => void }) {
  const mine = assignment?.my_submission ?? null;
  return (
    <Dialog open={assignment !== null} title={assignment?.title ?? ''} size="complex" onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>إغلاق</Button>}>
      {assignment ? (
        <div className={page.stack}>
          <p className={page.preserved}>{assignment.description}</p>
          <DetailList
            items={[
              { label: 'موعد التسليم', value: <bdi dir="ltr">{formatDateTime(assignment.due_at)}</bdi> },
              { label: 'الدرجة القصوى', value: assignment.max_score ? <bdi dir="ltr">{assignment.max_score}</bdi> : 'بلا درجة' },
              { label: 'التسليم المتأخر', value: assignment.allow_late ? 'مقبول' : 'غير مقبول' },
              ...(assignment.my_state ? [{ label: 'حالتي', value: <StatusChip tone={HOMEWORK_STATE[assignment.my_state].tone} label={HOMEWORK_STATE[assignment.my_state].label} /> }] : []),
            ]}
          />
          <section className={page.stack} aria-labelledby="homework-files">
            <h3 id="homework-files" className={page.sectionTitle}>
              ملفات الوظيفة
            </h3>
            <AttachmentList label="ملفات الوظيفة" files={assignment.attachments ?? []} emptyText="لا توجد ملفات مرفقة." />
          </section>
          {mine ? (
            <section className={page.stack} aria-labelledby="homework-mine">
              <h3 id="homework-mine" className={page.sectionTitle}>
                حلّي
              </h3>
              {mine.body ? <p className={page.preserved}>{mine.body}</p> : null}
              <AttachmentList label="ملفات حلّي" files={mine.attachments ?? []} />
              <p className={page.muted}>
                سُلّم في <bdi dir="ltr">{formatDateTime(mine.submitted_at)}</bdi>
                {mine.is_late ? ' (متأخراً)' : ''}
              </p>
              {assignment.my_state === 'graded' ? (
                <DetailList
                  items={[
                    { label: 'الدرجة', value: mine.score !== null ? <bdi dir="ltr">{formatScore(mine.score, assignment.max_score)}</bdi> : null },
                    ...(mine.feedback ? [{ label: 'ملاحظات المدرّس', value: mine.feedback }] : []),
                  ]}
                />
              ) : (
                <p className={page.muted}>تظهر الدرجة هنا عندما ينشر المدرّس النتائج.</p>
              )}
            </section>
          ) : null}
        </div>
      ) : null}
    </Dialog>
  );
}
