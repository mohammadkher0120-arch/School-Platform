import { useState } from 'react';
import { isolateLtr } from '../../lib/bidi';
import { Bell, Check, CheckCheck, ChevronLeft, CircleAlert, RotateCw } from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import { useShellData } from '../../app/shell-data';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { AppNotification } from '../../lib/api/types';
import { formatDate, formatTime } from '../../lib/format';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel } from '../../components/ui/Display';
import { FeedItem, FeedList, FeedSkeleton } from '../../components/ui/Feed';
import { Tabs } from '../../components/ui/Tabs';
import { useToast } from '../../components/ui/Toast';
import { notificationsApi, type NotificationFilter } from '../../lib/api/notifications';
import { notificationIcon, notificationTarget } from './notificationMeta';
import styles from './NotificationsPage.module.css';

/** The signed-in user's notifications (docs/api/01: list, read, read-all), each linking to what it announces. */
export function NotificationsPage() {
  const { unreadNotifications, refreshUnread } = useShellData();
  const toast = useToast();
  const navigate = useNavigate();
  const [filter, setFilter] = useState<NotificationFilter>('all');
  const [pending, setPending] = useState<Record<number, boolean>>({});
  const [markingAll, setMarkingAll] = useState(false);
  const list = useKeyset<AppNotification>((afterId, signal) => notificationsApi.page(filter, afterId, signal), filter);

  const unread = unreadNotifications ?? list.items.filter((item) => !item.read_at).length;

  const markOne = async (notification: AppNotification) => {
    setPending((current) => ({ ...current, [notification.id]: true }));
    try {
      const updated = await notificationsApi.markRead(notification.id);
      list.update((items) =>
        filter === 'unread' ? items.filter((item) => item.id !== notification.id) : items.map((item) => (item.id === notification.id ? updated : item)),
      );
      refreshUnread();
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تحديد الإشعار كمقروء. أعد المحاولة.'));
    } finally {
      setPending((current) => {
        const next = { ...current };
        delete next[notification.id];
        return next;
      });
    }
  };

  const markAll = async () => {
    setMarkingAll(true);
    try {
      await notificationsApi.markAllRead();
      refreshUnread();
      list.reload();
      toast.show('success', 'حُدّدت جميع الإشعارات كمقروءة.');
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تحديد الإشعارات كمقروءة. أعد المحاولة.'));
    } finally {
      setMarkingAll(false);
    }
  };

  let content;
  if (list.status === 'loading') {
    content = <FeedSkeleton />;
  } else if (list.status === 'error') {
    content = (
      <EmptyState
        tone="error"
        icon={CircleAlert}
        title="تعذّر تحميل الإشعارات"
        description={describeLoadError(list.error)}
        action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
      />
    );
  } else if (list.items.length === 0) {
    content =
      filter === 'unread' ? (
        <EmptyState
          icon={CheckCheck}
          title="لا توجد إشعارات غير مقروءة"
          description="قرأت جميع إشعاراتك."
          action={<Button variant="secondary" onClick={() => setFilter('all')}>عرض جميع الإشعارات</Button>}
        />
      ) : (
        <EmptyState icon={Bell} title="لا توجد إشعارات بعد" description="ستظهر هنا إشعارات المحاضرات والوظائف والحضور والدرجات والفواتير." />
      );
  } else {
    content = (
      <>
        <FeedList label="الإشعارات">
          {list.items.map((item) => {
            const isUnread = !item.read_at;
            return (
              <FeedItem
                key={item.id}
                unread={isUnread}
                icon={notificationIcon(item.type)}
                title={item.title}
                body={isolateLtr(item.body)}
                meta={
                  <span className={styles.when}>
                    <span className="ltr">{formatDate(item.created_at)}</span>
                    <span className="ltr">{formatTime(item.created_at)}</span>
                  </span>
                }
                action={
                  <span className={styles.actions}>
                    {isUnread ? (
                      <Button variant="secondary" icon={Check} loading={pending[item.id]} onClick={() => markOne(item)} aria-label={`تحديد «${item.title}» كمقروء`}>
                        تحديد كمقروء
                      </Button>
                    ) : null}
                    {notificationTarget(item) ? (
                      <Button variant="ghost" trailingIcon={ChevronLeft} onClick={() => navigate(notificationTarget(item) ?? '/')} aria-label={`فتح «${item.title}»`}>
                        فتح
                      </Button>
                    ) : null}
                  </span>
                }
              />
            );
          })}
        </FeedList>
        {list.hasMore || list.loadMoreError ? (
          <div className={styles.footer}>
            {list.loadMoreError ? (
              <p className={styles.loadError} role="alert">
                تعذّر تحميل المزيد. الإشعارات المعروضة ما زالت صحيحة.
              </p>
            ) : null}
            {list.hasMore ? (
              <Button variant="secondary" icon={list.loadMoreError ? RotateCw : undefined} loading={list.loadingMore} onClick={list.loadMore}>
                {list.loadMoreError ? 'إعادة المحاولة' : 'تحميل المزيد'}
              </Button>
            ) : null}
          </div>
        ) : null}
      </>
    );
  }

  return (
    <>
      <PageHeader
        title="الإشعارات"
        description="تابع الإشعارات المتعلقة بمجموعاتك ووظائفك وحسابك."
        breadcrumbs={[{ label: 'الإشعارات' }]}
        actions={
          <Button variant="secondary" icon={CheckCheck} onClick={markAll} loading={markingAll} disabled={unread === 0}>
            تحديد الكل كمقروء
          </Button>
        }
      />
      <Panel>
        <div className={styles.stack}>
          <Tabs
            label="تصفية الإشعارات"
            idPrefix="notifications"
            value={filter}
            onChange={setFilter}
            items={[
              { key: 'all', label: 'جميع الإشعارات' },
              { key: 'unread', label: 'غير المقروءة', count: unreadNotifications },
            ]}
          />
          <div id="notifications-panel" role="tabpanel" aria-labelledby={`notifications-tab-${filter}`}>
            {content}
          </div>
        </div>
      </Panel>
    </>
  );
}
