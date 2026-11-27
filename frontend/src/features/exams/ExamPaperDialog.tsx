import { useEffect, useState } from 'react';
import { Upload } from 'lucide-react';
import { attachmentsApi, examsApi } from '../../lib/api/learning';
import { describeError } from '../../lib/api/messages';
import type { Attachment, Exam } from '../../lib/api/types';
import { MAX_FILES, UPLOAD_LIMITS } from '../../lib/uploads';
import { useSubmission } from '../../components/forms/useSubmission';
import { AttachmentList } from '../../components/ui/AttachmentList';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FilesInput } from '../../components/ui/FilesInput';
import { FormField } from '../../components/ui/FormField';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';

/**
 * The exam paper: files the students open when the exam starts (a PDF of the questions, images…). It can change until
 * the first student starts.
 */
export function ExamPaperDialog({ exam, onClose, onChanged }: { exam: Exam | null; onClose: () => void; onChanged: () => void }) {
  const toast = useToast();
  const uploading = useSubmission(['attachments']);
  const [files, setFiles] = useState<File[]>([]);
  const [existing, setExisting] = useState<Attachment[]>([]);
  const [removing, setRemoving] = useState<number[]>([]);
  const [error, setError] = useState('');
  const locked = (exam?.attempts_count ?? 0) > 0;
  const { reset } = uploading;

  useEffect(() => {
    setExisting(exam?.attachments ?? []);
    setFiles([]);
    setError('');
    reset();
  }, [exam, reset]);

  const upload = async () => {
    if (!exam || files.length === 0) return;
    const saved = await uploading.run(() => examsApi.addFiles(exam.id, files));
    if (saved) {
      setExisting(saved.attachments ?? []);
      setFiles([]);
      toast.show('success', 'رُفعت ورقة الامتحان.');
      onChanged();
    }
  };

  const remove = async (file: Attachment) => {
    setRemoving((current) => [...current, file.id]);
    try {
      await attachmentsApi.remove(file.id);
      setExisting((current) => current.filter((item) => item.id !== file.id));
      onChanged();
    } catch (reason) {
      toast.show('error', describeError(reason, 'تعذّر حذف الملف. أعد المحاولة.'));
    } finally {
      setRemoving((current) => current.filter((id) => id !== file.id));
    }
  };

  return (
    <Dialog open={exam !== null} title={`ورقة «${exam?.title ?? ''}»`} description="يرى الطلاب هذه الملفات عند بدء الامتحان فقط." size="complex" busy={uploading.saving} onClose={onClose} footer={<Button variant="secondary" onClick={onClose} disabled={uploading.saving}>إغلاق</Button>}>
      <div className={page.stack}>
        {locked ? <Alert tone="info">بدأ طالب الامتحان: يمكنك إضافة ملفات، ولا يمكن حذف الموجودة.</Alert> : null}
        {uploading.formError ? <Alert tone="error" live="assertive">{uploading.formError}</Alert> : null}
        <AttachmentList label="ورقة الامتحان" files={existing} onRemove={locked ? undefined : (file) => void remove(file)} removingIds={removing} emptyText="لم تُرفع ورقة امتحان بعد." />
        <FormField label="أضف ملفات" error={error || uploading.fieldErrors.attachments}>
          {(control) => (
            <FilesInput
              {...control}
              value={files}
              onChange={(next) => {
                setFiles(next);
                setError('');
              }}
              extensions={UPLOAD_LIMITS.homework.extensions}
              maxKb={UPLOAD_LIMITS.homework.maxKb}
              maxFiles={MAX_FILES - existing.length}
              onReject={setError}
              disabled={uploading.saving}
            />
          )}
        </FormField>
        <div>
          <Button icon={Upload} onClick={() => void upload()} loading={uploading.saving} disabled={files.length === 0}>
            ارفع الملفات
          </Button>
        </div>
      </div>
    </Dialog>
  );
}
