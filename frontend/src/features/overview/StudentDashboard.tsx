import { Link } from 'react-router-dom';
import { BookOpen, ChevronLeft, ClipboardList, FilePen, ScrollText, Wallet } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { dashboardApi } from '../../lib/api/dashboard';
import { examsApi, homeworkApi } from '../../lib/api/learning';
import { describeLoadError } from '../../lib/api/messages';
import { studentsApi } from '../../lib/api/people';
import { countOf, NOUNS } from '../../lib/arabicCount';
import { formatDateTime, formatLongDate, formatMoney, formatTime, greetingFor } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { Hero } from '../../components/layout/Hero';
import { Button, ButtonLink } from '../../components/ui/Button';
import { Alert, Skeleton } from '../../components/ui/Display';
import { LatestAnnouncements } from '../announcements/LatestAnnouncements';
import { describeBalance } from '../finance/money';
import { studentExamAction } from '../exams/examStatus';
import { DayRibbon } from './DayRibbon';
import { DashboardGrid, StatStrip, Tile, TodayHeading, useToday } from './dashboardKit';
import styles from './Dashboard.module.css';

function firstName(name: string | undefined): string {
  return (name ?? '').trim().split(/\s+/)[0] ?? '';
}

/** The student's own space: today's sessions, exams open now, homework to hand in, their balance and the news. */
export function StudentDashboard() {
  const { user } = useAuth();
  const { profile, currency } = useShellData();
  const studentId = user?.student_id ?? null;
  const dashboard = useResource((signal) => dashboardApi.get(signal), 'dashboard');
  const me = useResource((signal) => (studentId ? studentsApi.show(studentId, signal) : Promise.resolve(null)), `dashboard-me-${studentId ?? 'none'}`);
  const exams = useResource((signal) => examsApi.mine(null, signal), 'dashboard-my-exams');
  const homework = useResource((signal) => homeworkApi.mine('pending', null, signal), 'dashboard-my-homework');
  const today = useToday({
    session: (groupId) => `/groups/${groupId}`,
    exam: (exam) => (exam.mode === 'online' ? `/exams/${exam.id}` : '/exams'),
    homework: () => '/homework',
  });
  const metrics = dashboard.data?.perspective === 'student' ? dashboard.data.metrics : undefined;
  const open = (exams.data?.data ?? []).filter((exam) => exam.mode === 'online' && (exam.is_open || exam.my_attempt?.status === 'in_progress'));
  const due = (homework.data?.data ?? []).slice().sort((a, b) => a.due_at.localeCompare(b.due_at)).slice(0, 5);
  const balance = metrics ? describeBalance(metrics.balance) : null;

  const summary = [
    today.sessions.length > 0 ? `${countOf(today.sessions.length, NOUNS.session)} اليوم` : 'لا جلسات لك اليوم',
    metrics && metrics.exams_open > 0 ? `${countOf(metrics.exams_open, NOUNS.exam)} متاح الآن` : null,
    metrics && metrics.homework_due > 0 ? `${countOf(metrics.homework_due, NOUNS.homework)} بانتظار تسليمك` : null,
  ].filter(Boolean);

  return (
    <>
      <Hero
        label="لوحة المتابعة"
        title={`${greetingFor()}، ${firstName(user?.name)}`}
        lead={metrics || today.status === 'ready' ? `${summary.join('، و')}.` : 'نجمع يومك…'}
        meta={
          <>
            {me.data ? (
              <span className={styles.metaItem}>
                الرقم <bdi dir="ltr">{me.data.student_number}</bdi>
              </span>
            ) : null}
            {profile?.name ? <span className={styles.metaItem}>{profile.name}</span> : null}
            <span className={styles.metaItem}>{formatLongDate(today.today)}</span>
          </>
        }
        actions={
          <>
            <ButtonLink to="/groups" icon={BookOpen}>
              دوراتي
            </ButtonLink>
            <ButtonLink to="/transcript" variant="secondary" icon={ScrollText}>
              كشف الدرجات
            </ButtonLink>
            <ButtonLink to="/my-finance" variant="secondary" icon={Wallet}>
              حسابي المالي
            </ButtonLink>
          </>
        }
      >
        <TodayHeading>يومك</TodayHeading>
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
        <StatStrip
          title="دراستي"
          id="student-figures"
          items={[
            { key: 'groups', label: 'دوراتي الحالية', value: metrics?.active_groups, to: '/groups', icon: BookOpen },
            { key: 'homework', label: 'وظائف بانتظار التسليم', value: metrics?.homework_due, to: '/homework', icon: ClipboardList },
            { key: 'exams', label: 'امتحانات متاحة الآن', value: metrics?.exams_open, to: '/exams', icon: FilePen },
          ]}
        />

        <Tile title="متاح الآن" id="student-open" span={7} link={{ to: '/exams', label: 'امتحاناتي' }}>
          {exams.status === 'loading' && !exams.data ? (
            <Skeleton height={60} />
          ) : open.length === 0 ? (
            <p className={styles.calm}>لا امتحانات مفتوحة الآن. ستظهر هنا حين يفتح امتحان في إحدى دوراتك.</p>
          ) : (
            <ul className={styles.rows}>
              {open.map((exam) => (
                <li key={exam.id} className={styles.row}>
                  <span className={styles.rowIcon}>
                    <FilePen size={20} strokeWidth={1.75} aria-hidden="true" />
                  </span>
                  <span className={styles.rowText}>
                    <span className={styles.rowTitle}>{exam.title}</span>
                    <span className={styles.rowDetail}>
                      {exam.group?.name}
                      {exam.closes_at ? (
                        <>
                          {'، يُغلق '}
                          <bdi dir="ltr">{formatTime(exam.closes_at)}</bdi>
                        </>
                      ) : null}
                      {exam.duration_minutes ? `، مدته ${countOf(exam.duration_minutes, NOUNS.minute)}` : ''}
                    </span>
                  </span>
                  <ButtonLink to={`/exams/${exam.id}`}>{studentExamAction(exam) ?? 'افتح'}</ButtonLink>
                </li>
              ))}
            </ul>
          )}
        </Tile>

        <Tile title="رصيدي" id="student-balance" span={5} link={{ to: '/my-finance', label: 'حسابي المالي' }}>
          {balance ? (
            <div className={styles.money}>
              <div className={styles.moneyLead}>
                <span className={styles.moneyLabel}>{balance.label}</span>
                <span className={styles.moneyFigure}>
                  <bdi dir="ltr">{formatMoney(balance.amount, currency)}</bdi>
                </span>
              </div>
            </div>
          ) : (
            <Skeleton width="60%" height={40} />
          )}
        </Tile>

        <Tile title="وظائف بانتظار التسليم" id="student-homework" span={7} link={{ to: '/homework', label: 'وظائفي' }}>
          {homework.status === 'loading' && !homework.data ? (
            <Skeleton height={60} />
          ) : due.length === 0 ? (
            <p className={styles.calm}>سلّمت كل وظائفك. لا شيء ينتظرك الآن.</p>
          ) : (
            <ul className={styles.rows}>
              {due.map((assignment) => (
                <li key={assignment.id}>
                  <Link to="/homework" className={styles.row}>
                    <span className={styles.rowIcon}>
                      <ClipboardList size={20} strokeWidth={1.75} aria-hidden="true" />
                    </span>
                    <span className={styles.rowText}>
                      <span className={styles.rowTitle}>{assignment.title}</span>
                      <span className={styles.rowDetail}>
                        آخر موعد <bdi dir="ltr">{formatDateTime(assignment.due_at)}</bdi>
                      </span>
                    </span>
                    <ChevronLeft size={18} strokeWidth={1.75} aria-hidden="true" className={styles.rowChevron} />
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </Tile>

        <Tile title="آخر الإعلانات" id="student-news" span={5} link={{ to: '/announcements', label: 'كل الإعلانات' }}>
          <LatestAnnouncements bare />
        </Tile>
      </DashboardGrid>
    </>
  );
}
