import type { Group, Weekday } from '../../../lib/api/types';
import { cx } from '../../../lib/cx';
import { todayIso } from '../../../lib/format';
import styles from './Hub.module.css';

/* The institute week runs Saturday to Friday. */
const WEEK: ReadonlyArray<{ value: Weekday; short: string; label: string }> = [
  { value: 'sat', short: 'سبت', label: 'السبت' },
  { value: 'sun', short: 'أحد', label: 'الأحد' },
  { value: 'mon', short: 'اثنين', label: 'الاثنين' },
  { value: 'tue', short: 'ثلاثاء', label: 'الثلاثاء' },
  { value: 'wed', short: 'أربعاء', label: 'الأربعاء' },
  { value: 'thu', short: 'خميس', label: 'الخميس' },
  { value: 'fri', short: 'جمعة', label: 'الجمعة' },
];
const BY_UTC_DAY: Weekday[] = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

function weekdayOf(isoDate: string): Weekday {
  const [year, month, day] = isoDate.split('-').map(Number);
  return BY_UTC_DAY[new Date(Date.UTC(year!, month! - 1, day!)).getUTCDay()]!;
}

function daysBetween(from: string, to: string): number {
  return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);
}

/** A bar with its meaning in words for assistive technology. */
function Meter({ value, label }: { value: number; label: string }) {
  const clamped = Math.min(1, Math.max(0, value));
  return (
    <span className={styles.meter} role="img" aria-label={label}>
      <span className={styles.meterFill} style={{ inlineSize: `${clamped * 100}%` }} />
    </span>
  );
}

/**
 * The group at a glance under its title: the meeting days on the institute week (today marked by the copper dot),
 * the time and room, how far the course has run, and how full it is.
 */
export function GroupFacts({ group }: { group: Group }) {
  const today = todayIso();
  const todayDay = weekdayOf(today);
  const total = Math.max(1, daysBetween(group.start_date, group.end_date));
  const elapsed = Math.min(total, Math.max(0, daysBetween(group.start_date, today)));
  const progress = elapsed / total;
  const enrolled = group.active_enrollments_count ?? 0;
  const meetsToday = group.schedule_days.includes(todayDay) && today >= group.start_date && today <= group.end_date;

  return (
    <dl className={styles.facts}>
      <div className={cx(styles.fact, styles.factWide)}>
        <dt>أيام اللقاء</dt>
        <dd>
          <ol className={styles.week} aria-label={`تجتمع ${WEEK.filter((day) => group.schedule_days.includes(day.value)).map((day) => day.label).join('، ')}`}>
            {WEEK.map((day) => {
              const meets = group.schedule_days.includes(day.value);
              const isToday = day.value === todayDay;
              return (
                <li key={day.value} className={cx(styles.day, meets && styles.dayOn)} aria-hidden="true">
                  <span>{day.short}</span>
                  {isToday ? <span className={styles.todayDot} /> : null}
                </li>
              );
            })}
          </ol>
          {meetsToday ? <span className={styles.factNote}>تجتمع اليوم</span> : null}
        </dd>
      </div>
      <div className={styles.fact}>
        <dt>الوقت والقاعة</dt>
        <dd>
          <bdi dir="ltr" className={styles.factValue}>
            {group.start_time.slice(0, 5)}–{group.end_time.slice(0, 5)}
          </bdi>
          <span className={styles.factNote}>{group.room_name ?? 'بلا قاعة محددة'}</span>
        </dd>
      </div>
      <div className={styles.fact}>
        <dt>الفترة</dt>
        <dd>
          <span className={styles.factLine}>
            <span className={styles.factNote}>من</span> <bdi dir="ltr">{group.start_date}</bdi>
          </span>
          <span className={styles.factLine}>
            <span className={styles.factNote}>إلى</span> <bdi dir="ltr">{group.end_date}</bdi>
          </span>
          <Meter value={progress} label={`مضى ${Math.round(progress * 100)}% من مدة الدورة`} />
          <span className={styles.factNote}>
            {today < group.start_date ? 'لم تبدأ بعد' : today > group.end_date ? 'انتهت الفترة' : `مضى ${Math.round(progress * 100)}% من المدة`}
          </span>
        </dd>
      </div>
      <div className={styles.fact}>
        <dt>المقاعد</dt>
        <dd>
          <bdi dir="ltr" className={styles.factValue}>
            {enrolled} / {group.capacity}
          </bdi>
          <Meter value={group.capacity > 0 ? enrolled / group.capacity : 0} label={`${enrolled} من ${group.capacity} مقعداً مشغولة`} />
          <span className={styles.factNote}>{enrolled >= group.capacity ? 'ممتلئة' : `${group.capacity - enrolled} مقاعد متاحة`}</span>
        </dd>
      </div>
    </dl>
  );
}
