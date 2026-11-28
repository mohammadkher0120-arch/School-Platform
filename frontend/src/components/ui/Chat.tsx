import { useState, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';
import { SendHorizontal } from 'lucide-react';
import { cx } from '../../lib/cx';
import { Button } from './Button';
import { Textarea } from './Input';
import styles from './Chat.module.css';

interface ChatBubbleProps {
  own: boolean;
  sender: string;
  body: string | null;
  time: string;
  deleted: boolean;
  /** The message menu (delete), shown when the viewer may act on the message. */
  actions?: ReactNode;
}

/** One message: the viewer's own on the start side, others on the end side; a removed message keeps its place. */
export function ChatBubble({ own, sender, body, time, deleted, actions }: ChatBubbleProps) {
  return (
    <li className={cx(styles.row, own ? styles.own : styles.other)}>
      <div className={cx(styles.bubble, deleted && styles.deleted)}>
        {own ? null : <p className={styles.sender}>{sender}</p>}
        <p className={styles.body} dir="auto">
          {deleted ? 'حُذفت هذه الرسالة.' : body}
        </p>
        <div className={styles.meta}>
          <bdi dir="ltr" className={styles.time}>
            {time}
          </bdi>
          {actions}
        </div>
      </div>
    </li>
  );
}

interface MessageComposerProps {
  onSend: (body: string) => Promise<boolean>;
  maxLength: number;
  disabled?: boolean;
  placeholder?: string;
}

/** Writes and sends a message; Enter sends, Shift+Enter breaks the line. The text stays when sending fails. */
export function MessageComposer({ onSend, maxLength, disabled, placeholder = 'اكتب رسالتك…' }: MessageComposerProps) {
  const [text, setText] = useState('');
  const [sending, setSending] = useState(false);
  const trimmed = text.trim();

  const send = async (event?: FormEvent) => {
    event?.preventDefault();
    if (!trimmed || sending || disabled) return;
    setSending(true);
    const sent = await onSend(trimmed);
    setSending(false);
    if (sent) setText('');
  };

  const onKeyDown = (event: KeyboardEvent<HTMLTextAreaElement>) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.nativeEvent.isComposing) {
      event.preventDefault();
      void send();
    }
  };

  return (
    <form className={styles.composer} onSubmit={send}>
      <Textarea
        aria-describedby="composer-hint"
        aria-label="نص الرسالة"
        value={text}
        rows={2}
        maxLength={maxLength}
        placeholder={placeholder}
        disabled={disabled}
        onChange={(event) => setText(event.target.value)}
        onKeyDown={onKeyDown}
      />
      <Button type="submit" icon={SendHorizontal} loading={sending} disabled={!trimmed || disabled}>
        أرسل
      </Button>
      <span id="composer-hint" className="visually-hidden">
        Enter للإرسال، وShift مع Enter لسطر جديد.
      </span>
    </form>
  );
}

export function MessageList({ label, children }: { label: string; children: ReactNode }) {
  return (
    <ol className={styles.list} aria-label={label}>
      {children}
    </ol>
  );
}
