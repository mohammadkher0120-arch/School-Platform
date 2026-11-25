import { useLayoutEffect, useRef, useState } from 'react';
import { ChevronDown, ChevronUp, CircleAlert, Megaphone, RotateCw } from 'lucide-react';
import { api, type Envelope, type Page } from '../../lib/api/client';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { FeedAnnouncement } from '../../lib/api/types';
import { formatDate, formatTime } from '../../lib/format';
import { useGradeNames } from '../../lib/useGradeNames';
import { useKeyset } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Tag } from '../../components/ui/Display';
import { FeedItem, FeedList, FeedSkeleton } from '../../components/ui/Feed';
import { useToast } from '../../components/ui/Toast';
import styles from './AnnouncementsPage.module.css';

function audienceLabel(item: FeedAnnouncement, grades: Map<string, string>): string {
  switch (item.audience) {
    case 'school':
      return 'جميع أفراد المدرسة';
    case 'guardians':
      return 'أولياء الأمور';
    case 'grade_level':
      return (item.grade_level_id && grades.get(item.grade_level_id)) || 'صف دراسي';
    case 'class_section':
      return 'شعبة دراسية';
    default:
      return 'غير معروف';
  }
}

/** Body clamped to two lines with «عرض المزيد»; expanding an unread announcement marks it read. */
function AnnouncementBody({ text, onExpand }: { text: string; onExpand: () => void }) {
  const ref = useRef<HTMLParagraphElement>(null);
  const [expanded, setExpanded] = useState(false);
  const [overflowing, setOverflowing] = useState(false);

  useLayoutEffect(() => {
    const element = ref.current;
    if (!element) return;
    const measure = () => setOverflowing(element.scrollHeight > element.clientHeight + 1);
    measure();
    const observer = new ResizeObserver(measure);
    observer.observe(element);
    return () => observer.disconnect();
  }, [text]);

  return (
    <div className={styles.bodyWrap}>
      <p ref={ref} className={expanded ? styles.bodyFull : styles.bodyClamped}>
        {text}
      </p>
      {overflowing || expanded ? (
        <button
          type="button"
          className={styles.more}
          aria-expanded={expanded}
          onClick={() => {
            setExpanded((value) => !value);
            if (!expanded) onExpand();
          }}
        >
          {expanded ? <ChevronUp size={16} strokeWidth={1.75} aria-hidden="true" /> : <ChevronDown size={16} strokeWidth={1.75} aria-hidden="true" />}
          {expanded ? 'عرض أقل' : 'عرض المزيد'}
        </button>
      ) : null}
    </div>
  );
}

/** Screen 06 — announcements that currently reach the signed-in user (GET /api/announcements, read). */
export function AnnouncementsPage() {
  const toast = useToast();
  const grades = useGradeNames();
  const [pending, setPending] = useState<Record<string, boolean>>({});
  const list = useKeyset<FeedAnnouncement>(
    (afterId, signal) => api.get<Page<FeedAnnouncement>>('/api/announcements', { after_id: afterId ?? undefined }, signal),
    'feed',
  );

  const markRead = async (item: FeedAnnouncement) => {
    if (item.is_read || pending[item.id]) return;
    setPending((current) => ({ ...current, [item.id]: true }));
    try {
      const response = await api.post<Envelope<FeedAnnouncement>>(`/api/announcements/${encodeURIComponent(item.id)}/read`);
      list.update((items) => items.map((entry) => (entry.id === item.id ? response.data : entry)));
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تحديد الإعلان كمقروء. أعد المحاولة.'));
    } finally {
      setPending((current) => {
        const next = { ...current };
        delete next[item.id];
        return next;
      });
    }
  };

  let content;
  if (list.status === 'loading') content = <FeedSkeleton />;
  else if (list.status === 'error')
    content = (
      <EmptyState
        tone="error"
        icon={CircleAlert}
        title="تعذّر تحميل الإعلانات"
        description={describeLoadError(list.error)}
        action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>}
      />
    );
  else if (list.items.length === 0)
    content = <EmptyState icon={Megaphone} title="لا توجد إعلانات حالياً" description="ستظهر هنا الإعلانات الجديدة التي تنشرها إدارة المدرسة والموجهة إليك." />;
  else
    content = (
      <>
        <FeedList label="الإعلانات">
          {list.items.map((item) => (
            <FeedItem
              key={item.id}
              unread={!item.is_read}
              title={item.title}
              body={<AnnouncementBody text={item.body} onExpand={() => markRead(item)} />}
              tags={<Tag>{audienceLabel(item, grades)}</Tag>}
              meta={
                <>
                  <span className="ltr">{formatDate(item.publish_at)}</span>
                  <span aria-hidden="true">·</span>
                  <span className="ltr">{formatTime(item.publish_at)}</span>
                  {!item.is_read ? (
                    <>
                      <span aria-hidden="true">·</span>
                      <span className={styles.unreadText}>غير مقروء</span>
                    </>
                  ) : null}
                </>
              }
              action={
                !item.is_read ? (
                  <button type="button" className={styles.more} onClick={() => markRead(item)} disabled={pending[item.id]} aria-busy={pending[item.id] || undefined}>
                    تحديد كمقروء
                  </button>
                ) : null
              }
            />
          ))}
        </FeedList>
        {list.hasMore || list.loadMoreError ? (
          <div className={styles.footer}>
            {list.loadMoreError ? (
              <p className={styles.loadError} role="alert">
                تعذّر تحميل المزيد. الإعلانات المعروضة ما زالت صحيحة.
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

  return (
    <>
      <PageHeader title="الإعلانات" description="اطّلع على الإعلانات والتحديثات الرسمية الصادرة عن إدارة المدرسة." breadcrumbs={[{ label: 'الإعلانات' }]} />
      <Panel>{content}</Panel>
    </>
  );
}
