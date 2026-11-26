import { useEffect, useMemo, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ChevronRight, CircleAlert, MessageCirclePlus, MessagesSquare, RotateCw, UserRound, UsersRound } from 'lucide-react';
import { roleLabel, useAuth } from '../../app/auth';
import { chatApi } from '../../lib/api/chat';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { Conversation, UserAccount } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { formatDate, formatTime, todayIso } from '../../lib/format';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useResource } from '../../lib/useKeyset';
import { useBreakpoint } from '../../lib/useMediaQuery';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { CopperDot, EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { ChatThread } from './ChatThread';
import styles from './MessagesPage.module.css';

/** How often the inbox refreshes its unread counts while the page is open. */
const INBOX_POLL_MS = 15000;

/** Screen: every conversation of the user, the open one beside the list, and starting a direct conversation. */
export function MessagesPage() {
  const params = useParams();
  const selectedId = params.conversationId ? Number(params.conversationId) : null;
  const { can, perspective } = useAuth();
  const navigate = useNavigate();
  const mobile = useBreakpoint() === 'mobile';
  const inbox = useResource((signal) => chatApi.inbox(signal), 'inbox');
  const [starting, setStarting] = useState(false);
  const { reload } = inbox;

  useEffect(() => {
    const timer = window.setInterval(() => {
      if (!document.hidden) reload();
    }, INBOX_POLL_MS);
    return () => window.clearInterval(timer);
  }, [reload]);

  const conversations = inbox.data ?? [];
  const selected = conversations.find((conversation) => conversation.id === selectedId) ?? null;
  const showList = !mobile || selectedId === null;
  const showThread = !mobile || selectedId !== null;

  return (
    <>
      <PageHeader
        title="الرسائل"
        description="دردشة مجموعاتك ومحادثاتك المباشرة."
        breadcrumbs={[{ label: 'الرسائل' }]}
        actions={can('chat.use') ? <Button icon={MessageCirclePlus} onClick={() => setStarting(true)}>محادثة جديدة</Button> : undefined}
      />
      <div className={styles.layout}>
        {showList ? (
          <Panel padding="flush">
            <nav aria-label="المحادثات" className={styles.inbox}>
              {inbox.status === 'error' && !inbox.data ? (
                <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل المحادثات" description={describeLoadError(inbox.error)} action={<Button variant="secondary" icon={RotateCw} onClick={inbox.reload}>إعادة المحاولة</Button>} />
              ) : !inbox.data ? (
                <div className={styles.inboxLoading} aria-hidden="true">
                  {[0, 1, 2].map((index) => (
                    <Skeleton key={index} width="90%" height={40} />
                  ))}
                </div>
              ) : conversations.length === 0 ? (
                <EmptyState
                  icon={MessagesSquare}
                  title="لا توجد محادثات بعد."
                  description={perspective === 'admin' ? 'افتح دردشة أي مجموعة من صفحتها، أو ابدأ محادثة مباشرة.' : 'ستظهر هنا دردشة كل مجموعة تنضم إليها.'}
                />
              ) : (
                <ul className={styles.list}>
                  {conversations.map((conversation) => (
                    <InboxLine key={conversation.id} conversation={conversation} selected={conversation.id === selectedId} />
                  ))}
                </ul>
              )}
            </nav>
          </Panel>
        ) : null}
        {showThread ? (
          <Panel>
            {selected ? (
              <div className={page.stack}>
                <div className={page.sectionHeader}>
                  <div className={page.actionsRow}>
                    {mobile ? <Button variant="ghost" icon={ChevronRight} onClick={() => navigate('/messages')}>المحادثات</Button> : null}
                    <h2 className={page.sectionTitle}>{selected.title}</h2>
                  </div>
                  {selected.type === 'group' && selected.group_id ? (
                    <Link to={`/groups/${selected.group_id}`} className={page.link}>
                      صفحة المجموعة
                    </Link>
                  ) : null}
                </div>
                <ChatThread conversationId={selected.id} canModerate={selected.type === 'group' && (can('chat.moderate') || perspective === 'teacher')} onActivity={inbox.reload} />
              </div>
            ) : selectedId !== null && inbox.data ? (
              <EmptyState icon={CircleAlert} title="لم نجد هذه المحادثة." description="ربما لم تعد مشاركاً فيها." />
            ) : (
              <EmptyState icon={MessagesSquare} title="اختر محادثة لعرضها." />
            )}
          </Panel>
        ) : null}
      </div>
      <NewConversationDialog
        open={starting}
        onClose={() => setStarting(false)}
        onOpened={(conversation) => {
          setStarting(false);
          inbox.reload();
          navigate(`/messages/${conversation.id}`);
        }}
      />
    </>
  );
}

function InboxLine({ conversation, selected }: { conversation: Conversation; selected: boolean }) {
  const last = conversation.last_message;
  const unread = conversation.unread_count > 0;
  const Icon = conversation.type === 'group' ? UsersRound : UserRound;
  const day = last ? formatDate(last.created_at) : '';
  const preview = last ? (last.is_deleted ? 'حُذفت هذه الرسالة.' : `${last.sender?.name ?? ''}: ${last.body ?? ''}`) : 'لا توجد رسائل بعد.';

  return (
    <li>
      <Link to={`/messages/${conversation.id}`} className={cx(styles.line, selected && styles.selected)} aria-current={selected ? 'page' : undefined}>
        <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
        <span className={styles.lineText}>
          <span className={styles.title}>{conversation.title}</span>
          <span className={styles.preview}>{preview}</span>
        </span>
        <span className={styles.side}>
          {last ? <bdi dir="ltr" className={styles.time}>{day === todayIso() ? formatTime(last.created_at) : day}</bdi> : null}
          {unread ? (
            <span className={styles.unread}>
              <CopperDot label={`${conversation.unread_count} غير مقروءة`} />
              <bdi dir="ltr">{conversation.unread_count}</bdi>
            </span>
          ) : null}
        </span>
      </Link>
    </li>
  );
}

function NewConversationDialog({ open, onClose, onOpened }: { open: boolean; onClose: () => void; onOpened: (conversation: Conversation) => void }) {
  const toast = useToast();
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const contacts = useResource((signal) => (open ? chatApi.contacts(query || undefined, signal) : Promise.resolve([])), `contacts-${open}-${query}`);
  const [opening, setOpening] = useState<number | null>(null);
  const people = useMemo(() => contacts.data ?? [], [contacts.data]);

  const start = async (person: UserAccount) => {
    setOpening(person.id);
    try {
      onOpened(await chatApi.openDirect(person.id));
      clear();
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر فتح المحادثة. أعد المحاولة.'));
    } finally {
      setOpening(null);
    }
  };

  return (
    <Dialog
      open={open}
      title="محادثة جديدة"
      description="يمكنك مراسلة أساتذة مجموعاتك أو طلابها والإدارة."
      onClose={() => {
        clear();
        onClose();
      }}
    >
      <div className={page.stack}>
        <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث بالاسم" aria-label="ابحث بالاسم" maxLength={100} />
        {contacts.status === 'error' ? (
          <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الأسماء" description={describeLoadError(contacts.error)} action={<Button variant="secondary" icon={RotateCw} onClick={contacts.reload}>إعادة المحاولة</Button>} />
        ) : contacts.status === 'loading' ? (
          <div className={styles.inboxLoading} aria-hidden="true">
            <Skeleton width="80%" height={32} />
            <Skeleton width="70%" height={32} />
          </div>
        ) : people.length === 0 ? (
          <EmptyState icon={UserRound} title={query ? 'لا توجد أسماء مطابقة.' : 'لا يوجد أشخاص يمكنك مراسلتهم حالياً.'} />
        ) : (
          <ul className={styles.list}>
            {people.map((person) => (
              <li key={person.id}>
                <button type="button" className={styles.line} onClick={() => void start(person)} disabled={opening !== null} aria-busy={opening === person.id || undefined}>
                  <UserRound size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
                  <span className={styles.lineText}>
                    <span className={styles.title}>{person.name}</span>
                    <span className={styles.preview}>{roleLabel(person.roles ?? [])}</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </Dialog>
  );
}
