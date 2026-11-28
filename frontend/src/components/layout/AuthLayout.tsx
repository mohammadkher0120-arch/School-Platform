import type { ReactNode } from 'react';
import { ChartNoAxesCombined, GraduationCap, ShieldCheck } from 'lucide-react';
import campus from '../../assets/brand/campus.jpg';
import { cx } from '../../lib/cx';
import { LogoTile, Wordmark } from './BrandMark';
import styles from './AuthLayout.module.css';

const FEATURES = [
  { icon: GraduationCap, label: 'إدارة أكاديمية شاملة' },
  { icon: ShieldCheck, label: 'بيانات آمنة وخصوصية عالية' },
  { icon: ChartNoAxesCombined, label: 'تقارير دقيقة وموثوقة' },
];

interface AuthLayoutProps {
  title: string;
  description?: string;
  /**
   * `card` — login reference: Obsidian wash on the form side, white form card, feature badges on the photo.
   * `plain` — forgot/reset references: Paper form side without a card, brand only on the photo.
   */
  variant?: 'card' | 'plain';
  children: ReactNode;
}

/** Approved authentication compositions (references «تسجيل الدخول» and «استعادة كلمة المرور»). */
export function AuthLayout({ title, description, variant = 'card', children }: AuthLayoutProps) {
  const card = variant === 'card';
  return (
    <div className={cx(styles.layout, card ? styles.cardVariant : styles.plainVariant)}>
      {card ? (
        <svg className={styles.line} viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
          <path d="M1000 0 C 760 40, 610 130, 545 330" />
        </svg>
      ) : null}
      <main className={styles.formSide}>
        <div className={styles.mobileBrand}>
          <img src={campus} alt="" className={styles.mobilePhoto} />
          <div className={styles.mobileBrandContent}>
            <LogoTile size="compact" decorative />
            <span className={styles.mobileWordmark}>
              <Wordmark size="mobile" />
            </span>
          </div>
        </div>
        <div className={styles.card}>
          <header className={styles.cardHeader}>
            <h1 className={styles.title}>{title}</h1>
            {description ? <p className={styles.description}>{description}</p> : null}
          </header>
          {children}
        </div>
      </main>

      <aside className={styles.visual} aria-label="عن نَسَق">
        <div className={styles.photoFrame}>
          <img src={campus} alt="" className={styles.photo} />
        </div>
        <div className={styles.brand}>
          <LogoTile size={card ? 'auth' : 'authCompact'} decorative />
          <span className={styles.wordmark}>
            <Wordmark size={card ? 'auth' : 'authCompact'} label />
          </span>
          <p className={styles.tagline}>منصة متكاملة لإدارة المعاهد الخاصة</p>
        </div>
        <svg className={styles.wave} viewBox="0 0 800 260" preserveAspectRatio="none" aria-hidden="true" focusable="false">
          <path className={styles.waveFill} d={card ? 'M0 70 C 240 10, 520 30, 800 130 L 800 260 L 0 260 Z' : 'M0 110 C 140 40, 300 90, 440 260 L 0 260 Z'} />
        </svg>
        {card ? (
          <ul className={styles.features}>
            {FEATURES.map(({ icon: Icon, label }) => (
              <li key={label} className={styles.feature}>
                <span className={styles.featureIcon}>
                  <Icon size={24} strokeWidth={1.75} aria-hidden="true" />
                </span>
                <span>{label}</span>
              </li>
            ))}
          </ul>
        ) : null}
      </aside>
    </div>
  );
}
