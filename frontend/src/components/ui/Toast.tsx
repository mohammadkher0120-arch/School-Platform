import { createContext, useCallback, useContext, useMemo, useRef, useState, type ReactNode } from 'react';
import { CircleAlert, CircleCheck, X } from 'lucide-react';
import { cx } from '../../lib/cx';
import styles from './Toast.module.css';

type ToastTone = 'success' | 'error';

interface ToastItem {
  id: number;
  tone: ToastTone;
  message: string;
}

interface ToastContextValue {
  /** Success toasts close after 4 s; errors stay until closed. */
  show: (tone: ToastTone, message: string) => void;
}

const ToastContext = createContext<ToastContextValue | null>(null);

export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([]);
  const nextId = useRef(1);

  const dismiss = useCallback((id: number) => setItems((current) => current.filter((item) => item.id !== id)), []);

  const show = useCallback(
    (tone: ToastTone, message: string) => {
      const id = nextId.current++;
      setItems((current) => [...current.filter((item) => item.message !== message), { id, tone, message }].slice(-3));
      if (tone === 'success') window.setTimeout(() => dismiss(id), 4000);
    },
    [dismiss],
  );

  const value = useMemo(() => ({ show }), [show]);

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div className={styles.region} aria-live="polite" aria-relevant="additions">
        {items.map((item) => {
          const Icon = item.tone === 'success' ? CircleCheck : CircleAlert;
          return (
            <div key={item.id} className={cx(styles.toast, styles[item.tone])} role={item.tone === 'error' ? 'alert' : 'status'}>
              <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
              <p className={styles.message}>{item.message}</p>
              <button type="button" className={styles.close} aria-label="إغلاق التنبيه" onClick={() => dismiss(item.id)}>
                <X size={20} strokeWidth={1.75} aria-hidden="true" />
              </button>
            </div>
          );
        })}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast(): ToastContextValue {
  const context = useContext(ToastContext);
  if (!context) throw new Error('useToast must be used inside ToastProvider');
  return context;
}
