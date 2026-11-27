import { useState } from 'react';
import { useParams, useSearchParams } from 'react-router-dom';
import { BookOpen, CircleAlert, FileSpreadsheet, Pencil, RotateCw } from 'lucide-react';
import { useAuth } from '../../../app/auth';
import { groupsApi } from '../../../lib/api/groups';
import { describeError, describeLoadError } from '../../../lib/api/messages';
import { reportsApi } from '../../../lib/api/reports';
import { GROUP_STATUS, weekdayList } from '../../../lib/labels';
import { useResource } from '../../../lib/useKeyset';
import { PageHeader } from '../../../components/layout/PageHeader';
import { Button } from '../../../components/ui/Button';
import { EmptyState, Panel, Skeleton, StatusChip } from '../../../components/ui/Display';
import { DetailList, MetaSeparator, ProfileHeader } from '../../../components/ui/Records';
import { Tabs, type TabItem } from '../../../components/ui/Tabs';
import { useToast } from '../../../components/ui/Toast';
import page from '../../../components/layout/Page.module.css';
import { ChatThread } from '../../messages/ChatThread';
import { GroupFormDialog } from '../GroupFormDialog';
import { useGroupAccess } from './access';
import { AttendanceTab } from './AttendanceTab';
import { EnrollmentsTab } from './EnrollmentsTab';
import { ExamsTab } from './ExamsTab';
import { HomeworkTab } from './HomeworkTab';
import { MaterialsTab } from './MaterialsTab';

type HubTab = 'materials' | 'homework' | 'exams' | 'attendance' | 'chat' | 'students';

/**
 * The group hub: who teaches it, when it meets, and six tabs (lectures, homework, exams, attendance, chat, students),
 * each shown only to whoever may use it.
 */
export function GroupHubPage() {
  const groupId = Number(useParams().groupId);
  const { perspective, can } = useAuth();
  const [params, setParams] = useSearchParams();
  const group = useResource((signal) => groupsApi.show(groupId, signal), `group-${groupId}`);
  const [editing, setEditing] = useState(false);
  const [downloading, setDownloading] = useState<'attendance' | 'grades' | null>(null);
  const toast = useToast();
  const data = group.data;
  const { runs, isStudent } = useGroupAccess(data);
  const listLabel = perspective === 'teacher' ? 'مجموعاتي' : perspective === 'student' ? 'دوراتي' : 'الدورات والمجموعات';

  const tabs: TabItem<HubTab>[] = [
    ...(can('materials.view') ? [{ key: 'materials' as const, label: 'المحاضرات' }] : []),
    ...(can('homework.view') ? [{ key: 'homework' as const, label: 'الوظائف' }] : []),
    ...(can('exams.view') ? [{ key: 'exams' as const, label: 'الامتحانات' }] : []),
    ...(can('attendance.view') ? [{ key: 'attendance' as const, label: 'الحضور' }] : []),
    ...(can('chat.use') && data?.conversation_id ? [{ key: 'chat' as const, label: 'الدردشة' }] : []),
    ...(runs && can('students.view') ? [{ key: 'students' as const, label: 'الطلاب', count: data?.active_enrollments_count ?? null }] : []),
  ];
  const requested = params.get('tab');
  const tab: HubTab = tabs.find((item) => item.key === requested)?.key ?? tabs[0]?.key ?? 'materials';

  if (group.status === 'error') {
    return (
      <>
        <PageHeader title="صفحة المجموعة" breadcrumbs={[{ label: listLabel, to: '/groups' }, { label: 'المجموعة' }]} />
        <Panel>
          <EmptyState tone="error" icon={CircleAlert} title="تعذّر فتح المجموعة" description={describeLoadError(group.error)} action={<Button variant="secondary" icon={RotateCw} onClick={group.reload}>إعادة المحاولة</Button>} />
        </Panel>
      </>
    );
  }

  const download = async (kind: 'attendance' | 'grades') => {
    if (!data) return;
    setDownloading(kind);
    try {
      await (kind === 'attendance' ? reportsApi.attendanceSheet(data.id) : reportsApi.gradesSheet(data.id));
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل التقرير. أعد المحاولة.'));
    } finally {
      setDownloading(null);
    }
  };

  return (
    <>
      <PageHeader
        title={data?.name ?? 'صفحة المجموعة'}
        breadcrumbs={[{ label: listLabel, to: '/groups' }, { label: data?.name ?? 'المجموعة' }]}
        actions={
          data && (runs || can('groups.manage')) ? (
            <div className={page.actionsRow}>
              {runs ? (
                <>
                  <Button variant="secondary" icon={FileSpreadsheet} loading={downloading === 'attendance'} onClick={() => void download('attendance')}>
                    تقرير الحضور
                  </Button>
                  <Button variant="secondary" icon={FileSpreadsheet} loading={downloading === 'grades'} onClick={() => void download('grades')}>
                    تقرير الدرجات
                  </Button>
                </>
              ) : null}
              {can('groups.manage') ? (
                <Button variant="secondary" icon={Pencil} onClick={() => setEditing(true)}>
                  تعديل المجموعة
                </Button>
              ) : null}
            </div>
          ) : undefined
        }
      />
      <div className={page.sections}>
        <Panel>
          {!data ? (
            <div className={page.stack} aria-hidden="true">
              <Skeleton width="40%" height={24} />
              <Skeleton width="80%" />
            </div>
          ) : (
            <div className={page.stack}>
              <ProfileHeader
                icon={BookOpen}
                name={data.course?.name ?? data.name}
                meta={
                  <>
                    <StatusChip tone={GROUP_STATUS[data.status].tone} label={GROUP_STATUS[data.status].label} />
                    <MetaSeparator />
                    <span>{data.teacher?.full_name}</span>
                  </>
                }
              />
              <DetailList
                items={[
                  { label: 'أيام اللقاء', value: weekdayList(data.schedule_days) },
                  { label: 'الوقت', value: <bdi dir="ltr">{`${data.start_time}–${data.end_time}`}</bdi> },
                  { label: 'الفترة', value: <bdi dir="ltr">{`${data.start_date} → ${data.end_date}`}</bdi> },
                  { label: 'القاعة', value: data.room_name },
                  { label: 'الطلاب', value: <bdi dir="ltr">{`${data.active_enrollments_count ?? 0} / ${data.capacity}`}</bdi> },
                ]}
              />
            </div>
          )}
        </Panel>
        {data && tabs.length > 0 ? (
          <Panel>
            <div className={page.stack}>
              <Tabs label="أقسام المجموعة" idPrefix="hub" value={tab} items={tabs} onChange={(next) => setParams({ tab: next }, { replace: true })} />
              <div id="hub-panel" role="tabpanel" aria-labelledby={`hub-tab-${tab}`}>
                {tab === 'materials' ? <MaterialsTab group={data} runs={runs} /> : null}
                {tab === 'homework' ? <HomeworkTab group={data} runs={runs} isStudent={isStudent} /> : null}
                {tab === 'exams' ? <ExamsTab group={data} runs={runs} isStudent={isStudent} /> : null}
                {tab === 'attendance' ? <AttendanceTab group={data} runs={runs} isStudent={isStudent} /> : null}
                {tab === 'chat' && data.conversation_id ? <ChatThread conversationId={data.conversation_id} canModerate={runs || can('chat.moderate')} /> : null}
                {tab === 'students' ? <EnrollmentsTab group={data} onChanged={group.reload} /> : null}
              </div>
            </div>
          </Panel>
        ) : null}
      </div>
      <GroupFormDialog
        open={editing}
        group={data}
        onClose={() => setEditing(false)}
        onSaved={(saved) => {
          setEditing(false);
          group.setData({ ...saved, conversation_id: data?.conversation_id ?? null });
        }}
      />
    </>
  );
}

