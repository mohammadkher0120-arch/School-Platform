import { useRef } from 'react';
import {
  BookOpen,
  CalendarPlus,
  CalendarRange,
  ClipboardList,
  ContactRound,
  FilePen,
  GraduationCap,
  Layers,
  Megaphone,
  ReceiptText,
  TriangleAlert,
  UserPlus,
  UsersRound,
  Bell,
} from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { dashboardApi } from '../../lib/api/dashboard';
import { groupsApi } from '../../lib/api/groups';
import { describeLoadError } from '../../lib/api/messages';
import type { AdminMetrics, Group } from '../../lib/api/types';
import { countOf, NOUNS } from '../../lib/arabicCount';
import { formatDate, formatLongDate, formatMoney, greetingFor } from '../../lib/format';
import { EASE, gsap, prefersReducedMotion, useGSAP } from '../../lib/motion/motion';
import { useResource } from '../../lib/useKeyset';
import { Hero } from '../../components/layout/Hero';
import { Button, ButtonLink } from '../../components/ui/Button';
import { Alert, Skeleton } from '../../components/ui/Display';
import { LatestAnnouncements } from '../announcements/LatestAnnouncements';
import { DayRibbon } from './DayRibbon';
import { AttentionList, DashboardGrid, StatStrip, Tile, TodayHeading, useToday, type AttentionItem } from './dashboardKit';
import { Upcoming } from './Upcoming';
import styles from './Dashboard.module.css';

function firstName(name: string | undefined): string {
  return (name ?? '').trim().split(/\s+/)[0] ?? '';
}

/** The day in one sentence, from real counts only. */
function daySummary(sessions: number, exams: number, homework: number): string {
  if (sessions === 0 && exams === 0 && homework === 0) return 'لا جلسات ولا امتحانات مجدولة اليوم في المعهد.';
  const parts = [sessions > 0 ? countOf(sessions, NOUNS.session) : null, exams > 0 ? countOf(exams, NOUNS.exam) : null, homework > 0 ? `${countOf(homework, NOUNS.homework)} يُغلق تسليمها` : null].filter(Boolean);
  return `في المعهد اليوم ${parts.join('، و')}.`;
}

function attentionFor(metrics: AdminMetrics | undefined, groups: Group[], today: string, examsToday: number): AttentionItem[] {
  if (!metrics) return [];
  const items: AttentionItem[] = [];
  if (metrics.finance.overdue_invoices > 0)
    items.push({ key: 'overdue', icon: TriangleAlert, tone: 'warning', title: 'فواتير تجاوزت موعد استحقاقها', detail: `${countOf(metrics.finance.overdue_invoices, NOUNS.invoice)} بانتظار التحصيل`, to: '/finance' });
  const full = groups.filter((group) => group.status !== 'completed' && group.status !== 'cancelled' && (group.active_enrollments_count ?? 0) >= group.capacity);
  for (const group of full.slice(0, 2))
    items.push({ key: `full-${group.id}`, icon: UsersRound, title: `«${group.name}» ممتلئة`, detail: `${group.active_enrollments_count ?? 0} من ${group.capacity} مقعداً — افتح مجموعة جديدة أو ارفع السعة`, to: `/groups/${group.id}` });
  const planned = groups.filter((group) => group.status === 'planned' && group.start_date >= today).sort((a, b) => a.start_date.localeCompare(b.start_date));
  for (const group of planned.slice(0, 2))
    items.push({ key: `planned-${group.id}`, icon: CalendarRange, title: `«${group.name}» تبدأ في ${formatDate(group.start_date)}`, detail: `${group.active_enrollments_count ?? 0} من ${group.capacity} مسجّلين حتى الآن`, to: `/groups/${group.id}` });
  if (examsToday > 0) items.push({ key: 'exams', icon: FilePen, title: 'امتحانات تُعقد اليوم', detail: countOf(examsToday, NOUNS.exam), to: '/timetable' });
  if (metrics.unread_notifications > 0) items.push({ key: 'unread', icon: Bell, title: 'إشعارات لم تقرأها', detail: `${metrics.unread_notifications} إشعار جديد`, to: '/notifications' });
  return items;
}

/** Collected over invoiced, as a bar that fills once on arrival. */
function CollectionBar({ invoiced, collected }: { invoiced: string; collected: string }) {
  const ref = useRef<HTMLSpanElement>(null);
  const total = Number(invoiced);
  const ratio = total > 0 ? Math.min(1, Math.max(0, Number(collected) / total)) : 0;
  useGSAP(
    () => {
      if (!ref.current || prefersReducedMotion()) return;
      gsap.from(ref.current, { scaleX: 0, duration: 0.9, ease: EASE.outStrong, delay: 0.2 });
    },
    { dependencies: [ratio] },
  );
  return (
    <div className={styles.bar} role="img" aria-label={`نسبة التحصيل ${Math.round(ratio * 100)}%`}>
      <span ref={ref} className={styles.barFill} style={{ inlineSize: `${ratio * 100}%` }} />
    </div>
  );
}

/** The administrator's landing screen: today in the institute, what needs a decision, money, people and news. */
export function AdminDashboard() {
  const { user } = useAuth();
  const { profile, currency } = useShellData();
  const dashboard = useResource((signal) => dashboardApi.get(signal), 'dashboard');
  const groups = useResource((signal) => groupsApi.page({}, null, signal), 'dashboard-groups');
  const today = useToday({
    session: (groupId) => `/groups/${groupId}`,
    exam: (exam) => `/groups/${exam.group.id}?tab=exams`,
    homework: (homework) => `/groups/${homework.group.id}?tab=homework`,
  });
  const metrics = dashboard.data?.perspective === 'institute_admin' ? dashboard.data.metrics : undefined;
  const money = (value: string) => <bdi dir="ltr">{formatMoney(value, currency)}</bdi>;
  const examsToday = today.deadlines.filter((deadline) => deadline.kind === 'exam').length;
  const homeworkToday = today.deadlines.length - examsToday;
  const attention = attentionFor(metrics, groups.data?.data ?? [], today.today, examsToday);

  return (
    <>
      <Hero
        label="لوحة المتابعة"
        title={`${greetingFor()}، ${firstName(user?.name)}`}
        lead={today.status === 'ready' ? daySummary(today.sessions.length, examsToday, homeworkToday) : today.status === 'loading' ? 'نجمع جدول اليوم…' : 'تعذّر تحميل جدول اليوم.'}
        meta={
          <>
            {profile?.name ? <span className={styles.metaItem}>{profile.name}</span> : null}
            <span className={styles.metaItem}>{formatLongDate(today.today)}</span>
          </>
        }
        actions={
          <>
            <ButtonLink to="/students?new=1" icon={UserPlus}>
              أضف طالباً
            </ButtonLink>
            <ButtonLink to="/groups" variant="secondary" icon={CalendarPlus}>
              سجّل في مجموعة
            </ButtonLink>
            <ButtonLink to="/finance?new=invoice" variant="secondary" icon={ReceiptText}>
              أنشئ فاتورة
            </ButtonLink>
            <ButtonLink to="/announcements?new=1" variant="secondary" icon={Megaphone}>
              انشر إعلاناً
            </ButtonLink>
          </>
        }
      >
        <TodayHeading>اليوم</TodayHeading>
        {today.status === 'error' ? (
          <Alert tone="error" action={<Button variant="secondary" onClick={today.reload}>إعادة المحاولة</Button>}>
            تعذّر تحميل جدول اليوم.
          </Alert>
        ) : today.status === 'loading' ? (
          <Skeleton height={124} />
        ) : (
          <DayRibbon sessions={today.sessions} deadlines={today.deadlines} nowMinute={today.nowMinute} emptyText="لا جلسات مجدولة اليوم." />
        )}
      </Hero>

      {dashboard.status === 'error' ? (
        <Alert tone="error" action={<Button variant="secondary" onClick={dashboard.reload}>إعادة المحاولة</Button>}>
          {describeLoadError(dashboard.error)}
        </Alert>
      ) : null}

      <DashboardGrid revealKey={metrics ? 'ready' : 'loading'}>
        <Tile title="يحتاج انتباهك" id="admin-attention" span={7}>
          <AttentionList items={attention} loading={!metrics || groups.status === 'loading'} empty="لا شيء ينتظر قرارك الآن. المجموعات والفواتير في وضع سليم." />
        </Tile>

        <Tile title="المالية" id="admin-finance" span={5} link={{ to: '/finance', label: 'افتح المالية' }}>
          {metrics ? (
            <div className={styles.money}>
              <div className={styles.moneyLead}>
                <span className={styles.moneyLabel}>المحصّل من إجمالي المفوتر</span>
                <span className={styles.moneyFigure}>{money(metrics.finance.collected)}</span>
              </div>
              <CollectionBar invoiced={metrics.finance.invoiced} collected={metrics.finance.collected} />
              <dl className={styles.moneyPairs}>
                <div>
                  <dt>إجمالي المفوتر</dt>
                  <dd>{money(metrics.finance.invoiced)}</dd>
                </div>
                <div>
                  <dt>المستحق على الطلاب</dt>
                  <dd>{money(metrics.finance.outstanding)}</dd>
                </div>
              </dl>
            </div>
          ) : (
            <div className={styles.skeletonRows} aria-hidden="true">
              <Skeleton width="60%" height={40} />
              <Skeleton height={10} />
              <Skeleton width="80%" height={24} />
            </div>
          )}
        </Tile>

        <StatStrip
          title="المعهد الآن"
          id="admin-institute"
          items={[
            { key: 'students', label: 'الطلاب النشطون', value: metrics?.active_students, to: '/students', icon: GraduationCap },
            { key: 'teachers', label: 'المدرّسون النشطون', value: metrics?.active_teachers, to: '/teachers', icon: ContactRound },
            { key: 'courses', label: 'الدورات الفعّالة', value: metrics?.active_courses, to: '/groups?tab=courses', icon: BookOpen },
            { key: 'groups', label: 'المجموعات الجارية', value: metrics?.running_groups, to: '/groups', icon: Layers },
            { key: 'enrollments', label: 'التسجيلات النشطة', value: metrics?.active_enrollments, icon: ClipboardList },
          ]}
        />

        <Tile title="بقية الأسبوع" id="admin-week" span={7} link={{ to: '/timetable', label: 'الجدول الأسبوعي' }}>
          <Upcoming items={today.upcoming} loading={today.status === 'loading'} empty="لا امتحانات ولا مواعيد تسليم في بقية الأسبوع." />
        </Tile>

        <Tile title="آخر الإعلانات" id="admin-news" span={5} link={{ to: '/announcements', label: 'كل الإعلانات' }}>
          <LatestAnnouncements bare />
        </Tile>
      </DashboardGrid>
    </>
  );
}
