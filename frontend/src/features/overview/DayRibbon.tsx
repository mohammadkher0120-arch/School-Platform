import { Link } from 'react-router-dom';
import { ClipboardList, FilePen } from 'lucide-react';
import { clockMinutes } from '../../lib/format';
import { cx } from '../../lib/cx';
import styles from './DayRibbon.module.css';

export interface RibbonSession {
  key: string;
  start: string;
  end: string;
  title: string;
  detail?: string;
  to?: string;
}

export interface RibbonDeadline {
  key: string;
  kind: 'exam' | 'homework';
  title: string;
  /** `HH:mm` on the school clock, or null for an exam held on the day without a set time. */
  time: string | null;
  to?: string;
}

interface DayRibbonProps {
  sessions: RibbonSession[];
  deadlines: RibbonDeadline[];
  /** Minute of the day on the school clock. */
  nowMinute: number;
  /** Shown when nothing at all is scheduled. */
  emptyText: string;
}

const DAY_START = 8 * 60;
const DAY_END = 20 * 60;

function hourLabel(minute: number): string {
  return `${String(Math.floor(minute / 60)).padStart(2, '0')}:00`;
}

/**
 * Today on one line: the sessions as blocks on a time axis that runs from right to left like the text, deadlines as
 * marks on the axis and as a list below, and the copper dot with its hairline at the current minute (the identity's "now"). Below 768px the axis gives
 * way to a plain list in time order.
 */
export function DayRibbon({ sessions, deadlines, nowMinute, emptyText }: DayRibbonProps) {
  const timed = deadlines.filter((deadline) => deadline.time !== null);
  const minutes = [...sessions.flatMap((session) => [clockMinutes(session.start), clockMinutes(session.end)]), ...timed.map((deadline) => clockMinutes(deadline.time!))];
  const start = Math.min(DAY_START, ...minutes.map((minute) => Math.floor(minute / 60) * 60));
  const end = Math.max(DAY_END, ...minutes.map((minute) => Math.ceil(minute / 60) * 60));
  const span = end - start;
  const at = (minute: number) => `${((minute - start) / span) * 100}%`;
  const hours = Array.from({ length: span / 60 + 1 }, (_, index) => start + index * 60).filter((minute) => (minute / 60) % 2 === 0);
  const nowVisible = nowMinute >= start && nowMinute <= end;
  const sorted = [...sessions].sort((a, b) => clockMinutes(a.start) - clockMinutes(b.start));
  const nothing = sessions.length === 0 && deadlines.length === 0;

  return (
    <div className={styles.ribbon}>
      <div className={styles.track} role="list" aria-label="جلسات اليوم ومواعيده">
        <div className={styles.hours} aria-hidden="true">
          {hours.map((minute) => (
            <span key={minute} className={styles.hour} style={{ insetInlineStart: at(minute) }}>
              <bdi dir="ltr">{hourLabel(minute)}</bdi>
            </span>
          ))}
        </div>
        {nothing ? <p className={styles.empty}>{emptyText}</p> : null}
        {sorted.map((session) => {
          const from = clockMinutes(session.start);
          const to = clockMinutes(session.end);
          const state = nowMinute >= to ? 'past' : nowMinute >= from ? 'live' : 'next';
          const content = (
            <>
              <bdi dir="ltr" className={styles.time}>
                {session.start}–{session.end}
              </bdi>
              <span className={styles.sessionTitle}>{session.title}</span>
              {session.detail ? <span className={styles.detail}>{session.detail}</span> : null}
            </>
          );
          return (
            <div
              key={session.key}
              role="listitem"
              className={cx(styles.session, styles[state])}
              style={{ insetInlineStart: at(from), inlineSize: `max(${((to - from) / span) * 100}%, 132px)` }}
            >
              {session.to ? (
                <Link to={session.to} className={styles.sessionLink} aria-label={`${session.title} ${session.start}–${session.end}${state === 'live' ? '، جارية الآن' : ''}`}>
                  {content}
                </Link>
              ) : (
                <div className={styles.sessionLink}>{content}</div>
              )}
            </div>
          );
        })}
        {timed.map((deadline) => (
          <span
            key={deadline.key}
            className={cx(styles.mark, deadline.kind === 'exam' && styles.markExam)}
            style={{ insetInlineStart: at(clockMinutes(deadline.time!)) }}
            title={`${deadline.title} ${deadline.time}`}
            aria-hidden="true"
          />
        ))}
        {nowVisible ? (
          <span className={styles.now} style={{ insetInlineStart: at(nowMinute) }} aria-hidden="true">
            <span className={styles.nowDot} />
          </span>
        ) : null}
      </div>
      {deadlines.length > 0 ? (
        <ul className={styles.deadlines} aria-label="امتحانات اليوم ومواعيد التسليم">
          {[...deadlines].sort((a, b) => (a.time ?? '').localeCompare(b.time ?? '')).map((deadline) => (
            <li key={deadline.key}>
              <Pin deadline={deadline} />
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

function Pin({ deadline }: { deadline: RibbonDeadline }) {
  const Icon = deadline.kind === 'exam' ? FilePen : ClipboardList;
  const what = deadline.kind === 'exam' ? 'امتحان' : 'آخر موعد لتسليم';
  const body = (
    <>
      <Icon size={16} strokeWidth={1.75} aria-hidden="true" />
      <span>
        {what} «{deadline.title}»
      </span>
      {deadline.time ? (
        <bdi dir="ltr" className={styles.pinTime}>
          {deadline.time}
        </bdi>
      ) : null}
    </>
  );
  return deadline.to ? (
    <Link to={deadline.to} className={styles.pinLink}>
      {body}
    </Link>
  ) : (
    <span className={styles.pinLink}>{body}</span>
  );
}

