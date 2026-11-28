import { useRef, type ReactNode } from 'react';
import { useHeroEntrance } from '../../lib/motion/useReveal';
import { cx } from '../../lib/cx';
import { FacadeArt } from '../illustrations/FacadeArt';
import styles from './Hero.module.css';

interface HeroProps {
  /** The accessible name of the region (the page heading lives inside it). */
  label: string;
  /** The page's h1: in the display face. */
  title: ReactNode;
  lead?: ReactNode;
  /** Short facts under the lead (date, number, institute). */
  meta?: ReactNode;
  actions?: ReactNode;
  /** Full-width content under the head, such as the day ribbon. */
  children?: ReactNode;
  /** Draw the architectural visual (off where the page needs the whole width). */
  art?: boolean;
  className?: string;
}

/**
 * The opening band of a dashboard: an Obsidian surface in both themes, with its own dark colour roles so buttons, text
 * and focus rings read on it. Its parts enter in one sequence (title, lead, actions, visual), once, on arrival.
 */
export function Hero({ label, title, lead, meta, actions, children, art = true, className }: HeroProps) {
  const ref = useRef<HTMLElement>(null);
  useHeroEntrance(ref);

  return (
    <section ref={ref} className={cx(styles.hero, className)} aria-label={label}>
      {art ? (
        <div className={styles.visual} data-hero="visual">
          <FacadeArt />
        </div>
      ) : null}
      <div className={styles.head}>
        <h1 className={styles.title} data-hero="title">
          {title}
        </h1>
        {lead || meta ? (
          <div className={styles.lead} data-hero="lead">
            {lead ? <p>{lead}</p> : null}
            {meta ? <div className={styles.meta}>{meta}</div> : null}
          </div>
        ) : null}
        {actions ? (
          <div className={styles.actions} data-hero="actions">
            {actions}
          </div>
        ) : null}
      </div>
      {children ? <div className={styles.body}>{children}</div> : null}
    </section>
  );
}
