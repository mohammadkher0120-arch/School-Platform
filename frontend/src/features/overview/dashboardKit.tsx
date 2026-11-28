import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ChevronLeft, type LucideIcon } from 'lucide-react';
import { timetableApi } from '../../lib/api/timetable';
import type { Timetable } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { formatTime, minuteOfDay, todayIso } from '../../lib/format';
import { CountUp } from '../../lib/motion/CountUp';
import { useReveal } from '../../lib/motion/useReveal';
import { useResource } from '../../lib/useKeyset';
import { Skeleton } from '../../components/ui/Display';
import type { RibbonDeadline, RibbonSession } from './DayRibbon';
import styles from './Dashboard.module.css';

/* ------------------------------------------------------------------ today, from the weekly timetable */

export interface TodayLinks {
  session: (groupId: number) => string;
  exam: (exam: Timetable['exams'][number]) => string;
  homework: (homework: Timetable['homework'][number]) => string;
}

export interface TodayData {
  status: 'loading' | 'ready' | 'error';
  today: string;
  nowMinute: number;
  sessions: RibbonSession[];
  deadlines: RibbonDeadline[];
  /** The rest of the week (after today), for the «this week» tile. */
  upcoming: Array<{ key: string; date: string; kind: 'exam' | 'homework'; title: string; group: string; to: string }>;
  reload: () => void;
}

/** The minute of the day on the school clock, refreshed every 30 seconds. */
export function useNowMinute(): number {
  const [minute, setMinute] = useState(() => minuteOfDay());
  useEffect(() => {
    const timer = window.setInterval(() => setMinute(minuteOfDay()), 30_000);
    return () => window.clearInterval(timer);
  }, []);
  return minute;
}

/** Today's sessions and deadlines and the rest of the week, from GET /api/timetable (already scoped to the account). */
export function useToday(links: TodayLinks): TodayData {
  const today = todayIso();
  const nowMinute = useNowMinute();
  const week = useResource((signal) => timetableApi.week(today, signal), `dashboard-week-${today}`);
  const data = week.data;

  const sessions: RibbonSession[] = (data?.meetings ?? [])
    .filter((meeting) => meeting.date === today)
    .map((meeting) => ({
      key: `${meeting.group.id}-${meeting.start_time}`,
      start: meeting.start_time.slice(0, 5),
      end: meeting.end_time.slice(0, 5),
      title: meeting.group.name,
      detail: [meeting.group.course_name, meeting.room_name].filter(Boolean).join('، '),
      to: links.session(meeting.group.id),
    }));

  const deadlines: RibbonDeadline[] = [
    ...(data?.exams ?? [])
      .filter((exam) => exam.date === today)
      .map((exam) => ({ key: `exam-${exam.id}`, kind: 'exam' as const, title: exam.title, time: exam.mode === 'online' && exam.opens_at ? formatTime(exam.opens_at) : null, to: links.exam(exam) })),
    ...(data?.homework ?? [])
      .filter((homework) => homework.date === today)
      .map((homework) => ({ key: `homework-${homework.id}`, kind: 'homework' as const, title: homework.title, time: formatTime(homework.due_at) || null, to: links.homework(homework) })),
  ];

  const upcoming = [
    ...(data?.exams ?? []).filter((exam) => exam.date > today).map((exam) => ({ key: `exam-${exam.id}`, date: exam.date, kind: 'exam' as const, title: exam.title, group: exam.group.name, to: links.exam(exam) })),
    ...(data?.homework ?? [])
      .filter((homework) => homework.date > today)
      .map((homework) => ({ key: `homework-${homework.id}`, date: homework.date, kind: 'homework' as const, title: homework.title, group: homework.group.name, to: links.homework(homework) })),
  ].sort((a, b) => a.date.localeCompare(b.date));

  return { status: week.status === 'error' ? 'error' : data ? 'ready' : 'loading', today, nowMinute, sessions, deadlines, upcoming, reload: week.reload };
}

/* ------------------------------------------------------------------ layout pieces */

/** The bento grid under the hero; its tiles rise in once, as their data arrives. */
export function DashboardGrid({ children, revealKey }: { children: ReactNode; revealKey: unknown }) {
  const ref = useRef<HTMLDivElement>(null);
  useReveal(ref, [revealKey]);
  return (
    <div ref={ref} className={styles.grid}>
      {children}
    </div>
  );
}

interface TileProps {
  title: string;
  id: string;
  /** Columns out of 12 on wide screens. */
  span: 4 | 5 | 6 | 7 | 8 | 12;
  link?: { to: string; label: string };
  children: ReactNode;
  tone?: 'plain' | 'quiet';
}

export function Tile({ title, id, span, link, children, tone = 'plain' }: TileProps) {
  return (
    <section className={cx(styles.tile, styles[`span${span}`], tone === 'quiet' && styles.quiet)} aria-labelledby={id} data-reveal>
      <div className={styles.tileHead}>
        <h2 id={id} className={styles.tileTitle}>
          {title}
        </h2>
        {link ? (
          <Link to={link.to} className={styles.tileLink}>
            {link.label}
          </Link>
        ) : null}
      </div>
      {children}
    </section>
  );
}

export interface StatItem {
  key: string;
  label: string;
  /** Undefined while loading. */
  value: number | undefined;
  to?: string;
  icon: LucideIcon;
}

/** Several figures on one band, divided by hairlines: one surface instead of a card per number. */
export function StatStrip({ title, id, items }: { title: string; id: string; items: StatItem[] }) {
  return (
    <section className={cx(styles.strip, styles.span12)} aria-labelledby={id} data-reveal>
      <h2 id={id} className="visually-hidden">
        {title}
      </h2>
      <ul className={styles.stripList}>
        {items.map((item) => {
          const Icon = item.icon;
          const body = (
            <>
              <span className={styles.stripLabel}>
                <Icon size={18} strokeWidth={1.75} aria-hidden="true" />
                {item.label}
              </span>
              <span className={styles.stripValue}>{item.value === undefined ? <Skeleton width={48} height={28} /> : <CountUp value={item.value} />}</span>
            </>
          );
          return (
            <li key={item.key}>
              {item.to ? (
                <Link to={item.to} className={styles.stripItem}>
                  {body}
                </Link>
              ) : (
                <div className={styles.stripItem}>{body}</div>
              )}
            </li>
          );
        })}
      </ul>
    </section>
  );
}

export interface AttentionItem {
  key: string;
  icon: LucideIcon;
  title: string;
  detail: string;
  to: string;
  tone?: 'warning' | 'neutral';
}

/** What needs a decision, one row each, most pressing first; an empty list says so plainly. */
export function AttentionList({ items, empty, loading }: { items: AttentionItem[]; empty: string; loading: boolean }) {
  if (loading)
    return (
      <div className={styles.skeletonRows} aria-hidden="true">
        <Skeleton height={52} />
        <Skeleton height={52} />
        <Skeleton height={52} />
      </div>
    );
  if (items.length === 0) return <p className={styles.calm}>{empty}</p>;
  return (
    <ul className={styles.rows}>
      {items.map((item) => {
        const Icon = item.icon;
        return (
          <li key={item.key}>
            <Link to={item.to} className={styles.row}>
              <span className={cx(styles.rowIcon, item.tone === 'warning' && styles.rowIconWarning)}>
                <Icon size={20} strokeWidth={1.75} aria-hidden="true" />
              </span>
              <span className={styles.rowText}>
                <span className={styles.rowTitle}>{item.title}</span>
                <span className={styles.rowDetail}>{item.detail}</span>
              </span>
              <ChevronLeft size={18} strokeWidth={1.75} aria-hidden="true" className={styles.rowChevron} />
            </Link>
          </li>
        );
      })}
    </ul>
  );
}

/** The heading of the ribbon inside a hero. */
export function TodayHeading({ children }: { children: ReactNode }) {
  return <h2 className={styles.todayHeading}>{children}</h2>;
}
