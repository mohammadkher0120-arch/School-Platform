import { ChevronDown, Check } from 'lucide-react';
import { cx } from '../../lib/cx';
import { focusFirstItem, handleMenuKeys, PopoverPanel, usePopover } from './Popover';
import styles from './Select.module.css';

export interface SelectOption<V extends string> {
  value: V;
  label: string;
}

interface SelectProps<V extends string> {
  value: V;
  options: SelectOption<V>[];
  onChange: (value: V) => void;
  /** Accessible name when there is no visible label (filter bars). */
  ariaLabel?: string;
  id?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: true;
  disabled?: boolean;
}

/**
 * Single-choice select with the shared popover (constitution §4): panel surface, 18px radius, rows ≥ 44px,
 * arrows/Home/End move, Enter or Space choose, Escape closes and returns focus. The selected option uses Slate, never copper.
 */
export function Select<V extends string>({ value, options, onChange, ariaLabel, id, disabled, ...aria }: SelectProps<V>) {
  const popover = usePopover<HTMLButtonElement>();
  const current = options.find((option) => option.value === value);

  const openList = () => {
    popover.setOpen(true);
    focusFirstItem(popover.panelRef);
  };

  return (
    <div className={styles.anchor}>
      <button
        ref={popover.triggerRef}
        id={id}
        type="button"
        className={cx(styles.trigger, aria['aria-invalid'] && styles.invalid)}
        aria-haspopup="listbox"
        aria-expanded={popover.open}
        aria-controls={popover.open ? popover.id : undefined}
        aria-label={ariaLabel ? `${ariaLabel}: ${current?.label ?? ''}` : undefined}
        aria-describedby={aria['aria-describedby']}
        aria-invalid={aria['aria-invalid']}
        disabled={disabled}
        onClick={() => (popover.open ? popover.close(false) : openList())}
        onKeyDown={(event) => {
          if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            openList();
          }
        }}
      >
        <span className={styles.value}>{current?.label ?? ''}</span>
        <ChevronDown size={20} strokeWidth={1.75} aria-hidden="true" className={styles.chevron} />
      </button>
      <PopoverPanel open={popover.open} panelRef={popover.panelRef} anchorRef={popover.triggerRef} id={popover.id} width="trigger" onKeyDown={(event) => handleMenuKeys(event, popover.panelRef.current)}>
        <div role="listbox" aria-label={ariaLabel} className={styles.list}>
          {options.map((option) => {
            const selected = option.value === value;
            return (
              <button
                key={option.value}
                type="button"
                role="option"
                aria-selected={selected}
                data-menu-item
                className={cx(styles.option, selected && styles.selected)}
                onClick={() => {
                  onChange(option.value);
                  popover.close();
                }}
              >
                <span>{option.label}</span>
                {selected ? <Check size={16} strokeWidth={1.75} aria-hidden="true" /> : null}
              </button>
            );
          })}
        </div>
      </PopoverPanel>
    </div>
  );
}
