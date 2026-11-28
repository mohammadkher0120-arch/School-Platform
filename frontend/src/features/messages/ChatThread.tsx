import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { CircleAlert, MessagesSquare, RotateCw, Trash2 } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { chatApi } from '../../lib/api/chat';
import { isAbort } from '../../lib/api/client';
import { describeError, describeLoadError } from '../../lib/api/messages';
import type { ChatMessage } from '../../lib/api/types';
import { formatDate, formatLongDate, formatTime, todayIso } from '../../lib/format';
import { Button, IconButton } from '../../components/ui/Button';
import { ChatBubble, MessageComposer, MessageList } from '../../components/ui/Chat';
import { EmptyState, Skeleton } from '../../components/ui/Display';
import { ConfirmDialog } from '../../components/ui/Records';
import { useToast } from '../../components/ui/Toast';
import styles from './ChatThread.module.css';

/** How often an open conversation asks for new messages (docs/api/05: polled, no push channel yet). */
const POLL_MS = 5000;
const MAX_LENGTH = 4000;

interface ChatThreadProps {
  conversationId: number;
  /** The group's teacher and the administration may remove anyone's message in a group room. */
  canModerate: boolean;
  /** Called after the read marker moved or a message was sent, so an inbox can refresh its counts and previews. */
  onActivity?: () => void;
  /** Disables writing with an explanation (a direct conversation whose pairing no longer holds). */
  readOnlyReason?: string | null;
}

/**
 * One conversation: history paged backwards, new messages polled forwards, sending, read markers and removal.
 */
export function ChatThread({ conversationId, canModerate, onActivity, readOnlyReason = null }: ChatThreadProps) {
  const { user } = useAuth();
  const toast = useToast();
  const [messages, setMessages] = useState<ChatMessage[]>([]);
  const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
  const [error, setError] = useState<unknown>(null);
  const [olderCursor, setOlderCursor] = useState<number | null>(null);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [removing, setRemoving] = useState<ChatMessage | null>(null);
  const [generation, setGeneration] = useState(0);
  const scrollerRef = useRef<HTMLDivElement>(null);
  const lastIdRef = useRef<number | null>(null);
  const stickToBottom = useRef(true);
  const onActivityRef = useRef(onActivity);
  onActivityRef.current = onActivity;

  const markRead = useCallback(
    (messageId: number) => {
      chatApi
        .markRead(conversationId, messageId)
        .then(() => onActivityRef.current?.())
        .catch(() => {
          // The marker moves again with the next message; a failure here changes nothing the user sees.
        });
    },
    [conversationId],
  );

  const append = useCallback((incoming: ChatMessage[]) => {
    if (incoming.length === 0) return;
    setMessages((current) => {
      const known = new Set(current.map((message) => message.id));
      const merged = [...current, ...incoming.filter((message) => !known.has(message.id))];
      lastIdRef.current = merged.at(-1)?.id ?? lastIdRef.current;
      return merged;
    });
  }, []);

  // First page, then polling for anything newer while the tab is visible.
  useEffect(() => {
    const controller = new AbortController();
    setStatus('loading');
    setMessages([]);
    lastIdRef.current = null;
    stickToBottom.current = true;
    chatApi
      .messages(conversationId, null, controller.signal)
      .then((page) => {
        setMessages(page.data);
        lastIdRef.current = page.data.at(-1)?.id ?? null;
        setOlderCursor(page.meta.next_before_id);
        setStatus('ready');
        if (lastIdRef.current !== null) markRead(lastIdRef.current);
      })
      .catch((reason: unknown) => {
        if (isAbort(reason)) return;
        setError(reason);
        setStatus('error');
      });

    const timer = window.setInterval(() => {
      if (document.hidden || lastIdRef.current === null) return;
      chatApi
        .messages(conversationId, { after_id: lastIdRef.current }, controller.signal)
        .then((page) => {
          if (page.data.length === 0) return;
          append(page.data);
          if (page.data.some((message) => message.sender?.id !== user?.id)) markRead(page.data.at(-1)!.id);
        })
        .catch(() => {
          // A missed poll is retried by the next one.
        });
    }, POLL_MS);

    return () => {
      controller.abort();
      window.clearInterval(timer);
    };
  }, [conversationId, generation, append, markRead, user?.id]);

  // Follow new messages when the reader is already at the bottom.
  useLayoutEffect(() => {
    const scroller = scrollerRef.current;
    if (scroller && stickToBottom.current) scroller.scrollTop = scroller.scrollHeight;
  }, [messages]);

  const loadOlder = async () => {
    if (olderCursor === null || loadingOlder) return;
    setLoadingOlder(true);
    const scroller = scrollerRef.current;
    const previousHeight = scroller?.scrollHeight ?? 0;
    try {
      const page = await chatApi.messages(conversationId, { before_id: olderCursor });
      stickToBottom.current = false;
      setMessages((current) => [...page.data, ...current]);
      setOlderCursor(page.meta.next_before_id);
      // Keep the reader on the message they were looking at.
      window.requestAnimationFrame(() => {
        if (scroller) scroller.scrollTop = scroller.scrollHeight - previousHeight;
      });
    } catch (reason) {
      toast.show('error', describeError(reason, 'تعذّر تحميل الرسائل الأقدم. أعد المحاولة.'));
    } finally {
      setLoadingOlder(false);
    }
  };

  const send = async (body: string): Promise<boolean> => {
    try {
      const message = await chatApi.send(conversationId, body);
      stickToBottom.current = true;
      append([message]);
      onActivityRef.current?.();
      return true;
    } catch (reason) {
      toast.show('error', describeError(reason, 'تعذّر إرسال الرسالة. أعد المحاولة.'));
      return false;
    }
  };

  const onScroll = () => {
    const scroller = scrollerRef.current;
    if (scroller) stickToBottom.current = scroller.scrollHeight - scroller.scrollTop - scroller.clientHeight < 80;
  };

  if (status === 'error') {
    return (
      <EmptyState
        tone="error"
        icon={CircleAlert}
        title="تعذّر تحميل المحادثة"
        description={describeLoadError(error)}
        action={<Button variant="secondary" icon={RotateCw} onClick={() => setGeneration((value) => value + 1)}>إعادة المحاولة</Button>}
      />
    );
  }

  const today = todayIso();

  return (
    <div className={styles.thread}>
      <div ref={scrollerRef} className={styles.scroller} onScroll={onScroll} aria-live="polite" aria-busy={status === 'loading' || undefined} data-lenis-prevent>
        {olderCursor !== null ? (
          <div className={styles.older}>
            <Button variant="ghost" loading={loadingOlder} onClick={() => void loadOlder()}>
              الرسائل الأقدم
            </Button>
          </div>
        ) : null}
        {status === 'loading' ? (
          <div className={styles.loading} aria-hidden="true">
            <Skeleton width="45%" height={40} />
            <Skeleton width="60%" height={40} />
            <Skeleton width="35%" height={40} />
          </div>
        ) : messages.length === 0 ? (
          <EmptyState icon={MessagesSquare} title="لا توجد رسائل بعد." description="ابدأ المحادثة برسالة." />
        ) : (
          <MessageList label="الرسائل">
            {messages.map((message, index) => {
              const own = message.sender?.id === user?.id;
              const day = formatDate(message.created_at);
              const newDay = index === 0 || formatDate(messages[index - 1]!.created_at) !== day;
              return [
                newDay ? (
                  <li key={`day-${day}`} className={styles.daySeparator}>
                    <span>{day === today ? 'اليوم' : formatLongDate(day)}</span>
                  </li>
                ) : null,
                <ChatBubble
                  key={message.id}
                  own={own}
                  sender={message.sender?.name ?? ''}
                  body={message.body}
                  deleted={message.is_deleted}
                  time={formatTime(message.created_at)}
                  actions={
                    !message.is_deleted && (own || canModerate) ? (
                      <IconButton icon={Trash2} label="حذف الرسالة" onClick={() => setRemoving(message)} />
                    ) : undefined
                  }
                />,
              ];
            })}
          </MessageList>
        )}
      </div>
      {readOnlyReason ? <p className={styles.readOnly}>{readOnlyReason}</p> : <MessageComposer onSend={send} maxLength={MAX_LENGTH} disabled={status !== 'ready'} />}
      <ConfirmDialog
        open={removing !== null}
        title="حذف الرسالة"
        description={<p>ستظهر الرسالة للجميع على أنها محذوفة.</p>}
        confirmLabel="احذف الرسالة"
        tone="danger"
        onConfirm={() => chatApi.remove(removing?.id ?? 0)}
        onDone={() => {
          const removedId = removing?.id;
          setMessages((current) => current.map((message) => (message.id === removedId ? { ...message, is_deleted: true, body: null } : message)));
          setRemoving(null);
        }}
        onClose={() => setRemoving(null)}
      />
    </div>
  );
}
