import { Link } from 'react-router-dom';
import { Bell, ChevronLeft, RotateCw } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { dashboardApi } from '../../lib/api/dashboard';
import { describeLoadError } from '../../lib/api/messages';
import { formatCount } from '../../lib/format';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { Alert, Panel, Skeleton } from '../../components/ui/Display';
import styles from './OverviewPage.module.css';

/** The landing screen: the greeting and the unread count every perspective of GET /api/dashboard carries. */
export function OverviewPage() {
  const { user } = useAuth();
  const dashboard = useResource((signal) => dashboardApi.get(signal), 'dashboard');
  const unread = dashboard.data?.metrics.unread_notifications;

  return (
    <>
      <PageHeader title="لوحة المتابعة" breadcrumbs={[{ label: 'لوحة المتابعة' }]} />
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
                    {unread !== undefined ? <span className={styles.value}>{formatCount(unread)}</span> : <Skeleton width={48} height={24} />}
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
