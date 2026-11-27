import { Link } from 'react-router-dom';
import { Pin } from 'lucide-react';
import { announcementsApi } from '../../lib/api/announcements';
import { formatDate } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import page from '../../components/layout/Page.module.css';
import styles from './Announcements.module.css';

/** The three latest announcements (pinned first) for the dashboard; nothing when there are none or they fail to load. */
export function LatestAnnouncements() {
  const latest = useResource((signal) => announcementsApi.page(undefined, null, signal), 'latest-announcements');
  const items = (latest.data?.data ?? []).slice(0, 3);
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
    </section>
  );
}
