import { useRef } from 'react';
import { FileUp, X } from 'lucide-react';
import { cx } from '../../lib/cx';
import { formatFileSize } from '../../lib/format';
import styles from './FileInput.module.css';
import { countOf, NOUNS } from '../../lib/arabicCount';

interface FilesInputProps {
  value: File[];
  onChange: (files: File[]) => void;
  /** Allowed extensions without the dot, e.g. ['pdf', 'jpg']. */
  extensions: readonly string[];
  /** Largest accepted size per file in kilobytes, the unit of the API limits. */
  maxKb: number;
  /** How many more files may be added (the record's limit minus the files it already has). */
  maxFiles: number;
  /** Reports a client-side rejection (type, size or count) so the field can show it. */
  onReject: (message: string) => void;
  id?: string;
  'aria-describedby'?: string;
  'aria-invalid'?: true;
  disabled?: boolean;
}

/**
 * Picks several files for upload (photos of handwritten answers, a PDF, a worksheet…). Each file is checked for type
 * and size before anything is sent; the chosen files are listed with a remove action, and more can be added up to
 * the limit.
 */
export function FilesInput({ value, onChange, extensions, maxKb, maxFiles, onReject, id, disabled, ...aria }: FilesInputProps) {
  const inputRef = useRef<HTMLInputElement>(null);
  const room = Math.max(0, maxFiles - value.length);

  const choose = (list: FileList | null) => {
    const picked = Array.from(list ?? []);
    if (picked.length === 0) return;
    const accepted: File[] = [];
    for (const file of picked) {
      const extension = file.name.includes('.') ? file.name.split('.').pop()!.toLowerCase() : '';
      if (!extensions.includes(extension)) {
        onReject(`نوع الملف «${file.name}» غير مسموح. الأنواع المسموحة: ${extensions.join('، ')}.`);
        return;
      }
      if (file.size > maxKb * 1024) {
        onReject(`حجم الملف «${file.name}» أكبر من المسموح (${formatFileSize(maxKb * 1024)}).`);
        return;
      }
      accepted.push(file);
    }
    if (accepted.length > room) {
      onReject(room === 0 ? 'لا يمكن إضافة ملفات أخرى.' : `يمكنك إضافة ${countOf(room, NOUNS.file)} فقط.`);
      return;
    }
    onChange([...value, ...accepted]);
  };

  return (
    <div className={cx(styles.list, aria['aria-invalid'] && styles.invalid)}>
      <input
        ref={inputRef}
        id={id}
        type="file"
        multiple
        className={styles.native}
        accept={extensions.map((extension) => `.${extension}`).join(',')}
        disabled={disabled || room === 0}
        aria-describedby={aria['aria-describedby']}
        aria-invalid={aria['aria-invalid']}
        onChange={(event) => {
          choose(event.target.files);
          event.target.value = '';
        }}
      />
      {value.map((file, index) => (
        <div key={`${file.name}-${index}`} className={styles.chosen}>
          <FileUp size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
          <span className={styles.name}>{file.name}</span>
          <bdi dir="ltr" className={styles.size}>
            {formatFileSize(file.size)}
          </bdi>
          <button
            type="button"
            className={styles.remove}
            aria-label={`إزالة الملف ${file.name}`}
            onClick={() => onChange(value.filter((_, i) => i !== index))}
            disabled={disabled}
          >
            <X size={16} strokeWidth={1.75} aria-hidden="true" />
          </button>
        </div>
      ))}
      {room > 0 ? (
        <button type="button" className={styles.pick} onClick={() => inputRef.current?.click()} disabled={disabled}>
          <FileUp size={20} strokeWidth={1.75} aria-hidden="true" />
          <span>{value.length === 0 ? 'اختر ملفات' : 'أضف ملفات أخرى'}</span>
          <span className={styles.limit}>
            حتى <bdi dir="ltr">{formatFileSize(maxKb * 1024)}</bdi> للملف
          </span>
        </button>
      ) : null}
    </div>
  );
}
