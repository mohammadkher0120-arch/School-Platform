import { useEffect, useRef, type KeyboardEvent } from 'react';
import { cx } from '../../lib/cx';
import { DURATION, EASE, gsap, prefersReducedMotion, useGSAP } from '../../lib/motion/motion';
import styles from './Tabs.module.css';

export interface TabItem<K extends string> {
  key: K;
  label: string;
  /** Real count only (e.g. unread from the server); shown LTR-isolated. */
  count?: number | null;
}

interface TabsProps<K extends string> {
  label: string;
  items: TabItem<K>[];
  value: K;
  onChange: (key: K) => void;
  /** id prefix used for aria-controls → `${idPrefix}-panel`. */
  idPrefix: string;
}

/**
 * Underlined tabs: neutral inactive, Slate active text and underline, never copper. One underline slides from the
 * previous tab to the selected one (GSAP); with reduced motion it jumps.
 */
export function Tabs<K extends string>({ label, items, value, onChange, idPrefix }: TabsProps<K>) {
  const listRef = useRef<HTMLDivElement>(null);
  const indicatorRef = useRef<HTMLSpanElement>(null);
  const placed = useRef(false);

  const place = (animate: boolean) => {
    const list = listRef.current;
    const indicator = indicatorRef.current;
    const tab = list?.querySelector<HTMLElement>('[aria-selected="true"]');
    if (!list || !indicator || !tab) return;
    const geometry = { x: tab.offsetLeft, width: tab.offsetWidth, autoAlpha: 1 };
    const changed = animate && placed.current;
    if (!changed || prefersReducedMotion()) gsap.set(indicator, geometry);
    else gsap.to(indicator, { ...geometry, duration: DURATION.tab, ease: EASE.out, overwrite: true });
    placed.current = true;
    // After a change made by the person (the tab is on screen), keep a scrolled tab strip showing the selected tab.
    if (changed) tab.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
  };

  useGSAP(() => place(true), { dependencies: [value, items.length], scope: listRef });

  useEffect(() => {
    const list = listRef.current;
    if (!list || typeof ResizeObserver === 'undefined') return;
    const observer = new ResizeObserver(() => place(false));
    observer.observe(list);
    return () => observer.disconnect();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    const keys = items.map((item) => item.key);
    const index = keys.indexOf(value);
    let next: number | null = null;
    // RTL: the next tab is on the left.
    if (event.key === 'ArrowLeft') next = (index + 1) % keys.length;
    else if (event.key === 'ArrowRight') next = (index - 1 + keys.length) % keys.length;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = keys.length - 1;
    if (next === null) return;
    event.preventDefault();
    onChange(keys[next]!);
    listRef.current?.querySelectorAll<HTMLButtonElement>('[role="tab"]')[next]?.focus();
  };

  return (
    <div ref={listRef} role="tablist" aria-label={label} className={styles.list} onKeyDown={onKeyDown}>
      {items.map((item) => {
        const selected = item.key === value;
        return (
          <button
            key={item.key}
            type="button"
            role="tab"
            id={`${idPrefix}-tab-${item.key}`}
            aria-selected={selected}
            aria-controls={`${idPrefix}-panel`}
            tabIndex={selected ? 0 : -1}
            className={cx(styles.tab, selected && styles.selected)}
            onClick={() => onChange(item.key)}
          >
            <span>{item.label}</span>
            {item.count !== undefined && item.count !== null ? (
              <span className={cx(styles.count, 'ltr')}>({item.count})</span>
            ) : null}
          </button>
        );
      })}
      <span ref={indicatorRef} className={styles.indicator} aria-hidden="true" />
    </div>
  );
}
