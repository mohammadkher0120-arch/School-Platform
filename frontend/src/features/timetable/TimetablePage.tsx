import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { CalendarDays, ChevronLeft, ChevronRight, CircleAlert, ClipboardList, FilePen, MapPin, RotateCw, UsersRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { describeLoadError } from '../../lib/api/messages';
import { timetableApi } from '../../lib/api/timetable';
import type { Timetable } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { formatTime, todayIso } from '../../lib/format';
import { countOf, NOUNS } from '../../lib/arabicCount';
import { EXAM_MODE, WEEKDAYS } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { CopperDot, EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import { addDays, weekStart } from './weeks';
import styles from './Timetable.module.css';

const DAY_NAMES = Object.fromEntries(WEEKDAYS.map((day) => [day.value, day.label]));

type Entry =
  | { kind: 'meeting'; time: string; item: Timetable['meetings'][number] }
  | { kind: 'exam'; time: string; item: Timetable['exams'][number] }
  | { kind: 'homework'; time: string; item: Timetable['homework'][number] };

/** Screen: the week of the account's groups — meetings, exams and homework deadlines, day by day. */
export function TimetablePage() {
  const { perspective } = useAuth();
  const thisWeek = weekStart(todayIso());
  const [from, setFrom] = useState(thisWeek);
  const week = useResource((signal) => timetableApi.week(from, signal), `timetable-${from}`);
  const data = week.data && week.data.from === from ? week.data : null;

  const entriesOf = (date: string): Entry[] => {
    if (!data) return [];
    const entries: Entry[] = [
      ...data.meetings.filter((item) => item.date === date).map((item) => ({ kind: 'meeting' as const, time: item.start_time, item })),
      ...data.exams.filter((item) => item.date === date).map((item) => ({ kind: 'exam' as const, time: item.opens_at ? formatTime(item.opens_at) : '00:00', item })),
      ...data.homework.filter((item) => item.date === date).map((item) => ({ kind: 'homework' as const, time: formatTime(item.due_at), item })),
    ];
    return entries.sort((a, b) => a.time.localeCompare(b.time));
  };
  const total = data ? data.meetings.length + data.exams.length + data.homework.length : 0;
  const weekRef = useRef<HTMLOListElement>(null);

  // Where the week scrolls sideways, bring today's column into view.
  useEffect(() => {
    const list = weekRef.current;
    if (!list || list.scrollWidth <= list.clientWidth) return;
    const today = list.querySelector<HTMLElement>('[aria-current="date"]');
    if (!today) return;
    const box = list.getBoundingClientRect();
    const day = today.getBoundingClientRect();
    // Horizontal only: the page itself must not move.
    list.scrollBy({ left: day.left - box.left - (box.width - day.width) / 2 });
  }, [data]);

  const summary = data
    ? [
        data.meetings.length > 0 ? countOf(data.meetings.length, NOUNS.session) : null,
        data.exams.length > 0 ? countOf(data.exams.length, NOUNS.exam) : null,
        data.homework.length > 0 ? `${countOf(data.homework.length, NOUNS.homework)} يُغلق تسليمها` : null,
      ].filter(Boolean)
    : [];

  return (
    <>
      <PageHeader
        title="الجدول"
        description={perspective === 'student' ? 'حصصك وامتحاناتك ومواعيد تسليم وظائفك هذا الأسبوع.' : 'حصص مجموعاتك وامتحاناتها ومواعيد تسليم الوظائف.'}
        breadcrumbs={[{ label: 'الجدول' }]}
      />
      <Panel>
        <div className={page.stack}>
          <div className={styles.toolbar}>
            <Button variant="secondary" icon={ChevronRight} onClick={() => setFrom(addDays(from, -7))}>
              الأسبوع السابق
            </Button>
            <span className={styles.range} aria-live="polite">
              <bdi dir="ltr">{from}</bdi> — <bdi dir="ltr">{addDays(from, 6)}</bdi>
            </span>
            <span className={page.actionsRow}>
              {from !== thisWeek ? (
                <Button variant="ghost" onClick={() => setFrom(thisWeek)}>
                  هذا الأسبوع
                </Button>
              ) : null}
              <Button variant="secondary" trailingIcon={ChevronLeft} onClick={() => setFrom(addDays(from, 7))}>
                الأسبوع التالي
              </Button>
            </span>
          </div>
          {week.status === 'error' ? (
            <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الجدول" description={describeLoadError(week.error)} action={<Button variant="secondary" icon={RotateCw} onClick={week.reload}>إعادة المحاولة</Button>} />
          ) : !data ? (
            <div className={styles.week} aria-hidden="true">
              {Array.from({ length: 7 }, (_, index) => (
                <div key={index} className={styles.day}>
                  <Skeleton width="60%" height={18} />
                  <Skeleton width="90%" height={48} />
                </div>
              ))}
            </div>
          ) : (
            <>
              {total === 0 ? <EmptyState icon={CalendarDays} title="لا حصص ولا امتحانات ولا مواعيد تسليم في هذا الأسبوع." /> : <p className={styles.summary}>في هذا الأسبوع {summary.join('، و')}.</p>}
              <ol ref={weekRef} className={styles.week} aria-label="أيام الأسبوع">
                {data.days.map((day) => {
                  const entries = entriesOf(day.date);
                  return (
                    <li key={day.date} className={cx(styles.day, day.is_today && styles.today)} aria-current={day.is_today ? 'date' : undefined}>
                      <h2 className={styles.dayHeading}>
                        <span>{DAY_NAMES[day.weekday]}</span>
                        <bdi dir="ltr" className={styles.date}>
                          {day.date.slice(5)}
                        </bdi>
                        {day.is_today ? <CopperDot label="اليوم" /> : null}
                      </h2>
                      {entries.length === 0 ? (
                        <p className={styles.free}>يوم بلا مواعيد</p>
                      ) : (
                        <ul className={styles.entries}>
                          {entries.map((entry) => (
                            <li key={`${entry.kind}-${'id' in entry.item ? entry.item.id : entry.item.group.id}-${entry.time}`}>
                              <EntryCard entry={entry} student={perspective === 'student'} />
                            </li>
                          ))}
                        </ul>
                      )}
                    </li>
                  );
                })}
              </ol>
            </>
          )}
        </div>
      </Panel>
    </>
  );
}

function EntryCard({ entry, student }: { entry: Entry; student: boolean }) {
  if (entry.kind === 'meeting') {
    const item = entry.item;
    return (
      <Link to={`/groups/${item.group.id}`} className={cx(styles.entry, styles.meeting)}>
        <span className={styles.entryTime}>
          <UsersRound size={14} strokeWidth={1.75} aria-hidden="true" />
          <bdi dir="ltr">{`${item.start_time}–${item.end_time}`}</bdi>
        </span>
        <span className={styles.entryTitle}>{item.group.name}</span>
        <span className={styles.entryMeta}>
          {item.room_name ? (
            <>
              <MapPin size={12} strokeWidth={1.75} aria-hidden="true" /> {item.room_name}
            </>
          ) : null}
          {student ? ` · ${item.teacher_name}` : ''}
        </span>
      </Link>
    );
  }
  if (entry.kind === 'exam') {
    const item = entry.item;
    return (
      <Link to={student && item.mode === 'online' ? `/exams/${item.id}` : `/groups/${item.group.id}?tab=exams`} className={cx(styles.entry, styles.exam)}>
        <span className={styles.entryTime}>
          <FilePen size={14} strokeWidth={1.75} aria-hidden="true" />
          {item.opens_at ? <bdi dir="ltr">{formatTime(item.opens_at)}</bdi> : 'امتحان'}
        </span>
        <span className={styles.entryTitle}>{item.title}</span>
        <span className={styles.entryMeta}>
          {EXAM_MODE[item.mode]} · {item.group.name}
        </span>
      </Link>
    );
  }
  const item = entry.item;
  return (
    <Link to={`/groups/${item.group.id}?tab=homework`} className={cx(styles.entry, styles.homework)}>
      <span className={styles.entryTime}>
        <ClipboardList size={14} strokeWidth={1.75} aria-hidden="true" />
        آخر موعد <bdi dir="ltr">{formatTime(item.due_at)}</bdi>
      </span>
      <span className={styles.entryTitle}>{item.title}</span>
      <span className={styles.entryMeta}>{item.group.name}</span>
    </Link>
  );
}
