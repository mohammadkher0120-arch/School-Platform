import { forwardRef, useRef, useState, type InputHTMLAttributes, type ReactNode, type TextareaHTMLAttributes } from 'react';
import { Eye, EyeOff, Search, X, type LucideIcon } from 'lucide-react';
import { cx } from '../../lib/cx';
import styles from './Input.module.css';

type NativeInput = Omit<InputHTMLAttributes<HTMLInputElement>, 'className' | 'style' | 'size'>;

export interface TextInputProps extends NativeInput {
  size?: 'standard' | 'auth';
  /** Icon at the RTL start (right). */
  leadingIcon?: LucideIcon;
  /** Control at the RTL end (left): reveal, clear… */
  trailing?: ReactNode;
}

/** Input text direction follows the value (`dir="auto"`); emails and numbers stay readable inside RTL. */
export const TextInput = forwardRef<HTMLInputElement, TextInputProps>(function TextInput(
  { size = 'standard', leadingIcon: Leading, trailing, dir = 'auto', ...rest },
  ref,
) {
  return (
    <div className={cx(styles.wrap, size === 'auth' && styles.auth, rest['aria-invalid'] && styles.invalid, rest.disabled && styles.disabled, rest.readOnly && styles.readOnly)}>
      {Leading ? <Leading className={styles.leading} size={20} strokeWidth={1.75} aria-hidden="true" /> : null}
      <input ref={ref} className={styles.input} dir={dir} {...rest} />
      {trailing ? <div className={styles.trailing}>{trailing}</div> : null}
    </div>
  );
});

export interface PasswordInputProps extends Omit<TextInputProps, 'type' | 'trailing'> {}

export const PasswordInput = forwardRef<HTMLInputElement, PasswordInputProps>(function PasswordInput(props, ref) {
  const [visible, setVisible] = useState(false);
  const innerRef = useRef<HTMLInputElement | null>(null);

  const toggle = () => {
    const input = innerRef.current;
    const start = input?.selectionStart ?? null;
    const end = input?.selectionEnd ?? null;
    setVisible((value) => !value);
    // Keep the caret where it was after the type switch.
    window.setTimeout(() => {
      if (input && start !== null && end !== null && document.activeElement === input) input.setSelectionRange(start, end);
    });
  };

  return (
    <TextInput
      {...props}
      ref={(node) => {
        innerRef.current = node;
        if (typeof ref === 'function') ref(node);
        else if (ref) ref.current = node;
      }}
      type={visible ? 'text' : 'password'}
      dir="ltr"
      trailing={
        <button
          type="button"
          className={styles.inlineButton}
          onClick={toggle}
          aria-label={visible ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'}
          aria-pressed={visible}
          title={visible ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور'}
        >
          {visible ? <EyeOff size={20} strokeWidth={1.75} aria-hidden="true" /> : <Eye size={20} strokeWidth={1.75} aria-hidden="true" />}
        </button>
      }
    />
  );
});

export interface SearchInputProps extends Omit<TextInputProps, 'type' | 'trailing' | 'leadingIcon' | 'onChange' | 'value'> {
  value: string;
  onValueChange: (value: string) => void;
  clearLabel?: string;
}

export const SearchInput = forwardRef<HTMLInputElement, SearchInputProps>(function SearchInput(
  { value, onValueChange, clearLabel = 'مسح البحث', ...rest },
  ref,
) {
  const innerRef = useRef<HTMLInputElement | null>(null);
  return (
    <TextInput
      {...rest}
      ref={(node) => {
        innerRef.current = node;
        if (typeof ref === 'function') ref(node);
        else if (ref) ref.current = node;
      }}
      type="search"
      leadingIcon={Search}
      value={value}
      onChange={(event) => onValueChange(event.target.value)}
      onKeyDown={(event) => {
        if (event.key === 'Escape' && value) {
          event.preventDefault();
          onValueChange('');
        }
        rest.onKeyDown?.(event);
      }}
      trailing={
        value ? (
          <button
            type="button"
            className={styles.inlineButton}
            aria-label={clearLabel}
            title={clearLabel}
            onClick={() => {
              onValueChange('');
              innerRef.current?.focus();
            }}
          >
            <X size={20} strokeWidth={1.75} aria-hidden="true" />
          </button>
        ) : null
      }
    />
  );
});

export const Textarea = forwardRef<HTMLTextAreaElement, Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'className' | 'style'>>(function Textarea(
  { dir = 'auto', ...rest },
  ref,
) {
  return <textarea ref={ref} dir={dir} className={cx(styles.textarea, rest['aria-invalid'] && styles.invalid)} {...rest} />;
});
