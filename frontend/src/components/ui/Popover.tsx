import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState, type CSSProperties, type KeyboardEvent, type ReactNode, type RefObject } from 'react';
import { createPortal } from 'react-dom';
import { cx } from '../../lib/cx';
import styles from './Popover.module.css';

/**
 * Open/close state for a trigger + floating panel: outside click, Escape and Tab close it; Escape returns focus to the
 * trigger. The panel is portalled to <body> with fixed positioning so tables and scroll containers never clip it.
 */
export function usePopover<T extends HTMLElement = HTMLButtonElement>({ closeOnTab = true }: { closeOnTab?: boolean } = {}) {
  const [open, setOpen] = useState(false);
  const triggerRef = useRef<T | null>(null);
  const panelRef = useRef<HTMLDivElement | null>(null);
  const id = useId();

  const close = useCallback((returnFocus = true) => {
    setOpen(false);
    if (returnFocus) triggerRef.current?.focus();
  }, []);

  useEffect(() => {
    if (!open) return;
    const onPointer = (event: PointerEvent) => {
      const target = event.target as Node;
      if (panelRef.current?.contains(target) || triggerRef.current?.contains(target)) return;
      setOpen(false);
    };
    const onKey = (event: globalThis.KeyboardEvent) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        event.preventDefault();
        close();
      } else if (closeOnTab && event.key === 'Tab' && panelRef.current?.contains(document.activeElement)) {
        event.preventDefault();
        close();
      }
    };
    document.addEventListener('pointerdown', onPointer);
    // Capture phase: an open popover handles Escape before an enclosing dialog does.
    document.addEventListener('keydown', onKey, true);
    return () => {
      document.removeEventListener('pointerdown', onPointer);
      document.removeEventListener('keydown', onKey, true);
    };
  }, [open, close, closeOnTab]);

  return { open, setOpen, toggle: () => setOpen((value) => !value), close, triggerRef, panelRef, id };
}

interface PopoverPanelProps {
  open: boolean;
  panelRef: RefObject<HTMLDivElement | null>;
  anchorRef: RefObject<HTMLElement | null>;
  id: string;
  /** Inline alignment with the anchor: `start` = the anchor's right edge in RTL, `end` = its left edge. */
  align?: 'start' | 'end';
  width?: 'menu' | 'wide' | 'trigger';
  role?: string;
  label?: string;
  children: ReactNode;
  onKeyDown?: (event: KeyboardEvent<HTMLDivElement>) => void;
}

const GAP = 8;
const MARGIN = 16;

export function PopoverPanel({ open, panelRef, anchorRef, id, align = 'start', width = 'menu', role, label, children, onKeyDown }: PopoverPanelProps) {
  const [style, setStyle] = useState<CSSProperties>({ visibility: 'hidden' });

  useLayoutEffect(() => {
    if (!open) return;
    const place = () => {
      const anchor = anchorRef.current;
      const panel = panelRef.current;
      if (!anchor || !panel) return;
      const rect = anchor.getBoundingClientRect();
      const viewportWidth = document.documentElement.clientWidth;
      const viewportHeight = window.innerHeight;
      const rtl = getComputedStyle(document.documentElement).direction === 'rtl';
      const panelWidth = width === 'trigger' ? rect.width : panel.offsetWidth;
      const alignRight = (align === 'start') === rtl;
      let left = alignRight ? rect.right - panelWidth : rect.left;
      left = Math.min(Math.max(left, MARGIN), Math.max(MARGIN, viewportWidth - MARGIN - panelWidth));
      const below = viewportHeight - rect.bottom;
      const height = panel.offsetHeight;
      const top = below < height + GAP + MARGIN && rect.top > below ? Math.max(MARGIN, rect.top - GAP - height) : rect.bottom + GAP;
      setStyle({ top, left, width: width === 'trigger' ? rect.width : undefined, visibility: 'visible' });
    };
    place();
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, true);
    return () => {
      window.removeEventListener('resize', place);
      window.removeEventListener('scroll', place, true);
    };
  }, [open, align, width, anchorRef, panelRef]);

  if (!open) return null;
  return createPortal(
    <div ref={panelRef} id={id} role={role} aria-label={label} className={cx(styles.panel, styles[width])} style={style} onKeyDown={onKeyDown}>
      {children}
    </div>,
    document.body,
  );
}

/** Arrow-key roving focus across `[data-menu-item]` children (menus and listboxes). */
export function handleMenuKeys(event: KeyboardEvent<HTMLElement>, container: HTMLElement | null) {
  if (!container) return;
  const items = Array.from(container.querySelectorAll<HTMLElement>('[data-menu-item]:not([disabled])'));
  if (items.length === 0) return;
  const index = items.indexOf(document.activeElement as HTMLElement);
  let next: number | null = null;
  if (event.key === 'ArrowDown') next = index < 0 ? 0 : (index + 1) % items.length;
  else if (event.key === 'ArrowUp') next = index < 0 ? items.length - 1 : (index - 1 + items.length) % items.length;
  else if (event.key === 'Home') next = 0;
  else if (event.key === 'End') next = items.length - 1;
  if (next !== null) {
    event.preventDefault();
    items[next]?.focus();
  }
}

/** Focuses the selected item (or the first one) once the panel has rendered. */
export function focusFirstItem(container: RefObject<HTMLElement | null>) {
  window.setTimeout(() => {
    const panel = container.current;
    const target = panel?.querySelector<HTMLElement>('[data-menu-item][aria-selected="true"]') ?? panel?.querySelector<HTMLElement>('[data-menu-item]');
    target?.focus({ preventScroll: true });
  });
}
