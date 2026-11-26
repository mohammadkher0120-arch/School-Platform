import { CircleAlert, History, RotateCw } from 'lucide-react';
import { describeLoadError } from '../../../lib/api/messages';
import type { Correction } from '../../../lib/api/types';
import { formatDateTime } from '../../../lib/format';
import { useResource } from '../../../lib/useKeyset';
import { Button } from '../../../components/ui/Button';
import { Dialog } from '../../../components/ui/Dialog';
import { EmptyState } from '../../../components/ui/Display';
import { FeedItem, FeedList, FeedSkeleton } from '../../../components/ui/Feed';

interface CorrectionHistoryProps {
  open: boolean;
  title: string;
  load: (signal: AbortSignal) => Promise<Correction[]>;
  cacheKey: string;
  /** Turns a stored value (a status key or a score) into what people read. */
  present: (value: string | null) => string;
  onClose: () => void;
}

/** The append-only history of a record: old and new value, the reason, who changed it and when. */
export function CorrectionHistory({ open, title, load, cacheKey, present, onClose }: CorrectionHistoryProps) {
  return (
    <Dialog open={open} title={title} description="سجل لا يُعدَّل ولا يُحذف." onClose={onClose} footer={<Button variant="secondary" onClick={onClose}>إغلاق</Button>}>
      {open ? <HistoryBody load={load} cacheKey={cacheKey} present={present} /> : null}
    </Dialog>
  );
}

function HistoryBody({ load, cacheKey, present }: Pick<CorrectionHistoryProps, 'load' | 'cacheKey' | 'present'>) {
  const history = useResource(load, cacheKey);
  if (history.status === 'loading') return <FeedSkeleton rows={2} />;
  if (history.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل السجل" description={describeLoadError(history.error)} action={<Button variant="secondary" icon={RotateCw} onClick={history.reload}>إعادة المحاولة</Button>} />;
  }
  const items = history.data ?? [];
  if (items.length === 0) return <EmptyState icon={History} title="لم يُصحَّح هذا السجل من قبل." />;
  return (
    <FeedList label="التصحيحات">
      {items.map((item) => (
        <FeedItem
          key={item.id}
          unread={false}
          icon={History}
          title={`${present(item.old_value)} ← ${present(item.new_value)}`}
          body={item.reason}
          meta={
            <>
              <span>{item.corrected_by?.name}</span> <bdi dir="ltr">{formatDateTime(item.created_at)}</bdi>
            </>
          }
        />
      ))}
    </FeedList>
  );
}
