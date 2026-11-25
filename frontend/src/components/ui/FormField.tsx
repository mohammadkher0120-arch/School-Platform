import { useId, type ReactNode } from 'react';
import { CircleAlert } from 'lucide-react';
import styles from './FormField.module.css';

export interface FieldControlProps {
  id: string;
  'aria-describedby'?: string;
  'aria-invalid'?: true;
  'aria-required'?: true;
}

interface FormFieldProps {
  label: string;
  required?: boolean;
  hint?: string;
  error?: string | null;
  /** Hide the label visually (search fields that carry an accessible label only). */
  hideLabel?: boolean;
  children: (control: FieldControlProps) => ReactNode;
}

/** Label above, control, helper and error below with the ARIA wiring (constitution §6). */
export function FormField({ label, required = false, hint, error, hideLabel = false, children }: FormFieldProps) {
  const id = useId();
  const hintId = hint ? `${id}-hint` : undefined;
  const errorId = error ? `${id}-error` : undefined;
  const describedBy = [errorId, hintId].filter(Boolean).join(' ') || undefined;

  return (
    <div className={styles.field}>
      <label htmlFor={id} className={hideLabel ? 'visually-hidden' : styles.label}>
        {label}
        {required ? (
          <span className={styles.required} aria-hidden="true">
            {' '}*
          </span>
        ) : null}
        {required ? <span className="visually-hidden"> (مطلوب)</span> : null}
      </label>
      {children({
        id,
        'aria-describedby': describedBy,
        'aria-invalid': error ? true : undefined,
        'aria-required': required ? true : undefined,
      })}
      {error ? (
        <p id={errorId} className={styles.error}>
          <CircleAlert size={16} strokeWidth={1.75} aria-hidden="true" className={styles.errorIcon} />
          <span>{error}</span>
        </p>
      ) : null}
      {hint ? (
        <p id={hintId} className={styles.hint}>
          {hint}
        </p>
      ) : null}
    </div>
  );
}
