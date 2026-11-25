import type { ReactNode } from 'react';
import { CircleAlert, CircleCheck, Info, TriangleAlert, type LucideIcon } from 'lucide-react';
import { cx } from '../../lib/cx';
import { initialOf } from '../../lib/format';
import styles from './Display.module.css';

export type StatusTone = 'success' | 'warning' | 'error' | 'neutral';

/** Non-interactive status chip: 6px dot + word, plain surface, never colour alone, never copper. */
export function StatusChip({ tone, label }: { tone: StatusTone; label: string }) {
  return (
    <span className={styles.chip}>
      <span className={cx(styles.statusDot, styles[`dot_${tone}`])} aria-hidden="true" />
      {label}
    </span>
  );
}

/** Neutral metadata chip (audience, tags). */
export function Tag({ children }: { children: ReactNode }) {
  return <span className={styles.chip}>{children}</span>;
}

/**
 * The copper NOW marker (8px). Only for: the current year/term, unread items, today in the timetable.
 * It always carries an accessible label.
 */
export function CopperDot({ label, className }: { label: string; className?: string }) {
  return (
    <span className={cx(styles.copperDot, className)} role="img" aria-label={label} title={label} />
  );
}

export function Avatar({ name, size = 'standard' }: { name: string; size?: 'standard' | 'large' }) {
  return (
    <span className={cx(styles.avatar, size === 'large' && styles.avatarLarge)} aria-hidden="true">
      {initialOf(name)}
    </span>
  );
}

interface PanelProps {
  title?: string;
  titleId?: string;
  actions?: ReactNode;
  children: ReactNode;
  /** `flush` removes the inner padding (tables that reach the panel edge). */
  padding?: 'standard' | 'flush';
  as?: 'section' | 'div';
  labelledBy?: string;
}

/** Flat data panel: White/Obsidian, 1px hairline, 18px radius; no shadow by default. */
export function Panel({ title, titleId, actions, children, padding = 'standard', as: Tag = 'section', labelledBy }: PanelProps) {
  return (
    <Tag className={cx(styles.panel, padding === 'flush' && styles.flush)} aria-labelledby={labelledBy ?? (title ? titleId : undefined)}>
      {title || actions ? (
        <div className={styles.panelHeader}>
          {title ? (
            <h2 id={titleId} className={styles.panelTitle}>
              {title}
            </h2>
          ) : (
            <span />
          )}
          {actions ? <div className={styles.panelActions}>{actions}</div> : null}
        </div>
      ) : null}
      {children}
    </Tag>
  );
}

const ALERT_ICONS: Record<'info' | 'success' | 'warning' | 'error', LucideIcon> = {
  info: Info,
  success: CircleCheck,
  warning: TriangleAlert,
  error: CircleAlert,
};

interface AlertProps {
  tone: 'info' | 'success' | 'warning' | 'error';
  title?: string;
  children: ReactNode;
  action?: ReactNode;
  /** `assertive` for errors that appear after an action. */
  live?: 'polite' | 'assertive' | 'off';
}

/** Inline banner for form-level and page-level problems (constitution §6). */
export function Alert({ tone, title, children, action, live = 'polite' }: AlertProps) {
  const Icon = ALERT_ICONS[tone];
  return (
    <div className={cx(styles.alert, styles[`alert_${tone}`])} role={tone === 'error' ? 'alert' : 'status'} aria-live={live === 'off' ? undefined : live}>
      <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.alertIcon} />
      <div className={styles.alertBody}>
        {title ? <p className={styles.alertTitle}>{title}</p> : null}
        <div>{children}</div>
      </div>
      {action ? <div className={styles.alertAction}>{action}</div> : null}
    </div>
  );
}

interface EmptyStateProps {
  icon: LucideIcon;
  title: string;
  description?: string;
  action?: ReactNode;
  tone?: 'neutral' | 'error';
}

/** One 24px outline icon, one sentence, one relevant action. */
export function EmptyState({ icon: Icon, title, description, action, tone = 'neutral' }: EmptyStateProps) {
  return (
    <div className={styles.empty} role={tone === 'error' ? 'alert' : undefined}>
      <span className={cx(styles.emptyIcon, tone === 'error' && styles.emptyIconError)}>
        <Icon size={24} strokeWidth={1.75} aria-hidden="true" />
      </span>
      <p className={styles.emptyTitle}>{title}</p>
      {description ? <p className={styles.emptyDescription}>{description}</p> : null}
      {action ? <div className={styles.emptyAction}>{action}</div> : null}
    </div>
  );
}

/** Stable-size placeholder line; Mist (dark: hairline). No spinners. */
export function Skeleton({ width = '100%', height = 12 }: { width?: string | number; height?: number }) {
  return <span className={styles.skeleton} style={{ inlineSize: width, blockSize: height }} aria-hidden="true" />;
}

/** A real figure from the backend; `value` null renders «غير متاح», never a fake 0. */
export function Stat({ label, value, icon: Icon }: { label: string; value: ReactNode | null; icon?: LucideIcon }) {
  return (
    <div className={styles.stat}>
      <span className={styles.statLabel}>
        {Icon ? <Icon size={20} strokeWidth={1.75} aria-hidden="true" /> : null}
        {label}
      </span>
      <span className={value === null ? styles.statUnavailable : styles.statValue}>{value === null ? 'غير متاح' : value}</span>
    </div>
  );
}
