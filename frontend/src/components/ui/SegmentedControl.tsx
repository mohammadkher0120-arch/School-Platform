import { useRef, type KeyboardEvent } from 'react';
import { cx } from '../../lib/cx';
import type { StatusTone } from './Display';
import styles from './SegmentedControl.module.css';

export interface Segment<V extends string> {
  value: V;
  label: string;
  /** The status dot shown in the segment, so the choice never relies on colour alone. */
  tone?: StatusTone;
}

interface SegmentedControlProps<V extends string> {
  label: string;
  value: V | null;
  options: ReadonlyArray<Segment<V>>;
  onChange: (value: V) => void;
  disabled?: boolean;
  size?: 'standard' | 'compact';
}

/**
 * One choice among a few, as a radio group (attendance status per student). Arrow keys move in RTL order; the chosen
 * segment uses the Slate selection colours and keeps its word and dot.
 */
export function SegmentedControl<V extends string>({ label, value, options, onChange, disabled, size = 'standard' }: SegmentedControlProps<V>) {
  const groupRef = useRef<HTMLDivElement>(null);

  const onKeyDown = (event: KeyboardEvent<HTMLDivElement>) => {
    const index = Math.max(0, options.findIndex((option) => option.value === value));
    let next: number | null = null;
    if (event.key === 'ArrowLeft') next = (index + 1) % options.length;
    else if (event.key === 'ArrowRight') next = (index - 1 + options.length) % options.length;
    if (next === null) return;
    event.preventDefault();
    onChange(options[next]!.value);
    groupRef.current?.querySelectorAll<HTMLButtonElement>('[role="radio"]')[next]?.focus();
  };

  return (
    <div ref={groupRef} role="radiogroup" aria-label={label} className={cx(styles.group, size === 'compact' && styles.compact)} onKeyDown={onKeyDown}>
      {options.map((option, index) => {
        const checked = option.value === value;
        return (
          <button
            key={option.value}
            type="button"
            role="radio"
            aria-checked={checked}
            tabIndex={checked || (value === null && index === 0) ? 0 : -1}
            disabled={disabled}
            className={cx(styles.segment, checked && styles.checked)}
            onClick={() => onChange(option.value)}
          >
            {option.tone ? <span className={cx(styles.dot, styles[`dot_${option.tone}`])} aria-hidden="true" /> : null}
            <span>{option.label}</span>
          </button>
        );
      })}
    </div>
  );
}
