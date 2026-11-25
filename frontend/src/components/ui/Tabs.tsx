import { useRef, type KeyboardEvent } from 'react';
import { cx } from '../../lib/cx';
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

/** Underlined tabs (constitution §4): neutral inactive, Slate active text and underline, never copper. */
export function Tabs<K extends string>({ label, items, value, onChange, idPrefix }: TabsProps<K>) {
  const listRef = useRef<HTMLDivElement>(null);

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
    </div>
  );
}
