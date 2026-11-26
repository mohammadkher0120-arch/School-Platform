import { useEffect, useMemo, useState } from 'react';
import { CheckCheck, CircleAlert, History, Pencil, RotateCw, Save, UsersRound } from 'lucide-react';
import { attendanceApi } from '../../../lib/api/learning';
import { describeLoadError } from '../../../lib/api/messages';
import type { AttendanceRecord, AttendanceStatus, GroupSession, SessionRosterLine } from '../../../lib/api/types';
import { ATTENDANCE_STATUS } from '../../../lib/labels';
import { useResource } from '../../../lib/useKeyset';
import { useSubmission } from '../../../components/forms/useSubmission';
import { Button } from '../../../components/ui/Button';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { Dialog } from '../../../components/ui/Dialog';
import { Alert, EmptyState, StatusChip } from '../../../components/ui/Display';
import { FormField } from '../../../components/ui/FormField';
import { Textarea } from '../../../components/ui/Input';
import { SegmentedControl, type Segment } from '../../../components/ui/SegmentedControl';
import { useToast } from '../../../components/ui/Toast';
import page from '../../../components/layout/Page.module.css';
import { CorrectionHistory } from './CorrectionHistory';

const STATUS_SEGMENTS: ReadonlyArray<Segment<AttendanceStatus>> = (Object.keys(ATTENDANCE_STATUS) as AttendanceStatus[]).map((value) => ({
  value,
  label: ATTENDANCE_STATUS[value].label,
  tone: ATTENDANCE_STATUS[value].tone,
}));

/**
 * The attendance sheet of one session: a status per student not yet recorded, saved together; recorded statuses
 * are changed only through a correction with a reason.
 */
export function AttendanceSheet({ session, onClose, onChanged }: { session: GroupSession | null; onClose: () => void; onChanged: () => void }) {
  return (
    <Dialog open={session !== null} title={`حضور جلسة ${session?.session_date ?? ''}`} description={session?.topic ?? undefined} size="wide" onClose={onClose}>
      {session ? <SheetBody session={session} onChanged={onChanged} /> : null}
    </Dialog>
  );
}

function SheetBody({ session, onChanged }: { session: GroupSession; onChanged: () => void }) {
  const toast = useToast();
  const detail = useResource((signal) => attendanceApi.session(session.id, signal), `session-${session.id}`);
  const [choices, setChoices] = useState<Record<number, AttendanceStatus>>({});
  const [correcting, setCorrecting] = useState<SessionRosterLine | null>(null);
  const [history, setHistory] = useState<AttendanceRecord | null>(null);
  const submission = useSubmission();
  const historyId = history?.id ?? 0;
  const loadHistory = useMemo(() => (signal: AbortSignal) => attendanceApi.corrections(historyId, signal), [historyId]);
  const roster = detail.data?.roster ?? [];
  const unrecorded = roster.filter((line) => line.record === null);

  const save = async () => {
    const records = unrecorded.flatMap((line) => (choices[line.student.id] ? [{ student_id: line.student.id, status: choices[line.student.id]! }] : []));
    if (records.length === 0) {
      submission.setFormError('اختر حالة طالب واحد على الأقل.');
      return;
    }
    const saved = await submission.run(() => attendanceApi.record(session.id, records));
    if (saved) {
      detail.setData(saved);
      setChoices({});
      toast.show('success', 'حُفظ الحضور.');
      onChanged();
    }
  };

  const columns: Column<SessionRosterLine>[] = [
    {
      key: 'student',
      header: 'الطالب',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.student.full_name}</span>
          <bdi dir="ltr" className={page.secondaryLine}>{row.student.student_number}</bdi>
        </span>
      ),
    },
    {
      key: 'status',
      header: 'الحالة',
      cell: (row) =>
        row.record ? (
          <StatusChip tone={ATTENDANCE_STATUS[row.record.status].tone} label={ATTENDANCE_STATUS[row.record.status].label} />
        ) : (
          <SegmentedControl
            label={`حالة ${row.student.full_name}`}
            size="compact"
            value={choices[row.student.id] ?? null}
            options={STATUS_SEGMENTS}
            onChange={(status) => setChoices((current) => ({ ...current, [row.student.id]: status }))}
          />
        ),
    },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.record ? (
          <span className={page.actionsRow}>
            <Button variant="secondary" icon={Pencil} onClick={() => setCorrecting(row)}>
              تصحيح
            </Button>
            <Button variant="ghost" icon={History} onClick={() => setHistory(row.record)}>
              السجل
            </Button>
          </span>
        ) : null,
    },
  ];

  if (detail.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل ورقة الحضور" description={describeLoadError(detail.error)} action={<Button variant="secondary" icon={RotateCw} onClick={detail.reload}>إعادة المحاولة</Button>} />;
  }

  return (
    <div className={page.stack}>
      {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
      {unrecorded.length > 0 ? (
        <div className={page.actionsRow}>
          <Button variant="secondary" icon={CheckCheck} onClick={() => setChoices(Object.fromEntries(unrecorded.map((line) => [line.student.id, 'present' as const])))}>
            الكل حاضر
          </Button>
        </div>
      ) : null}
      <DataTable
        caption="ورقة الحضور"
        columns={columns}
        rows={roster}
        rowKey={(row) => String(row.student.id)}
        status={detail.status}
        skeletonRows={5}
        emptyState={<EmptyState icon={UsersRound} title="لا يوجد طلاب في المجموعة." />}
      />
      {unrecorded.length > 0 ? (
        <div className={page.actionsRow}>
          <Button icon={Save} loading={submission.saving} onClick={() => void save()}>
            احفظ الحضور
          </Button>
        </div>
      ) : null}
      <CorrectAttendanceDialog
        line={correcting}
        onClose={() => setCorrecting(null)}
        onSaved={(record) => {
          detail.setData(detail.data ? { ...detail.data, roster: detail.data.roster.map((line) => (line.record?.id === record.id ? { ...line, record } : line)) } : null);
          setCorrecting(null);
          onChanged();
        }}
      />
      <CorrectionHistory
        open={history !== null}
        title="سجل تصحيح الحضور"
        load={loadHistory}
        cacheKey={`attendance-history-${historyId}`}
        present={(value) => (value && value in ATTENDANCE_STATUS ? ATTENDANCE_STATUS[value as AttendanceStatus].label : value ?? '')}
        onClose={() => setHistory(null)}
      />
    </div>
  );
}

function CorrectAttendanceDialog({ line, onClose, onSaved }: { line: SessionRosterLine | null; onClose: () => void; onSaved: (record: AttendanceRecord) => void }) {
  const toast = useToast();
  const submission = useSubmission(['status', 'reason']);
  const [status, setStatus] = useState<AttendanceStatus | null>(null);
  const [reason, setReason] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = submission;

  useEffect(() => {
    if (!line?.record) return;
    setStatus(line.record.status);
    setReason('');
    setErrors({});
    reset();
  }, [line, reset]);

  const submit = async () => {
    if (!line?.record || !status) return;
    const problems: Record<string, string> = {};
    if (status === line.record.status) problems.status = 'اختر حالة مختلفة عن المسجلة.';
    if (reason.trim().length < 3) problems.reason = 'اذكر سبب التصحيح.';
    setErrors(problems);
    if (Object.keys(problems).length > 0) return;
    const saved = await submission.run(() => attendanceApi.correct(line.record!.id, { status, reason: reason.trim() }));
    if (saved) {
      toast.show('success', 'صُحّح الحضور وحُفظ السبب في السجل.');
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={line !== null}
      title={`تصحيح حضور ${line?.student.full_name ?? ''}`}
      busy={submission.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={submission.saving}>
            إلغاء
          </Button>
          <Button loading={submission.saving} onClick={() => void submit()}>
            احفظ التصحيح
          </Button>
        </>
      }
    >
      <div className={page.stack}>
        {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
        <FormField label="الحالة الصحيحة" required error={errors.status ?? submission.fieldErrors.status}>
          {() => <SegmentedControl label="الحالة الصحيحة" value={status} options={STATUS_SEGMENTS} onChange={setStatus} />}
        </FormField>
        <FormField label="سبب التصحيح" required error={errors.reason ?? submission.fieldErrors.reason}>
          {(control) => <Textarea {...control} rows={3} maxLength={1000} value={reason} onChange={(event) => setReason(event.target.value)} />}
        </FormField>
      </div>
    </Dialog>
  );
}
