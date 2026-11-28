import { forwardRef, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { Link } from 'react-router-dom';
import type { LucideIcon } from 'lucide-react';
import { cx } from '../../lib/cx';
import styles from './Button.module.css';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger';

export interface ButtonProps extends Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style'> {
  variant?: ButtonVariant;
  /** `auth` = 48px controls on the authentication screens only. */
  size?: 'standard' | 'auth';
  icon?: LucideIcon;
  /** Trailing icon (directional icons such as the RTL "next" chevron). */
  trailingIcon?: LucideIcon;
  loading?: boolean;
  fullWidth?: boolean;
  /** `edge` pins the leading icon to the start edge with the label centred (full-width auth buttons). */
  iconPosition?: 'inline' | 'edge';
  children: ReactNode;
}

/** The one button of the product (constitution §4). Loading keeps the label and width and shows a thin progress line. */
export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
  { variant = 'primary', size = 'standard', icon: Icon, trailingIcon: TrailingIcon, loading = false, fullWidth = false, iconPosition = 'inline', disabled, type = 'button', children, onClick, ...rest },
  ref,
) {
  return (
    <button
      ref={ref}
      type={type}
      className={cx(styles.button, styles[variant], size === 'auth' && styles.auth, fullWidth && styles.full, loading && styles.loading)}
      disabled={disabled}
      aria-disabled={loading || undefined}
      aria-busy={loading || undefined}
      onClick={loading ? (event) => event.preventDefault() : onClick}
      {...rest}
    >
      {Icon ? <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={iconPosition === 'edge' ? styles.edgeIcon : undefined} /> : null}
      <span className={styles.label}>{children}</span>
      {TrailingIcon ? <TrailingIcon size={20} strokeWidth={1.75} aria-hidden="true" /> : null}
      {loading ? <span className={styles.progress} aria-hidden="true" /> : null}
    </button>
  );
});

interface ButtonLinkProps {
  to: string;
  variant?: Exclude<ButtonVariant, 'danger'>;
  icon?: LucideIcon;
  children: ReactNode;
}

/** Navigation that looks like a button (quick actions): a real link, so it opens in a new tab and reads as a link. */
export function ButtonLink({ to, variant = 'primary', icon: Icon, children }: ButtonLinkProps) {
  return (
    <Link to={to} className={cx(styles.button, styles[variant], styles.link)}>
      {Icon ? <Icon size={20} strokeWidth={1.75} aria-hidden="true" /> : null}
      <span className={styles.label}>{children}</span>
    </Link>
  );
}

export interface IconButtonProps extends Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'style' | 'children'> {
  icon: LucideIcon;
  /** Accessible name; also shown as the native tooltip. */
  label: string;
  variant?: 'ghost' | 'secondary';
  size?: 'standard' | 'auth';
  /** Optional decoration drawn over the icon (the unread copper dot of the bell). */
  badge?: ReactNode;
  showTooltip?: boolean;
}

export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
  { icon: Icon, label, variant = 'ghost', size = 'standard', badge, showTooltip = true, type = 'button', ...rest },
  ref,
) {
  return (
    <button
      ref={ref}
      type={type}
      aria-label={label}
      title={showTooltip ? label : undefined}
      className={cx(styles.iconButton, styles[`icon_${variant}`], size === 'auth' && styles.iconAuth)}
      {...rest}
    >
      <Icon size={20} strokeWidth={1.75} aria-hidden="true" />
      {badge}
    </button>
  );
});
