import { useEffect, useMemo, useState } from 'react';
import { useAuth } from '../../app/auth';
import { announcementsApi } from '../../lib/api/announcements';
import { getAllPages } from '../../lib/api/endpoints';
import { groupsApi } from '../../lib/api/groups';
import { MESSAGES } from '../../lib/api/messages';
import type { Announcement } from '../../lib/api/types';
import { useOptionList } from '../../lib/useOptions';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/ui/Checkbox';
import { Dialog } from '../../components/ui/Dialog';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { Textarea, TextInput } from '../../components/ui/Input';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import { selectControl } from '../finance/selectControl';

/** The whole institute, as a select value. */
const INSTITUTE = 'institute';

interface AnnouncementDialogProps {
  open: boolean;
  /** null: a new announcement. */
  announcement: Announcement | null;
  onClose: () => void;
  onSaved: (announcement: Announcement) => void;
}

/** Publish an announcement (the administration to the institute or a group, a teacher to their groups), or edit one. */
export function AnnouncementDialog({ open, announcement, onClose, onSaved }: AnnouncementDialogProps) {
  const toast = useToast();
  const { perspective } = useAuth();
  const saving = useSubmission(['title', 'body', 'group_id']);
  const [title, setTitle] = useState('');
  const [body, setBody] = useState('');
  const [audience, setAudience] = useState('');
  const [pinned, setPinned] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const { reset } = saving;
  const groups = useOptionList((signal) => getAllPages((after, s) => groupsApi.page({}, after, s), signal), open && announcement === null, 'announcement-groups');
  const audienceOptions = useMemo(
    () => [
      ...(perspective === 'admin' ? [{ value: INSTITUTE, label: 'المعهد كله' }] : [{ value: '', label: groups.status === 'loading' ? 'جارٍ تحميل المجموعات…' : 'اختر المجموعة' }]),
      ...(groups.data ?? []).filter((group) => group.status === 'active' || group.status === 'planned').map((group) => ({ value: String(group.id), label: group.name })),
    ],
    [perspective, groups.data, groups.status],
  );

  useEffect(() => {
    if (!open) return;
    setTitle(announcement?.title ?? '');
    setBody(announcement?.body ?? '');
    setAudience(announcement ? '' : perspective === 'admin' ? INSTITUTE : '');
    setPinned(announcement?.is_pinned ?? false);
    setErrors({});
    reset();
  }, [open, announcement, perspective, reset]);

  const submit = async () => {
    const found: Record<string, string> = {};
    if (!title.trim()) found.title = MESSAGES.required;
    if (!body.trim()) found.body = MESSAGES.required;
    if (!announcement && !audience) found.group_id = 'اختر الجمهور.';
    setErrors(found);
    if (Object.keys(found).length > 0) return;
    const saved = await saving.run(() =>
      announcement
        ? announcementsApi.update(announcement.id, { title: title.trim(), body: body.trim(), is_pinned: pinned })
        : announcementsApi.create({ title: title.trim(), body: body.trim(), is_pinned: pinned, group_id: audience === INSTITUTE ? null : Number(audience) }),
    );
    if (saved) {
      toast.show('success', announcement ? 'حُفظ الإعلان.' : 'نُشر الإعلان وأُبلغ المعنيّون.');
      onSaved(saved);
    }
  };

  return (
    <Dialog
      open={open}
      title={announcement ? 'تعديل الإعلان' : 'إعلان جديد'}
      size="complex"
      busy={saving.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving.saving}>
            إلغاء
          </Button>
          <Button onClick={() => void submit()} loading={saving.saving}>
            {announcement ? 'احفظ التغييرات' : 'انشر الإعلان'}
          </Button>
        </>
      }
    >
      <div className={page.stack}>
        {saving.formError ? <Alert tone="error" live="assertive">{saving.formError}</Alert> : null}
        {announcement ? (
          <p className={page.muted}>الجمهور: {announcement.group ? announcement.group.name : 'المعهد كله'}</p>
        ) : (
          <FormField label="إلى" required hint="يصل إشعار لكل من في الجمهور." error={errors.group_id || saving.fieldErrors.group_id}>
            {(control) => <Select {...selectControl(control)} value={audience} options={audienceOptions} onChange={setAudience} />}
          </FormField>
        )}
        <FormField label="العنوان" required error={errors.title || saving.fieldErrors.title}>
          {(control) => <TextInput {...control} value={title} maxLength={200} onChange={(event) => setTitle(event.target.value)} />}
        </FormField>
        <FormField label="النص" required error={errors.body || saving.fieldErrors.body}>
          {(control) => <Textarea {...control} rows={6} maxLength={10000} value={body} onChange={(event) => setBody(event.target.value)} />}
        </FormField>
        <Checkbox label="ثبّت الإعلان في أعلى القائمة" checked={pinned} onChange={(event) => setPinned(event.target.checked)} />
      </div>
    </Dialog>
  );
}
