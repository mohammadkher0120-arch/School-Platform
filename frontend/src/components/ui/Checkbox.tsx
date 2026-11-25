import { useId, type InputHTMLAttributes } from 'react';
import { Check } from 'lucide-react';
import styles from './Checkbox.module.css';

interface CheckboxProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'type' | 'className' | 'style'> {
  label: string;
}

/** 20px visual box inside a 44px target; Slate (dark: Slate 300), never copper. */
export function Checkbox({ label, id, ...rest }: CheckboxProps) {
  const generated = useId();
  const inputId = id ?? generated;
  return (
    <label className={styles.target} htmlFor={inputId}>
      <input id={inputId} type="checkbox" className={styles.input} {...rest} />
      <span className={styles.box} aria-hidden="true">
        <Check size={16} strokeWidth={2.5} />
      </span>
      <span className={styles.label}>{label}</span>
    </label>
  );
}
