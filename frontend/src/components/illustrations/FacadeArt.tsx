import styles from './FacadeArt.module.css';

const ARCHES = [24, 100, 176, 252, 328, 404];
const RULES = Array.from({ length: 10 }, (_, index) => 20 + index * 24);

/**
 * The hero visual: an institute facade drawn in hairlines — a row of arched windows on a ruled ground, like the lines
 * of an exercise book. No copper: the identity keeps copper for "now", which the page shows elsewhere. Pure SVG; every
 * colour comes from the tokens through CSS, so it follows the theme and stays inside the palette guard.
 */
export function FacadeArt({ className }: { className?: string }) {
  return (
    <svg className={`${styles.art} ${className ?? ''}`} viewBox="0 0 480 260" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
      <g className={styles.rules}>
        {RULES.map((y) => (
          <line key={y} x1="0" x2="480" y1={y} y2={y} />
        ))}
      </g>
      <g className={styles.structure}>
        <line x1="0" x2="480" y1="86" y2="86" />
        <line x1="0" x2="480" y1="92" y2="92" />
        <line x1="0" x2="480" y1="252" y2="252" />
        {ARCHES.map((x) => (
          <g key={x}>
            <path d={`M${x} 252 V140 A28 28 0 0 1 ${x + 56} 140 V252`} />
            <path className={styles.inner} d={`M${x + 10} 252 V146 A18 18 0 0 1 ${x + 46} 146 V252`} />
            <line className={styles.inner} x1={x + 28} x2={x + 28} y1="128" y2="252" />
            <line className={styles.inner} x1={x + 10} x2={x + 46} y1="196" y2="196" />
          </g>
        ))}
        {ARCHES.slice(0, -1).map((x) => (
          <line key={`pier-${x}`} className={styles.pier} x1={x + 66} x2={x + 66} y1="92" y2="252" />
        ))}
      </g>
    </svg>
  );
}
