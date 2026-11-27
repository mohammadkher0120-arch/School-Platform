import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import {
  Banknote,
  Bell,
  BookOpen,
  CalendarClock,
  ChevronLeft,
  ClipboardCheck,
  ClipboardList,
  FilePen,
  GraduationCap,
  Layers,
  ReceiptText,
  RotateCw,
  TriangleAlert,
  UserCheck,
  UsersRound,
  Wallet,
  type LucideIcon,
} from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { dashboardApi } from '../../lib/api/dashboard';
import { describeLoadError } from '../../lib/api/messages';
import type { Dashboard, MeetingToday } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { formatCount, formatMoney } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { Alert, EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { describeBalance } from '../finance/money';
import { LatestAnnouncements } from '../announcements/LatestAnnouncements';
import styles from './OverviewPage.module.css';

interface MetricProps {
  icon: LucideIcon;
  label: string;
  /** Undefined while loading. */
  value: ReactNode | undefined;
  to?: string;
}

function Metric({ icon: Icon, label, value, to }: MetricProps) {
  const content = (
    <>
      <Icon size={24} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
      <span className={styles.linkText}>
        <span className={styles.linkLabel}>{label}</span>
        {value === undefined ? <Skeleton width={64} height={24} /> : <span className={styles.value}>{value}</span>}
      </span>
      {to ? <ChevronLeft size={20} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} /> : null}
    </>
  );
  return (
    <li>
      {to ? (
        <Link to={to} className={styles.link}>
          {content}
        </Link>
      ) : (
        <div className={cx(styles.link, styles.static)}>{content}</div>
      )}
    </li>
  );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
  return (
    <section className={styles.section} aria-label={title}>
      <h2 className={styles.sectionTitle}>{title}</h2>
      <ul className={styles.links}>{children}</ul>
    </section>
  );
}

function Meetings({ meetings }: { meetings: MeetingToday[] | undefined }) {
  return (
    <section className={styles.section} aria-label="مجموعات اليوم">
      <h2 className={styles.sectionTitle}>مجموعات اليوم</h2>
      {meetings === undefined ? (
        <Skeleton width="60%" height={20} />
      ) : meetings.length === 0 ? (
        <EmptyState icon={CalendarClock} title="لا توجد مجموعات تجتمع اليوم." />
      ) : (
        <ul className={styles.meetings}>
          {meetings.map((meeting) => (
            <li key={meeting.id}>
              <Link to={`/groups/${meeting.id}`} className={styles.meeting}>
                <bdi dir="ltr" className={styles.time}>
                  {meeting.start_time}–{meeting.end_time}
                </bdi>
                <span className={styles.linkText}>
                  <span>{meeting.name}</span>
                  <span className={styles.linkLabel}>
                    {meeting.course_name}
                    {meeting.room_name ? ` · ${meeting.room_name}` : ''}
                  </span>
                </span>
                <ChevronLeft size={20} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

/** The landing screen: the figures of GET /api/dashboard for the signed-in perspective, each leading to its screen. */
export function OverviewPage() {
  const { user, perspective } = useAuth();
  const { currency } = useShellData();
  const dashboard = useResource((signal) => dashboardApi.get(signal), 'dashboard');
  const data: Dashboard | null = dashboard.data;
  const count = (value: number | undefined) => (value === undefined ? undefined : formatCount(value));
  const money = (value: string | undefined) => (value === undefined ? undefined : <bdi dir="ltr">{formatMoney(value, currency)}</bdi>);
  const admin = data?.perspective === 'institute_admin' ? data.metrics : undefined;
  const teacher = data?.perspective === 'teacher' ? data.metrics : undefined;
  const student = data?.perspective === 'student' ? data.metrics : undefined;
  const unread = count(data?.metrics.unread_notifications);
  const notifications = <Metric icon={Bell} label="إشعارات غير مقروءة" value={unread} to="/notifications" />;

  return (
    <>
      <PageHeader title="لوحة المتابعة" breadcrumbs={[{ label: 'لوحة المتابعة' }]} />
      <Panel titleId="overview-greeting" labelledBy="overview-greeting">
        <div className={styles.body}>
          <p id="overview-greeting" className={styles.greeting}>
            مرحباً، {user?.name}
          </p>
          {dashboard.status === 'error' ? (
            <Alert tone="error" action={<Button variant="secondary" icon={RotateCw} onClick={dashboard.reload}>إعادة المحاولة</Button>}>
              {describeLoadError(dashboard.error)}
            </Alert>
          ) : perspective === 'admin' ? (
            <>
              <Section title="المعهد اليوم">
                <Metric icon={GraduationCap} label="الطلاب النشطون" value={count(admin?.active_students)} to="/students" />
                <Metric icon={UserCheck} label="الأساتذة النشطون" value={count(admin?.active_teachers)} to="/teachers" />
                <Metric icon={BookOpen} label="الدورات الفعّالة" value={count(admin?.active_courses)} to="/groups?tab=courses" />
                <Metric icon={Layers} label="المجموعات الجارية" value={count(admin?.running_groups)} to="/groups" />
                <Metric icon={UsersRound} label="التسجيلات النشطة" value={count(admin?.active_enrollments)} />
                <Metric icon={CalendarClock} label="مجموعات تجتمع اليوم" value={count(admin?.groups_meeting_today)} />
              </Section>
              <Section title="المالية">
                <Metric icon={ReceiptText} label="إجمالي المفوتر" value={money(admin?.finance.invoiced)} to="/finance" />
                <Metric icon={Wallet} label="المحصّل" value={money(admin?.finance.collected)} to="/finance?tab=payments" />
                <Metric icon={Banknote} label="المستحق على الطلاب" value={money(admin?.finance.outstanding)} to="/finance" />
                <Metric icon={TriangleAlert} label="فواتير متأخرة" value={count(admin?.finance.overdue_invoices)} to="/finance" />
              </Section>
              <Section title="التنبيهات">{notifications}</Section>
            </>
          ) : perspective === 'teacher' ? (
            <>
              <Section title="عملي">
                <Metric icon={Layers} label="مجموعاتي الجارية" value={count(teacher?.running_groups)} to="/groups" />
                <Metric icon={GraduationCap} label="طلابي النشطون" value={count(teacher?.active_students)} to="/students" />
                <Metric icon={ClipboardCheck} label="حلول وظائف بانتظار التصحيح" value={count(teacher?.submissions_to_grade)} to="/homework" />
                <Metric icon={FilePen} label="امتحانات بانتظار التصحيح" value={count(teacher?.attempts_to_grade)} to="/exams" />
                {notifications}
              </Section>
              <Meetings meetings={dashboard.data ? (teacher?.groups_meeting_today ?? []) : undefined} />
            </>
          ) : perspective === 'student' ? (
            <>
              <Section title="دراستي">
                <Metric icon={Layers} label="دوراتي الحالية" value={count(student?.active_groups)} to="/groups" />
                <Metric icon={ClipboardList} label="وظائف بانتظار التسليم" value={count(student?.homework_due)} to="/homework" />
                <Metric icon={FilePen} label="امتحانات متاحة الآن" value={count(student?.exams_open)} to="/exams" />
                <Metric
                  icon={Wallet}
                  label={student ? describeBalance(student.balance).label : 'الرصيد المستحق'}
                  value={money(student ? describeBalance(student.balance).amount : undefined)}
                  to="/my-finance"
                />
                {notifications}
              </Section>
              <Meetings meetings={dashboard.data ? (student?.groups_meeting_today ?? []) : undefined} />
            </>
          ) : (
            <ul className={styles.links}>{notifications}</ul>
          )}
          <LatestAnnouncements />
        </div>
      </Panel>
    </>
  );
}
