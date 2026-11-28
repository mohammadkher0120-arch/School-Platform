import { useState } from 'react';
import { useQueryAction } from '../../lib/useQueryAction';
import { CircleAlert, Megaphone, Pencil, Pin, Plus, RotateCw, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { announcementsApi } from '../../lib/api/announcements';
import { describeLoadError } from '../../lib/api/messages';
import type { Announcement } from '../../lib/api/types';
import { formatDateTime } from '../../lib/format';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Skeleton, StatusChip, Tag } from '../../components/ui/Display';
import { ConfirmDialog, RowMenu } from '../../components/ui/Records';
import page from '../../components/layout/Page.module.css';
import { AnnouncementDialog } from './AnnouncementDialog';
import styles from './Announcements.module.css';

/** Screen: the institute's announcements and those of the user's groups, pinned first. */
export function AnnouncementsPage() {
  const { can } = useAuth();
  const canPublish = can('announcements.publish');
  const list = useKeyset<Announcement>((afterId, signal) => announcementsApi.page(undefined, afterId, signal), 'announcements');
  const [editing, setEditing] = useState<{ open: boolean; announcement: Announcement | null }>({ open: false, announcement: null });
  const [removing, setRemoving] = useState<Announcement | null>(null);
  useQueryAction('1', () => setEditing({ open: true, announcement: null }), canPublish);

  return (
    <>
      <PageHeader
        title="الإعلانات"
        description="إعلانات المعهد ومجموعاتك."
        breadcrumbs={[{ label: 'الإعلانات' }]}
        actions={canPublish ? <Button icon={Plus} onClick={() => setEditing({ open: true, announcement: null })}>إعلان جديد</Button> : undefined}
      />
      {list.status === 'error' ? (
        <Panel>
          <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الإعلانات" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />
        </Panel>
      ) : list.status === 'loading' ? (
        <Panel>
          <div className={page.stack} aria-hidden="true">
            <Skeleton width="40%" height={20} />
            <Skeleton width="90%" />
            <Skeleton width="80%" />
          </div>
        </Panel>
      ) : list.items.length === 0 ? (
        <Panel>
          <EmptyState icon={Megaphone} title="لا توجد إعلانات بعد." action={canPublish ? <Button icon={Plus} onClick={() => setEditing({ open: true, announcement: null })}>إعلان جديد</Button> : undefined} />
        </Panel>
      ) : (
        <ul className={styles.list} aria-label="الإعلانات">
          {list.items.map((announcement) => (
            <li key={announcement.id}>
              <article className={styles.card} aria-labelledby={`announcement-${announcement.id}`}>
                <header className={page.sectionHeader}>
                  <div className={page.cellStack}>
                    <h2 id={`announcement-${announcement.id}`} className={page.sectionTitle}>
                      {announcement.is_pinned ? <Pin size={18} strokeWidth={1.75} aria-label="مثبّت" className={styles.pin} /> : null}
                      {announcement.title}
                    </h2>
                    <span className={page.secondaryLine}>
                      {announcement.author.name} · <bdi dir="ltr">{formatDateTime(announcement.created_at)}</bdi>
                    </span>
                  </div>
                  <span className={page.actionsRow}>
                    {announcement.is_pinned ? <StatusChip tone="warning" label="مثبّت" /> : null}
                    <Tag>{announcement.group ? announcement.group.name : 'المعهد كله'}</Tag>
                    {announcement.can_manage ? (
                      <RowMenu
                        label={`إجراءات ${announcement.title}`}
                        items={[
                          { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: () => setEditing({ open: true, announcement }) },
                          { key: 'delete', label: 'حذف', icon: Trash2, tone: 'danger', onSelect: () => setRemoving(announcement) },
                        ]}
                      />
                    ) : null}
                  </span>
                </header>
                <p className={page.preserved}>{announcement.body}</p>
              </article>
            </li>
          ))}
        </ul>
      )}
      {list.hasMore ? (
        <div>
          <Button variant="secondary" loading={list.loadingMore} onClick={list.loadMore}>
            حمّل المزيد
          </Button>
        </div>
      ) : null}
      <AnnouncementDialog
        open={editing.open}
        announcement={editing.announcement}
        onClose={() => setEditing({ open: false, announcement: null })}
        onSaved={() => {
          setEditing({ open: false, announcement: null });
          list.reload();
        }}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف الإعلان"
        description={<p>سيُحذف «{removing?.title}».</p>}
        confirmLabel="احذف الإعلان"
        tone="danger"
        successMessage="حُذف الإعلان."
        onConfirm={() => announcementsApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          list.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </>
  );
}
