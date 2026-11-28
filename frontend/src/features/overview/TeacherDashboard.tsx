import { Link } from 'react-router-dom';
import { BookOpen, ChevronLeft, ClipboardCheck, FilePen, Library, Megaphone } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { dashboardApi } from '../../lib/api/dashboard';
import { groupsApi } from '../../lib/api/groups';
import { examsApi, homeworkApi } from '../../lib/api/learning';
import { describeLoadError } from '../../lib/api/messages';
import { countOf, NOUNS } from '../../lib/arabicCount';
import { formatDateTime, formatLongDate, greetingFor } from '../../lib/format';
import { CountUp } from '../../lib/motion/CountUp';
import { useResource } from '../../lib/useKeyset';
import { Hero } from '../../components/layout/Hero';
import { Button, ButtonLink } from '../../components/ui/Button';
import { Alert, Skeleton } from '../../components/ui/Display';
import { LatestAnnouncements } from '../announcements/LatestAnnouncements';
import { DayRibbon } from './DayRibbon';
import { DashboardGrid, Tile, TodayHeading, useToday } from './dashboardKit';
import { Upcoming } from './Upcoming';
import styles from './Dashboard.module.css';

const WEEKDAYS: Record<string, string> = { sat: 'السبت', sun: 'الأحد', mon: 'الاثنين', tue: 'الثلاثاء', wed: 'الأربعاء', thu: 'الخميس', fri: 'الجمعة' };

function firstName(name: string | undefined): string {
  return (name ?? '').trim().split(/\s+/)[0] ?? '';
}

/** The teacher's landing screen: today's sessions, the grading queue, their groups and the week ahead. */
export function TeacherDashboard() {
  const { user, can } = useAuth();
  const { profile } = useShellData();
  const dashboard = useResource((signal) => dashboardApi.get(signal), 'dashboard');
  const queue = useResource((signal) => homeworkApi.gradingQueue(undefined, null, signal), 'dashboard-queue');
  const attempts = useResource((signal) => examsApi.pendingAttempts(undefined, null, signal), 'dashboard-attempts');
  const groups = useResource((signal) => groupsApi.page({ status: 'active' }, null, signal), 'dashboard-teacher-groups');
  const today = useToday({
    session: (groupId) => `/groups/${groupId}`,
    exam: (exam) => `/groups/${exam.group.id}?tab=exams`,
    homework: (homework) => `/groups/${homework.group.id}?tab=homework`,
  });
  const metrics = dashboard.data?.perspective === 'teacher' ? dashboard.data.metrics : undefined;
  const toGrade = metrics ? metrics.submissions_to_grade + metrics.attempts_to_grade : 0;

  const summaryParts = [
    today.sessions.length > 0 ? `${countOf(today.sessions.length, NOUNS.session)} اليوم` : 'لا جلسات لك اليوم',
    metrics && toGrade > 0 ? `${countOf(toGrade, NOUNS.submission)} بانتظار تصحيحك` : null,
  ].filter(Boolean);

  const recent = [
    ...(queue.data?.data ?? []).map((submission) => ({
      key: `h-${submission.id}`,
      at: submission.submitted_at,
      who: submission.student?.full_name ?? '',
      what: submission.assignment?.title ?? '',
      group: submission.assignment?.group?.name ?? '',
      kind: 'homework' as const,
      to: '/homework',
    })),
    ...(attempts.data?.data ?? []).map((attempt) => ({
      key: `a-${attempt.id}`,
      at: attempt.submitted_at ?? '',
      who: attempt.student.full_name,
      what: attempt.exam.title,
      group: attempt.exam.group.name,
      kind: 'exam' as const,
      to: '/exams',
    })),
  ]
    .sort((a, b) => a.at.localeCompare(b.at))
    .slice(0, 4);

  return (
    <>
      <Hero
        label="لوحة المتابعة"
        title={`${greetingFor()}، ${firstName(user?.name)}`}
        lead={metrics || today.status === 'ready' ? `${summaryParts.join('، و')}.` : 'نجمع يومك…'}
        meta={
          <>
            {profile?.name ? <span className={styles.metaItem}>{profile.name}</span> : null}
            <span className={styles.metaItem}>{formatLongDate(today.today)}</span>
          </>
        }
        actions={
          <>
            <ButtonLink to="/groups" icon={BookOpen}>
              مجموعاتي
            </ButtonLink>
            <ButtonLink to="/question-bank" variant="secondary" icon={Library}>
              بنك الأسئلة
            </ButtonLink>
            {can('announcements.publish') ? (
              <ButtonLink to="/announcements?new=1" variant="secondary" icon={Megaphone}>
                انشر إعلاناً
              </ButtonLink>
            ) : null}
          </>
        }
      >
        <TodayHeading>جلساتك اليوم</TodayHeading>
        {today.status === 'error' ? (
          <Alert tone="error" action={<Button variant="secondary" onClick={today.reload}>إعادة المحاولة</Button>}>
            تعذّر تحميل جدول اليوم.
          </Alert>
        ) : today.status === 'loading' ? (
          <Skeleton height={124} />
        ) : (
          <DayRibbon sessions={today.sessions} deadlines={today.deadlines} nowMinute={today.nowMinute} emptyText="لا جلسات لك اليوم." />
        )}
      </Hero>

      {dashboard.status === 'error' ? (
        <Alert tone="error" action={<Button variant="secondary" onClick={dashboard.reload}>إعادة المحاولة</Button>}>
          {describeLoadError(dashboard.error)}
        </Alert>
      ) : null}

      <DashboardGrid revealKey={metrics ? 'ready' : 'loading'}>
        <Tile title="طابور التصحيح" id="teacher-queue" span={7}>
          <div className={styles.counts}>
            <Link to="/homework" className={styles.count}>
              <span className={styles.countValue}>{metrics ? <CountUp value={metrics.submissions_to_grade} /> : <Skeleton width={40} height={36} />}</span>
              <span className={styles.countLabel}>حلول وظائف بانتظار التصحيح</span>
            </Link>
            <Link to="/exams" className={styles.count}>
              <span className={styles.countValue}>{metrics ? <CountUp value={metrics.attempts_to_grade} /> : <Skeleton width={40} height={36} />}</span>
              <span className={styles.countLabel}>امتحانات إلكترونية بانتظار التصحيح</span>
            </Link>
          </div>
          {recent.length > 0 ? (
            <ul className={styles.rows} aria-label="الأقدم أولاً">
              {recent.map((item) => {
                const Icon = item.kind === 'exam' ? FilePen : ClipboardCheck;
                return (
                  <li key={item.key}>
                    <Link to={item.to} className={styles.row}>
                      <span className={styles.rowIcon}>
                        <Icon size={20} strokeWidth={1.75} aria-hidden="true" />
                      </span>
                      <span className={styles.rowText}>
                        <span className={styles.rowTitle}>
                          {item.who} — {item.what}
                        </span>
                        <span className={styles.rowDetail}>
                          {item.group}
                          {item.at ? (
                            <>
                              {'، سُلّم '}
                              <bdi dir="ltr">{formatDateTime(item.at)}</bdi>
                            </>
                          ) : null}
                        </span>
                      </span>
                      <ChevronLeft size={18} strokeWidth={1.75} aria-hidden="true" className={styles.rowChevron} />
                    </Link>
                  </li>
                );
              })}
            </ul>
          ) : metrics && toGrade === 0 ? (
            <p className={styles.calm}>لا شيء بانتظار التصحيح. أحسنت.</p>
          ) : null}
        </Tile>

        <Tile title="مجموعاتي الجارية" id="teacher-groups" span={5} link={{ to: '/groups', label: 'كل المجموعات' }}>
          {groups.status === 'loading' && !groups.data ? (
            <div className={styles.skeletonRows} aria-hidden="true">
              <Skeleton height={52} />
              <Skeleton height={52} />
            </div>
          ) : (groups.data?.data ?? []).length === 0 ? (
            <p className={styles.calm}>لا مجموعات جارية لك الآن.</p>
          ) : (
            <ul className={styles.rows}>
              {(groups.data?.data ?? []).slice(0, 5).map((group) => (
                <li key={group.id}>
                  <Link to={`/groups/${group.id}`} className={styles.row}>
                    <span className={styles.rowIcon}>
                      <BookOpen size={20} strokeWidth={1.75} aria-hidden="true" />
                    </span>
                    <span className={styles.rowText}>
                      <span className={styles.rowTitle}>{group.name}</span>
                      <span className={styles.rowDetail}>
                        {group.schedule_days.map((day) => WEEKDAYS[day]).join('، ')} <bdi dir="ltr">{group.start_time.slice(0, 5)}</bdi>
                      </span>
                    </span>
                    <span className={styles.rowAside}>
                      <bdi dir="ltr">
                        {group.active_enrollments_count ?? 0} / {group.capacity}
                      </bdi>
                    </span>
                    <ChevronLeft size={18} strokeWidth={1.75} aria-hidden="true" className={styles.rowChevron} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Tile>

        <Tile title="بقية الأسبوع" id="teacher-week" span={7} link={{ to: '/timetable', label: 'الجدول الأسبوعي' }}>
          <Upcoming items={today.upcoming} loading={today.status === 'loading'} empty="لا امتحانات ولا مواعيد تسليم في بقية الأسبوع." />
        </Tile>

        <Tile title="آخر الإعلانات" id="teacher-news" span={5} link={{ to: '/announcements', label: 'كل الإعلانات' }}>
          <LatestAnnouncements bare />
        </Tile>
      </DashboardGrid>
    </>
  );
}
