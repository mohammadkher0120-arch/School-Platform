import { Check } from 'lucide-react';
import { cx } from '../../lib/cx';
import { WEEKDAYS } from '../../lib/labels';
import type { Weekday } from '../../lib/api/types';
import styles from './WeekdayPicker.module.css';

interface WeekdayPickerProps {
  value: Weekday[];
  onChange: (days: Weekday[]) => void;
  id?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: true;
  disabled?: boolean;
}

/**
 * The meeting days of a group: seven toggle buttons, Sunday first. Selected days use the Slate selection colours,
 * never copper; the value always comes back in week order.
 */
export function WeekdayPicker({ value, onChange, id, disabled, ...aria }: WeekdayPickerProps) {
  const toggle = (day: Weekday) => {
    const next = value.includes(day) ? value.filter((item) => item !== day) : [...value, day];
    onChange(WEEKDAYS.map((item) => item.value).filter((item) => next.includes(item)));
  };

  return (
    <div id={id} role="group" className={cx(styles.group, aria['aria-invalid'] && styles.invalid)} aria-describedby={aria['aria-describedby']}>
      {WEEKDAYS.map((day) => {
        const selected = value.includes(day.value);
        return (
          <button
            key={day.value}
            type="button"
            className={cx(styles.day, selected && styles.selected)}
            aria-pressed={selected}
            disabled={disabled}
            onClick={() => toggle(day.value)}
          >
            {selected ? <Check size={16} strokeWidth={1.75} aria-hidden="true" /> : null}
            <span>{day.label}</span>
          </button>
        );
      })}
    </div>
  );
}
