import { Link } from 'react-router-dom';
import { ChevronLeft, ClipboardList, FilePen } from 'lucide-react';
import { formatLongDate } from '../../lib/format';
import { Skeleton } from '../../components/ui/Display';
import type { TodayData } from './dashboardKit';
import styles from './Dashboard.module.css';

/** The exams and homework deadlines of the rest of the week, by date. */
export function Upcoming({ items, loading, empty }: { items: TodayData['upcoming']; loading: boolean; empty: string }) {
  if (loading)
    return (
      <div className={styles.skeletonRows} aria-hidden="true">
        <Skeleton height={52} />
        <Skeleton height={52} />
      </div>
    );
  if (items.length === 0) return <p className={styles.calm}>{empty}</p>;
  return (
    <ul className={styles.rows}>
      {items.slice(0, 6).map((item) => {
        const Icon = item.kind === 'exam' ? FilePen : ClipboardList;
        return (
          <li key={item.key}>
            <Link to={item.to} className={styles.row}>
              <span className={styles.rowIcon}>
                <Icon size={20} strokeWidth={1.75} aria-hidden="true" />
              </span>
              <span className={styles.rowText}>
                <span className={styles.rowTitle}>{item.title}</span>
                <span className={styles.rowDetail}>
                  {item.kind === 'exam' ? 'امتحان' : 'تسليم وظيفة'} في {item.group}
                </span>
              </span>
              <span className={styles.dateChip}>{formatLongDate(item.date).split('،')[0]}</span>
              <ChevronLeft size={18} strokeWidth={1.75} aria-hidden="true" className={styles.rowChevron} />
            </Link>
          </li>
        );
      })}
    </ul>
  );
}
