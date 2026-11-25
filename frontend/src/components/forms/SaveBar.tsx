import type { ReactNode } from 'react';
import styles from './SaveBar.module.css';

/** Sticky save bar for long edit pages (constitution §6): 64px, primary + «إلغاء», safe-area aware. */
export function SaveBar({ children }: { children: ReactNode }) {
  return (
    <>
      <div className={styles.spacer} aria-hidden="true" />
      <div className={styles.bar}>
        <div className={styles.actions}>{children}</div>
      </div>
    </>
  );
}
