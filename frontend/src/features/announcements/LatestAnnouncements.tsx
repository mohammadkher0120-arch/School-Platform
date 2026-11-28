import { Link } from 'react-router-dom';
import { Pin } from 'lucide-react';
import { announcementsApi } from '../../lib/api/announcements';
import type { Announcement } from '../../lib/api/types';
import { formatDate } from '../../lib/format';
import { Skeleton } from '../../components/ui/Display';
import { useResource } from '../../lib/useKeyset';
import page from '../../components/layout/Page.module.css';
import styles from './Announcements.module.css';

/**
 * The three latest announcements (pinned first) for the dashboard. On its own it renders a titled section and nothing
 * when there are none; `bare` renders only the list (inside a dashboard tile) and says plainly when there is none.
 */
export function LatestAnnouncements({ bare = false }: { bare?: boolean }) {
  const latest = useResource((signal) => announcementsApi.page(undefined, null, signal), 'latest-announcements');
  const items = (latest.data?.data ?? []).slice(0, 3);
  if (bare) {
    if (latest.status === 'loading' && !latest.data) return <Skeleton height={96} />;
    if (items.length === 0) return <p className={page.secondaryLine}>{latest.status === 'error' ? 'تعذّر تحميل الإعلانات.' : 'لا إعلانات منشورة بعد.'}</p>;
    return <AnnouncementList items={items} />;
  }
  if (items.length === 0) return null;

  return (
    <section className={page.stack} aria-labelledby="latest-announcements">
      <div className={page.sectionHeader}>
        <h2 id="latest-announcements" className={page.sectionTitle}>
          آخر الإعلانات
        </h2>
        <Link to="/announcements" className={page.link}>
          كل الإعلانات
        </Link>
      </div>
      <AnnouncementList items={items} />
    </section>
  );
}

function AnnouncementList({ items }: { items: Announcement[] }) {
  return (
    <ul className={styles.latest}>
      {items.map((announcement) => (
        <li key={announcement.id} className={styles.latestItem}>
          <span className={page.actionsRow}>
            {announcement.is_pinned ? <Pin size={14} strokeWidth={1.75} aria-label="مثبّت" /> : null}
            <strong>{announcement.title}</strong>
          </span>
          <span className={styles.excerpt}>{announcement.body}</span>
          <span className={page.secondaryLine}>
            {announcement.group ? announcement.group.name : 'المعهد كله'} · <bdi dir="ltr">{formatDate(announcement.created_at)}</bdi>
          </span>
        </li>
      ))}
    </ul>
  );
}
