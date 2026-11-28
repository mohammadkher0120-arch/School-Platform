import { useRef, type ReactNode } from 'react';
import { cx } from '../../lib/cx';
import { EASE, gsap, prefersReducedMotion, useGSAP } from '../../lib/motion/motion';
import { Skeleton } from '../../components/ui/Display';
import styles from './Finance.module.css';

export interface MoneyFigure {
  key: string;
  label: string;
  /** Undefined while loading. */
  value: ReactNode | undefined;
  /** Needs attention (overdue invoices, money owed): an outlined marker beside the label. */
  attention?: boolean;
}

interface MoneyBandProps {
  /** The one figure that answers the page's question. */
  lead: { label: string; value: ReactNode | undefined };
  /** A sentence under the lead (status of the account, in words). */
  note?: ReactNode;
  /** A proportion with its meaning in words, e.g. collected over invoiced. */
  bar?: { ratio: number; label: string } | null;
  figures: MoneyFigure[];
}

/**
 * The money summary of a finance screen: the lead figure with its proportion bar on one side, the other figures as a
 * hairline grid on the other. The bar fills once on arrival; numbers are never animated (money must read exactly).
 */
export function MoneyBand({ lead, note, bar, figures }: MoneyBandProps) {
  const fillRef = useRef<HTMLSpanElement>(null);
  const ratio = bar ? Math.min(1, Math.max(0, bar.ratio)) : 0;
  useGSAP(
    () => {
      if (!fillRef.current || prefersReducedMotion()) return;
      gsap.from(fillRef.current, { scaleX: 0, duration: 0.9, ease: EASE.outStrong, delay: 0.1 });
    },
    { dependencies: [bar ? Math.round(ratio * 1000) : -1] },
  );

  return (
    <section className={styles.band} aria-label="الملخص المالي">
      <div className={styles.lead}>
        <span className={styles.leadLabel}>{lead.label}</span>
        <span className={styles.leadValue}>{lead.value === undefined ? <Skeleton width={180} height={44} /> : lead.value}</span>
        {note ? <p className={styles.note}>{note}</p> : null}
        {bar ? (
          <div className={styles.barBlock}>
            <span className={styles.bar} role="img" aria-label={bar.label}>
              <span ref={fillRef} className={styles.barFill} style={{ inlineSize: `${ratio * 100}%` }} />
            </span>
            <span className={styles.barLabel}>{bar.label}</span>
          </div>
        ) : null}
      </div>
      <dl className={styles.figures}>
        {figures.map((figure) => (
          <div key={figure.key} className={cx(styles.figure, figure.attention && styles.attention)}>
            <dt>
              {figure.attention ? <span className={styles.attentionMark} aria-hidden="true" /> : null}
              {figure.label}
            </dt>
            <dd>{figure.value === undefined ? <Skeleton width={96} height={24} /> : figure.value}</dd>
          </div>
        ))}
      </dl>
    </section>
  );
}
