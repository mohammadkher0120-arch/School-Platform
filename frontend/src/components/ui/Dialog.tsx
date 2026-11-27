import { createContext, useContext, useEffect, useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cx } from '../../lib/cx';
import { IconButton } from './Button';
import styles from './Dialog.module.css';

interface DialogProps {
  open: boolean;
  title: string;
  description?: string;
  onClose: () => void;
  /** 480 standard, 640 complex, 960 wide preview. */
  size?: 'standard' | 'complex' | 'wide';
  /** While a write is pending the dialog cannot be dismissed. */
  busy?: boolean;
  footer?: ReactNode;
  children: ReactNode;
}

/*
 * Open dialogs. Only the topmost answers Escape, traps Tab and takes focus: the most deeply nested one (a dialog opened
 * from inside another, through React context, which crosses portals), then the most recently opened.
 */
interface OpenDialog {
  token: symbol;
  depth: number;
  order: number;
}
const openDialogs: OpenDialog[] = [];
let opened = 0;
const DialogDepth = createContext(0);

function topmost(): symbol | undefined {
  return openDialogs.reduce<OpenDialog | undefined>((top, entry) => (!top || entry.depth > top.depth || (entry.depth === top.depth && entry.order > top.order) ? entry : top), undefined)?.token;
}

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/** Modal dialog: focus trap, Escape when safe, focus returns to the opener on close (constitution §6). */
export function Dialog({ open, title, description, onClose, size = 'standard', busy = false, footer, children }: DialogProps) {
  const titleId = useId();
  const descriptionId = useId();
  const panelRef = useRef<HTMLDivElement>(null);
  const openerRef = useRef<HTMLElement | null>(null);
  const busyRef = useRef(busy);
  busyRef.current = busy;
  const closeRef = useRef(onClose);
  closeRef.current = onClose;
  const depth = useContext(DialogDepth) + 1;

  useEffect(() => {
    if (!open) return;
    const token = Symbol('dialog');
    openDialogs.push({ token, depth, order: (opened += 1) });
    const isTopmost = () => topmost() === token;
    openerRef.current = document.activeElement as HTMLElement | null;
    const panel = panelRef.current;
    // Focus the first field of the body (not the close button); fall back to the first body control, then anything.
    const body = panel?.querySelector<HTMLElement>('[data-dialog-body]');
    const first =
      panel?.querySelector<HTMLElement>('[data-autofocus]') ??
      body?.querySelector<HTMLElement>('input:not([disabled]):not([readonly]), textarea:not([disabled]), [role="combobox"], button[aria-haspopup="listbox"]:not([disabled])') ??
      body?.querySelector<HTMLElement>(FOCUSABLE) ??
      panel?.querySelector<HTMLElement>('footer button:not([disabled])') ??
      panel?.querySelector<HTMLElement>(FOCUSABLE);
    // A dialog opened together with one nested in it leaves the focus to the nested one.
    if (isTopmost()) first?.focus({ preventScroll: true });
    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const onKey = (event: KeyboardEvent) => {
      if (!isTopmost()) return;
      if (event.key === 'Escape' && !busyRef.current) {
        event.stopPropagation();
        closeRef.current();
        return;
      }
      if (event.key !== 'Tab' || !panel) return;
      const items = Array.from(panel.querySelectorAll<HTMLElement>(FOCUSABLE));
      if (items.length === 0) return;
      const firstItem = items[0]!;
      const lastItem = items[items.length - 1]!;
      if (event.shiftKey && document.activeElement === firstItem) {
        event.preventDefault();
        lastItem.focus();
      } else if (!event.shiftKey && document.activeElement === lastItem) {
        event.preventDefault();
        firstItem.focus();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => {
      openDialogs.splice(openDialogs.findIndex((entry) => entry.token === token), 1);
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = previousOverflow;
      openerRef.current?.focus?.();
    };
  }, [open, depth]);

  if (!open) return null;

  return createPortal(
    <div className={styles.overlay} onPointerDown={(event) => event.target === event.currentTarget && !busy && onClose()}>
      <div
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={description ? descriptionId : undefined}
        className={cx(styles.panel, styles[size])}
      >
        <header className={styles.header}>
          <div className={styles.headings}>
            <h2 id={titleId} className={styles.title}>
              {title}
            </h2>
            {description ? (
              <p id={descriptionId} className={styles.description}>
                {description}
              </p>
            ) : null}
          </div>
          <IconButton icon={X} label="إغلاق" onClick={onClose} disabled={busy} />
        </header>
        <DialogDepth.Provider value={depth}>
          <div className={styles.body} data-dialog-body>
            {children}
          </div>
          {footer ? <footer className={styles.footer}>{footer}</footer> : null}
        </DialogDepth.Provider>
      </div>
    </div>,
    document.body,
  );
}
