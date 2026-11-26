import { useRef } from 'react';
import { FileUp, X } from 'lucide-react';
import { cx } from '../../lib/cx';
import { formatFileSize } from '../../lib/format';
import styles from './FileInput.module.css';

interface FileInputProps {
  value: File | null;
  onChange: (file: File | null) => void;
  /** Allowed extensions without the dot, e.g. ['pdf', 'docx']. */
  extensions: readonly string[];
  /** Largest accepted size in kilobytes, the unit of the API limits. */
  maxKb: number;
  /** Reports a client-side rejection (type or size) so the field can show it. */
  onReject: (message: string) => void;
  id?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: true;
  disabled?: boolean;
}

/**
 * Picks one file for upload. The native input stays in the accessibility tree behind a styled button; the chosen
 * file shows its name and size with a remove action. Type and size are checked before anything is sent.
 */
export function FileInput({ value, onChange, extensions, maxKb, onReject, id, disabled, ...aria }: FileInputProps) {
  const inputRef = useRef<HTMLInputElement>(null);

  const choose = (file: File | undefined) => {
    if (!file) return;
    const extension = file.name.includes('.') ? file.name.split('.').pop()!.toLowerCase() : '';
    if (!extensions.includes(extension)) {
      onReject(`نوع الملف غير مسموح. الأنواع المسموحة: ${extensions.join('، ')}.`);
      return;
    }
    if (file.size > maxKb * 1024) {
      onReject(`حجم الملف أكبر من المسموح (${formatFileSize(maxKb * 1024)}).`);
      return;
    }
    onChange(file);
  };

  return (
    <div className={cx(styles.wrap, aria['aria-invalid'] && styles.invalid)}>
      <input
        ref={inputRef}
        id={id}
        type="file"
        className={styles.native}
        accept={extensions.map((extension) => `.${extension}`).join(',')}
        disabled={disabled}
        aria-describedby={aria['aria-describedby']}
        aria-invalid={aria['aria-invalid']}
        onChange={(event) => {
          choose(event.target.files?.[0]);
          event.target.value = '';
        }}
      />
      {value ? (
        <div className={styles.chosen}>
          <FileUp size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
          <span className={styles.name}>{value.name}</span>
          <bdi dir="ltr" className={styles.size}>
            {formatFileSize(value.size)}
          </bdi>
          <button type="button" className={styles.remove} aria-label={`إزالة الملف ${value.name}`} onClick={() => onChange(null)} disabled={disabled}>
            <X size={16} strokeWidth={1.75} aria-hidden="true" />
          </button>
        </div>
      ) : (
        <button type="button" className={styles.pick} onClick={() => inputRef.current?.click()} disabled={disabled}>
          <FileUp size={20} strokeWidth={1.75} aria-hidden="true" />
          <span>اختر ملفاً</span>
          <span className={styles.limit}>
            حتى <bdi dir="ltr">{formatFileSize(maxKb * 1024)}</bdi>
          </span>
        </button>
      )}
    </div>
  );
}
