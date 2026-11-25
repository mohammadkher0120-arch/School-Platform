import { Lock, LockOpen } from 'lucide-react';
import { CopperDot } from '../../components/ui/Display';
import styles from './Academic.module.css';

/** «الحالية» with the copper NOW dot; plain text when not current (constitution §2 dot rule). */
export function CurrentMarker({ current, currentLabel, otherLabel }: { current: boolean; currentLabel: string; otherLabel: string }) {
  return current ? (
    <span className={styles.current}>
      <CopperDot label={currentLabel} />
      <span>{currentLabel}</span>
    </span>
  ) : (
    <span className={styles.muted}>{otherLabel}</span>
  );
}

/** Lock state as icon + word in a neutral chip; never colour alone. */
export function LockChip({ locked }: { locked: boolean }) {
  const Icon = locked ? Lock : LockOpen;
  return (
    <span className={styles.lockChip}>
      <Icon size={16} strokeWidth={1.75} aria-hidden="true" />
      {locked ? 'مقفلة' : 'مفتوحة'}
    </span>
  );
}
