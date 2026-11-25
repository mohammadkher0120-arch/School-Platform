import type { ReactNode } from 'react';
import type { LucideIcon } from 'lucide-react';
import { cx } from '../../lib/cx';
import { focusFirstItem, handleMenuKeys, PopoverPanel, usePopover } from './Popover';
import styles from './Menu.module.css';

export interface MenuItem {
  key: string;
  label: string;
  icon?: LucideIcon;
  onSelect: () => void;
  tone?: 'default' | 'danger';
}

interface MenuProps {
  label: string;
  items: MenuItem[];
  align?: 'start' | 'end';
  /** Renders the trigger; spread `props` on a button. */
  trigger: (props: {
    ref: (node: HTMLButtonElement | null) => void;
    onClick: () => void;
    'aria-haspopup': 'menu';
    'aria-expanded': boolean;
    'aria-controls': string | undefined;
  }) => ReactNode;
  header?: ReactNode;
}

/** Action menu (row «…», user menu). Arrow keys move, Enter selects, Escape closes and returns focus. */
export function Menu({ label, items, align = 'start', trigger, header }: MenuProps) {
  const popover = usePopover<HTMLButtonElement>();

  return (
    <div className={styles.anchor}>
      {trigger({
        ref: (node) => {
          popover.triggerRef.current = node;
        },
        onClick: () => {
          popover.toggle();
          if (!popover.open) focusFirstItem(popover.panelRef);
        },
        'aria-haspopup': 'menu',
        'aria-expanded': popover.open,
        'aria-controls': popover.open ? popover.id : undefined,
      })}
      <PopoverPanel
        open={popover.open}
        panelRef={popover.panelRef} anchorRef={popover.triggerRef}
        id={popover.id}
        align={align}
        onKeyDown={(event) => handleMenuKeys(event, popover.panelRef.current)}
      >
        {header}
        <div role="menu" aria-label={label} className={styles.list}>
          {items.map(({ key, label: itemLabel, icon: Icon, onSelect, tone }) => (
            <button
              key={key}
              type="button"
              role="menuitem"
              data-menu-item
              className={cx(styles.item, tone === 'danger' && styles.danger)}
              onClick={() => {
                popover.close();
                onSelect();
              }}
            >
              {Icon ? <Icon size={20} strokeWidth={1.75} aria-hidden="true" /> : null}
              <span>{itemLabel}</span>
            </button>
          ))}
        </div>
      </PopoverPanel>
    </div>
  );
}
