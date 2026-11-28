import { useState } from 'react';
import { Download, FileText, Image as ImageIcon, Music, Trash2 } from 'lucide-react';
import { attachmentsApi } from '../../lib/api/learning';
import { describeError } from '../../lib/api/messages';
import type { Attachment } from '../../lib/api/types';
import { formatFileSize } from '../../lib/format';
import { Dialog } from './Dialog';
import { useToast } from './Toast';
import styles from './AttachmentList.module.css';

interface AttachmentListProps {
  files: readonly Attachment[];
  /** Accessible name of the list, e.g. «ملفات الوظيفة». */
  label: string;
  /** Called with a file to remove; omitted when the viewer may not remove files. */
  onRemove?: (file: Attachment) => void;
  /** The files being removed right now (their buttons are disabled). */
  removingIds?: readonly number[];
  emptyText?: string;
}

function iconOf(mimeType: string) {
  if (mimeType.startsWith('image/')) return ImageIcon;
  if (mimeType.startsWith('audio/')) return Music;
  return FileText;
}

/**
 * Files of a record: name, size, download, and an optional remove action. Images also show as thumbnails that open
 * larger in a dialog, so a teacher reads a photographed solution without downloading it.
 */
export function AttachmentList({ files, label, onRemove, removingIds = [], emptyText }: AttachmentListProps) {
  const toast = useToast();
  const [downloading, setDownloading] = useState<number | null>(null);
  const [viewing, setViewing] = useState<Attachment | null>(null);

  if (files.length === 0) return emptyText ? <p className={styles.empty}>{emptyText}</p> : null;

  const download = async (file: Attachment) => {
    setDownloading(file.id);
    try {
      await attachmentsApi.download(file.download_path);
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل الملف. أعد المحاولة.'));
    } finally {
      setDownloading(null);
    }
  };

  const images = files.filter((file) => file.mime_type.startsWith('image/'));

  return (
    <>
      {images.length > 0 ? (
        <ul className={styles.thumbs} aria-label={`معاينة ${label}`}>
          {images.map((file) => (
            <li key={file.id}>
              <button type="button" className={styles.thumb} onClick={() => setViewing(file)} aria-label={`عرض ${file.name}`}>
                <img src={file.download_path} alt="" loading="lazy" />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    <ul className={styles.list} aria-label={label}>
      {files.map((file) => {
        const Icon = iconOf(file.mime_type);
        return (
          <li key={file.id} className={styles.item}>
            <Icon size={20} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
            <span className={styles.name}>{file.name}</span>
            <bdi dir="ltr" className={styles.size}>
              {formatFileSize(file.size)}
            </bdi>
            <button type="button" className={styles.action} onClick={() => void download(file)} disabled={downloading === file.id} aria-label={`تنزيل ${file.name}`}>
              <Download size={18} strokeWidth={1.75} aria-hidden="true" />
            </button>
            {onRemove ? (
              <button type="button" className={styles.action} onClick={() => onRemove(file)} disabled={removingIds.includes(file.id)} aria-label={`حذف ${file.name}`}>
                <Trash2 size={18} strokeWidth={1.75} aria-hidden="true" />
              </button>
            ) : null}
          </li>
        );
      })}
    </ul>
      <Dialog open={viewing !== null} title={viewing?.name ?? ''} size="wide" onClose={() => setViewing(null)}>
        {viewing ? <img src={viewing.download_path} alt={viewing.name} className={styles.preview} /> : null}
      </Dialog>
    </>
  );
}
