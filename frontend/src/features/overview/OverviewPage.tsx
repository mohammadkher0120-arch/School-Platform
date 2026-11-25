import { Link } from 'react-router-dom';
import { Bell, ChevronLeft, Megaphone, RotateCw } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, type Envelope } from '../../lib/api/client';
import type { DashboardData } from '../../lib/api/types';
import { describeLoadError } from '../../lib/api/messages';
import { formatCount } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { Alert, Panel, Skeleton } from '../../components/ui/Display';
import styles from './OverviewPage.module.css';

/**
 * Overview at the shell stage: the greeting and the `me` block of GET /api/dashboard (every role has it).
 * The full dashboard waits for its approved reference screen (shell README: no dashboard at this stage).
 */
export function OverviewPage() {
  const { user } = useAuth();
  const dashboard = useResource((signal) => api.get<Envelope<DashboardData>>('/api/dashboard', undefined, signal).then((response) => response.data), 'dashboard');
  const me = dashboard.data?.sections.me;

  return (
    <>
      <PageHeader title="نظرة عامة" breadcrumbs={[{ label: 'نظرة عامة' }]} />
      <Panel titleId="overview-greeting" labelledBy="overview-greeting">
        <div className={styles.body}>
          <p id="overview-greeting" className={styles.greeting}>
            مرحباً، {user?.name}
          </p>
          {dashboard.status === 'error' ? (
            <Alert tone="error" action={<Button variant="secondary" icon={RotateCw} onClick={dashboard.reload}>إعادة المحاولة</Button>}>
              {describeLoadError(dashboard.error)}
            </Alert>
          ) : (
            <ul className={styles.links} aria-busy={dashboard.status === 'loading' || undefined}>
              <li>
                <Link to="/notifications" className={styles.link}>
                  <Bell size={24} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
                  <span className={styles.linkText}>
                    <span className={styles.linkLabel}>الإشعارات غير المقروءة</span>
                    {me ? <span className={styles.value}>{formatCount(me.unread_notifications)}</span> : <Skeleton width={48} height={24} />}
                  </span>
                  <ChevronLeft size={20} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} />
                </Link>
              </li>
              <li>
                <Link to="/announcements" className={styles.link}>
                  <Megaphone size={24} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
                  <span className={styles.linkText}>
                    <span className={styles.linkLabel}>الإعلانات غير المقروءة</span>
                    {me ? <span className={styles.value}>{formatCount(me.unread_announcements)}</span> : <Skeleton width={48} height={24} />}
                  </span>
                  <ChevronLeft size={20} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} />
                </Link>
              </li>
            </ul>
          )}
        </div>
      </Panel>
    </>
  );
}
