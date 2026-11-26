import { useMemo, useState } from 'react';
import { CalendarCheck, CircleAlert, ClipboardCheck, History, Plus, RotateCw } from 'lucide-react';
import { attendanceApi } from '../../../lib/api/learning';
import { describeLoadError } from '../../../lib/api/messages';
import type { Group, GroupSession } from '../../../lib/api/types';
import { todayIso } from '../../../lib/format';
import { ATTENDANCE_STATUS } from '../../../lib/labels';
import { useResource } from '../../../lib/useKeyset';
import type { FieldSpec } from '../../../components/forms/entityForm';
import { EntityFormDialog } from '../../../components/forms/EntityFormDialog';
import { Button } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { EmptyState, StatusChip } from '../../../components/ui/Display';
import page from '../../../components/layout/Page.module.css';
import { AttendanceSheet } from './AttendanceSheet';
import { CorrectionHistory } from './CorrectionHistory';

const SESSION_FIELDS: FieldSpec[] = [
  { name: 'session_date', label: 'تاريخ الجلسة', kind: 'date', required: true, hint: 'ضمن تاريخي بداية المجموعة ونهايتها.' },
  { name: 'topic', label: 'موضوع الجلسة', maxLength: 200 },
];

/** Sessions of the group: the teacher opens one per meeting and takes attendance; a student sees their own record. */
export function AttendanceTab({ group, runs, isStudent }: { group: Group; runs: boolean; isStudent: boolean }) {
  const sessions = useResource((signal) => attendanceApi.sessions(group.id, signal), `sessions-${group.id}`);
  const [creating, setCreating] = useState(false);
  const [open, setOpen] = useState<GroupSession | null>(null);
  const [history, setHistory] = useState<GroupSession | null>(null);
  const recordId = history?.my_record?.id ?? 0;
  const loadHistory = useMemo(() => (signal: AbortSignal) => attendanceApi.corrections(recordId, signal), [recordId]);

  const columns: Column<GroupSession>[] = [
    { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => <bdi dir="ltr">{row.session_date}</bdi> },
    { key: 'topic', header: 'الموضوع', cell: (row) => row.topic ?? '—' },
    isStudent
      ? {
          key: 'mine',
          header: 'حضوري',
          cell: (row) => (row.my_record ? <StatusChip tone={ATTENDANCE_STATUS[row.my_record.status].tone} label={ATTENDANCE_STATUS[row.my_record.status].label} /> : <span className={page.muted}>لم يُسجّل</span>),
        }
      : { key: 'count', header: 'المسجّلون', numeric: true, cell: (row) => <bdi dir="ltr">{row.records_count ?? 0}</bdi> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        runs ? (
          <Button variant="secondary" icon={ClipboardCheck} onClick={() => setOpen(row)}>
            ورقة الحضور
          </Button>
        ) : isStudent && row.my_record ? (
          <Button variant="ghost" icon={History} onClick={() => setHistory(row)}>
            السجل
          </Button>
        ) : null,
    },
  ];

  return (
    <div className={page.stack}>
      {runs ? (
        <div className={page.sectionHeader}>
          <p className={page.muted}>افتح جلسة لكل لقاء ثم سجّل الحضور. يصل إشعار للطالب الغائب.</p>
          <Button icon={Plus} onClick={() => setCreating(true)}>
            جلسة جديدة
          </Button>
        </div>
      ) : null}
      <DataTable
        caption="الجلسات"
        columns={columns}
        rows={sessions.data ?? []}
        rowKey={(row) => String(row.id)}
        status={sessions.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الجلسات" description={describeLoadError(sessions.error)} action={<Button variant="secondary" icon={RotateCw} onClick={sessions.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={CalendarCheck} title="لا توجد جلسات بعد." action={runs ? <Button icon={Plus} onClick={() => setCreating(true)}>جلسة جديدة</Button> : undefined} />}
      />
      <EntityFormDialog
        open={creating}
        title="جلسة جديدة"
        fields={SESSION_FIELDS}
        record={{ session_date: todayIso() }}
        mode="create"
        size="standard"
        columns={1}
        submitLabel="افتح الجلسة"
        successMessage="فُتحت الجلسة."
        send={(payload) => attendanceApi.createSession(group.id, { session_date: String(payload.session_date ?? ''), topic: typeof payload.topic === 'string' ? payload.topic : null })}
        onSaved={(session) => {
          setCreating(false);
          sessions.reload();
          setOpen(session);
        }}
        onClose={() => setCreating(false)}
      />
      <AttendanceSheet session={open} onClose={() => setOpen(null)} onChanged={sessions.reload} />
      <CorrectionHistory
        open={history !== null}
        title={`سجل تصحيح حضور ${history?.session_date ?? ''}`}
        load={loadHistory}
        cacheKey={`attendance-history-${recordId}`}
        present={(value) => (value && value in ATTENDANCE_STATUS ? ATTENDANCE_STATUS[value as keyof typeof ATTENDANCE_STATUS].label : value ?? '')}
        onClose={() => setHistory(null)}
      />
    </div>
  );
}
