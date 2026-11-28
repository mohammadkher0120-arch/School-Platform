import { useState, type ReactNode } from 'react';
import { Ellipsis, type LucideIcon } from 'lucide-react';
import { describeError } from '../../lib/api/messages';
import { Button } from './Button';
import { Dialog } from './Dialog';
import { Alert, StatusChip } from './Display';
import { Menu, type MenuItem } from './Menu';
import { useToast } from './Toast';
import styles from './Records.module.css';

/* Shared record-screen pieces: detail rows, profile header, row «…» menu, active chip, filter bar, confirm dialog. */

export interface DetailItem {
  label: string;
  value: ReactNode;
}

/** Label/value rows. `null`/empty values read «غير مسجّل», never a blank. */
export function DetailList({ items, columns = 2 }: { items: DetailItem[]; columns?: 1 | 2 }) {
  return (
    <dl className={columns === 1 ? styles.detailsSingle : styles.details}>
      {items.map(({ label, value }) => (
        <div key={label} className={styles.detailRow}>
          <dt>{label}</dt>
          <dd>{value === null || value === undefined || value === '' ? <span className={styles.missing}>غير مسجّل</span> : value}</dd>
        </div>
      ))}
    </dl>
  );
}

/** Two initials (أ ع for «أحمد علي», kept apart by a zero-width non-joiner): the avatar of a person without a photo. */
function initialsOf(name: string): string {
  const words = name.trim().split(/\s+/);
  const joiner = String.fromCharCode(0x200c);
  return words.length > 1 ? `${words[0]!.charAt(0)}${joiner}${words[words.length - 1]!.charAt(0)}` : words[0]!.charAt(0);
}

/** Identity card at the top of a profile: initials avatar (an icon for non-people), name, then meta (number, status…). */

export function ProfileHeader({ icon: Icon, name, meta, aside }: { icon: LucideIcon; name: ReactNode; meta?: ReactNode; aside?: ReactNode }) {
  return (
    <div className={styles.identity}>
      <span className={styles.avatar} aria-hidden="true">
        {typeof name === 'string' && name.trim() !== '' ? <span className={styles.initials}>{initialsOf(name)}</span> : <Icon size={24} strokeWidth={1.75} />}
      </span>
      <div className={styles.identityText}>
        <h2 className={styles.name}>{name}</h2>
        {meta ? <div className={styles.meta}>{meta}</div> : null}
      </div>
      {aside ? <div className={styles.identityAside}>{aside}</div> : null}
    </div>
  );
}

/** Vertical separator between header meta items. */
export function MetaSeparator() {
  return <span className={styles.separator} aria-hidden="true" />;
}

export function ActiveChip({ active, activeLabel = 'نشط', inactiveLabel = 'غير نشط' }: { active: boolean; activeLabel?: string; inactiveLabel?: string }) {
  return <StatusChip tone={active ? 'success' : 'neutral'} label={active ? activeLabel : inactiveLabel} />;
}

/** «…» actions of a table row (44px target). Hidden when there are no permitted actions. */
export function RowMenu({ label, items }: { label: string; items: MenuItem[] }) {
  if (items.length === 0) return null;
  return (
    <Menu
      label={label}
      items={items}
      trigger={(props) => (
        <button type="button" className={styles.rowMenu} aria-label={label} {...props}>
          <Ellipsis size={20} strokeWidth={1.75} aria-hidden="true" />
        </button>
      )}
    />
  );
}

/** Search + filters row; wraps on narrow screens; shows «مسح عوامل التصفية» only while something is filtered. */
export function FilterBar({ label, children, onClear }: { label: string; children: ReactNode; onClear?: (() => void) | null }) {
  return (
    <div className={styles.filters} role="search" aria-label={label}>
      {children}
      {onClear ? (
        <button type="button" className={styles.clear} onClick={onClear}>
          مسح عوامل التصفية
        </button>
      ) : null}
    </div>
  );
}

export function FilterSlot({ children, grow = false }: { children: ReactNode; grow?: boolean }) {
  return <div className={grow ? styles.filterGrow : styles.filterItem}>{children}</div>;
}

interface ConfirmDialogProps {
  open: boolean;
  title: string;
  /** What happens, naming the affected record. */
  description: ReactNode;
  confirmLabel: string;
  tone?: 'primary' | 'danger';
  /** Toast once the server confirmed, e.g. «قُفلت السنة.». */
  successMessage?: string;
  onConfirm: () => Promise<unknown>;
  onDone: () => void;
  onClose: () => void;
}

/** Confirmation for state-changing actions; stays open with the error when the server refuses. */
export function ConfirmDialog({ open, title, description, confirmLabel, tone = 'primary', successMessage, onConfirm, onDone, onClose }: ConfirmDialogProps) {
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const confirm = async () => {
    setBusy(true);
    setError(null);
    try {
      await onConfirm();
      if (successMessage) toast.show('success', successMessage);
      onDone();
    } catch (reason) {
      setError(describeError(reason));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog
      open={open}
      title={title}
      busy={busy}
      onClose={() => {
        setError(null);
        onClose();
      }}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={busy}>
            إلغاء
          </Button>
          <Button variant={tone === 'danger' ? 'danger' : 'primary'} loading={busy} onClick={confirm}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className={styles.confirmBody}>
        {error ? (
          <Alert tone="error" live="assertive">
            {error}
          </Alert>
        ) : null}
        <div>{description}</div>
      </div>
    </Dialog>
  );
}
