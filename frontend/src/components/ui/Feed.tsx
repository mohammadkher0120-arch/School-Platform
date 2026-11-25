import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cx } from '../../lib/cx';
import { CopperDot, Skeleton } from './Display';
import styles from './Feed.module.css';

/** Shared row list for notifications and announcements, so both feeds read the same. */
export function FeedList({ label, children, busy }: { label: string; children: ReactNode; busy?: boolean }) {
  return (
    <ul className={styles.list} aria-label={label} aria-busy={busy || undefined}>
      {children}
    </ul>
  );
}

interface FeedItemProps {
  unread: boolean;
  unreadLabel?: string;
  icon?: LucideIcon;
  title: string;
  body: ReactNode;
  /** Date/time and other metadata (LTR-isolated by the caller). */
  meta: ReactNode;
  tags?: ReactNode;
  action?: ReactNode;
}

export function FeedItem({ unread, unreadLabel = 'غير مقروء', icon: Icon, title, body, meta, tags, action }: FeedItemProps) {
  return (
    <li className={cx(styles.item, unread && styles.unread)}>
      <span className={styles.marker}>{unread ? <CopperDot label={unreadLabel} /> : null}</span>
      {Icon ? <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} /> : null}
      <div className={styles.content}>
        <h3 className={styles.title}>{title}</h3>
        <div className={styles.body}>{body}</div>
      </div>
      <div className={styles.side}>
        {tags ? <div className={styles.tags}>{tags}</div> : null}
        <div className={styles.meta}>{meta}</div>
        {/* The slot stays when the row has no action, so dates line up across rows. */}
        {action !== undefined ? <div className={styles.action}>{action}</div> : null}
      </div>
    </li>
  );
}

export function FeedSkeleton({ rows = 4 }: { rows?: number }) {
  return (
    <ul className={styles.list} aria-hidden="true">
      {Array.from({ length: rows }, (_, index) => (
        <li key={index} className={styles.item}>
          <span className={styles.marker} />
          <div className={styles.content}>
            <Skeleton width={`${40 + ((index * 13) % 25)}%`} height={16} />
            <Skeleton width="85%" />
            <Skeleton width="60%" />
          </div>
          <div className={styles.side}>
            <Skeleton width={96} />
          </div>
        </li>
      ))}
    </ul>
  );
}
