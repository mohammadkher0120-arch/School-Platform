import logoTile from '../../assets/brand/logo-tile.png';
import wordmark from '../../assets/brand/wordmark.png';
import { cx } from '../../lib/cx';
import styles from './BrandMark.module.css';

/** The approved logo tile (exact raster crop, never redrawn). */
export function LogoTile({ size = 'shell', decorative = false }: { size?: 'shell' | 'auth' | 'authCompact' | 'compact'; decorative?: boolean }) {
  return <img src={logoTile} alt={decorative ? '' : 'نَسَق'} className={cx(styles.tile, styles[size])} draggable={false} />;
}

/**
 * The approved «نَسَق» lettering, cut from the identity board and used as an alpha mask so it takes the text colour
 * of its surface (Obsidian on light, Paper on the sidebar and in dark mode). Never retyped in a font.
 */
export function Wordmark({ size = 'shell', label = false }: { size?: 'shell' | 'auth' | 'authCompact' | 'mobile'; label?: boolean }) {
  return (
    <span
      className={cx(styles.wordmark, styles[`wordmark_${size}`])}
      style={{ maskImage: `url(${wordmark})`, WebkitMaskImage: `url(${wordmark})` }}
      role={label ? 'img' : undefined}
      aria-label={label ? 'نَسَق' : undefined}
      aria-hidden={label ? undefined : true}
    />
  );
}

export function BrandMark({ showLatin = true, tone = 'onDark' }: { showLatin?: boolean; tone?: 'onDark' | 'onLight' }) {
  return (
    <span className={cx(styles.brand, tone === 'onLight' && styles.onLight)}>
      <LogoTile decorative />
      <span className={styles.words} aria-hidden="true">
        <Wordmark />
        {showLatin ? (
          <span className={styles.latin} lang="en" dir="ltr">
            NASAQ
          </span>
        ) : null}
      </span>
      <span className="visually-hidden">نَسَق</span>
    </span>
  );
}
