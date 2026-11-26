import { useMemo, useState, type FormEvent } from 'react';
import { BookOpen, CircleAlert, Download, ExternalLink, Pencil, Plus, RotateCw, Trash2 } from 'lucide-react';
import { materialsApi, type MaterialUpload } from '../../../lib/api/learning';
import { describeError, describeLoadError, MESSAGES } from '../../../lib/api/messages';
import type { Group, Material, MaterialType } from '../../../lib/api/types';
import { formatDateTime, formatFileSize, isoToLocalInput, localInputToIso } from '../../../lib/format';
import { MATERIAL_TYPE, optionsOf } from '../../../lib/labels';
import { materialExtensions, UPLOAD_LIMITS } from '../../../lib/uploads';
import { useResource } from '../../../lib/useKeyset';
import type { FieldSpec } from '../../../components/forms/entityForm';
import { EntityFormDialog } from '../../../components/forms/EntityFormDialog';
import { useSubmission } from '../../../components/forms/useSubmission';
import { Button, IconButton } from '../../../components/ui/Button';
import { Checkbox } from '../../../components/ui/Checkbox';
import { DataTable, type Column } from '../../../components/ui/DataTable';
import { Dialog } from '../../../components/ui/Dialog';
import { Alert, EmptyState, StatusChip, Tag } from '../../../components/ui/Display';
import { FileInput } from '../../../components/ui/FileInput';
import { FormField } from '../../../components/ui/FormField';
import { Textarea, TextInput } from '../../../components/ui/Input';
import { ConfirmDialog, RowMenu } from '../../../components/ui/Records';
import { Select } from '../../../components/ui/Select';
import { useToast } from '../../../components/ui/Toast';
import page from '../../../components/layout/Page.module.css';

/** Lecture materials: files and links in teaching order. The group's teacher adds, edits, schedules and removes them. */
export function MaterialsTab({ group, runs }: { group: Group; runs: boolean }) {
  const toast = useToast();
  const materials = useResource((signal) => materialsApi.list(group.id, signal), `materials-${group.id}`);
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<Material | null>(null);
  const [removing, setRemoving] = useState<Material | null>(null);
  const [downloading, setDownloading] = useState<number | null>(null);

  const download = async (material: Material) => {
    if (!material.download_path) return;
    setDownloading(material.id);
    try {
      await materialsApi.download(material.download_path);
    } catch (error) {
      toast.show('error', describeError(error, 'تعذّر تنزيل الملف. أعد المحاولة.'));
    } finally {
      setDownloading(null);
    }
  };

  const editFields = useMemo<FieldSpec[]>(
    () => [
      { name: 'title', label: 'العنوان', required: true, maxLength: 200, wide: true },
      ...(editing?.type === 'link' ? [{ name: 'external_url', label: 'الرابط', required: true, dir: 'ltr' as const, wide: true }] : []),
      { name: 'sort_order', label: 'الترتيب', kind: 'integer', hint: 'الأصغر يظهر أولاً.' },
      { name: 'description', label: 'الوصف', kind: 'textarea', wide: true, maxLength: 5000 },
    ],
    [editing?.type],
  );

  const columns: Column<Material>[] = [
    {
      key: 'title',
      header: 'المادة',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.title}</span>
          {row.description ? <span className={page.secondaryLine}>{row.description}</span> : null}
        </span>
      ),
    },
    { key: 'type', header: 'النوع', cell: (row) => <Tag>{MATERIAL_TYPE[row.type]}</Tag> },
    { key: 'size', header: 'الحجم', numeric: true, hideOnMobile: true, cell: (row) => (row.file_size ? <bdi dir="ltr">{formatFileSize(row.file_size)}</bdi> : '—') },
    {
      key: 'published',
      header: 'النشر',
      hideOnMobile: !runs,
      cell: (row) =>
        row.is_published ? (
          <StatusChip tone="success" label="منشورة" />
        ) : (
          <span className={page.cellStack}>
            <StatusChip tone="warning" label="مجدولة" />
            <bdi dir="ltr" className={page.secondaryLine}>{formatDateTime(row.published_at)}</bdi>
          </span>
        ),
    },
    {
      key: 'open',
      header: 'فتح',
      action: true,
      hideHeader: true,
      cell: (row) =>
        row.type === 'link' && row.external_url ? (
          <a href={row.external_url} target="_blank" rel="noopener noreferrer" className={page.link} aria-label={`فتح ${row.title} في نافذة جديدة`}>
            <ExternalLink size={20} strokeWidth={1.75} aria-hidden="true" />
          </a>
        ) : (
          <IconButton icon={Download} label={`تنزيل ${row.title}`} onClick={() => void download(row)} disabled={downloading === row.id} />
        ),
    },
    ...(runs
      ? [
          {
            key: 'actions',
            header: 'الإجراءات',
            action: true,
            hideHeader: true,
            cell: (row: Material) => (
              <RowMenu
                label={`إجراءات ${row.title}`}
                items={[
                  { key: 'edit', label: 'تعديل', icon: Pencil, onSelect: () => setEditing(row) },
                  { key: 'delete', label: 'حذف', icon: Trash2, tone: 'danger', onSelect: () => setRemoving(row) },
                ]}
              />
            ),
          },
        ]
      : []),
  ];

  return (
    <div className={page.stack}>
      {runs ? (
        <div className={page.sectionHeader}>
          <p className={page.muted}>يصل إشعار لطلاب المجموعة عند نشر كل مادة.</p>
          <Button icon={Plus} onClick={() => setAdding(true)}>
            أضف مادة
          </Button>
        </div>
      ) : null}
      <DataTable
        caption="المحاضرات والمواد"
        columns={columns}
        rows={materials.data ?? []}
        rowKey={(row) => String(row.id)}
        status={materials.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل المواد" description={describeLoadError(materials.error)} action={<Button variant="secondary" icon={RotateCw} onClick={materials.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={BookOpen} title="لا توجد محاضرات أو مواد بعد." action={runs ? <Button icon={Plus} onClick={() => setAdding(true)}>أضف مادة</Button> : undefined} />}
      />
      <MaterialDialog
        open={adding}
        groupId={group.id}
        onClose={() => setAdding(false)}
        onSaved={() => {
          setAdding(false);
          materials.reload();
        }}
      />
      <EntityFormDialog
        open={editing !== null}
        title="تعديل المادة"
        fields={editFields}
        record={editing ? { ...editing } : null}
        mode="edit"
        size="standard"
        columns={1}
        submitLabel="احفظ التغييرات"
        successMessage="حُفظت المادة."
        send={(payload) => materialsApi.update(editing?.id ?? 0, payload)}
        onSaved={() => {
          setEditing(null);
          materials.reload();
        }}
        onClose={() => setEditing(null)}
      />
      <ConfirmDialog
        open={removing !== null}
        title="حذف المادة"
        description={<p>ستُحذف «{removing?.title}» وملفها نهائياً من المجموعة.</p>}
        confirmLabel="احذف المادة"
        tone="danger"
        successMessage="حُذفت المادة."
        onConfirm={() => materialsApi.remove(removing?.id ?? 0)}
        onDone={() => {
          setRemoving(null);
          materials.reload();
        }}
        onClose={() => setRemoving(null)}
      />
    </div>
  );
}

const FIELD_NAMES = ['type', 'title', 'description', 'file', 'external_url', 'sort_order', 'published_at'] as const;

function MaterialDialog({ open, groupId, onClose, onSaved }: { open: boolean; groupId: number; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const submission = useSubmission(FIELD_NAMES);
  const [type, setType] = useState<MaterialType>('pdf');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [file, setFile] = useState<File | null>(null);
  const [url, setUrl] = useState('');
  const [sortOrder, setSortOrder] = useState('');
  const [schedule, setSchedule] = useState(false);
  const [publishAt, setPublishAt] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});

  const close = () => {
    setTitle('');
    setDescription('');
    setFile(null);
    setUrl('');
    setSortOrder('');
    setSchedule(false);
    setPublishAt('');
    setErrors({});
    submission.reset();
    onClose();
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    const problems: Record<string, string> = {};
    if (!title.trim()) problems.title = MESSAGES.required;
    if (type === 'link' && !/^https?:\/\/\S+$/i.test(url.trim())) problems.external_url = 'أدخل رابطاً كاملاً يبدأ بـ https://';
    if (type !== 'link' && !file) problems.file = 'اختر الملف.';
    if (sortOrder && !/^\d+$/.test(sortOrder)) problems.sort_order = 'أدخل رقماً صحيحاً.';
    if (schedule && !localInputToIso(publishAt)) problems.published_at = 'حدّد موعد النشر.';
    setErrors(problems);
    if (Object.keys(problems).length > 0) return;
    const input: MaterialUpload = {
      type,
      title: title.trim(),
      description: description.trim() || null,
      sort_order: sortOrder ? Number(sortOrder) : null,
      published_at: schedule ? localInputToIso(publishAt) : null,
      file: type === 'link' ? null : file,
      external_url: type === 'link' ? url.trim() : null,
    };
    const saved = await submission.run(() => materialsApi.create(groupId, input));
    if (saved) {
      toast.show('success', saved.is_published ? 'نُشرت المادة.' : 'جُدولت المادة للنشر.');
      close();
      onSaved();
    }
  };

  const fieldError = (name: string) => errors[name] ?? submission.fieldErrors[name];

  return (
    <Dialog
      open={open}
      title="أضف مادة"
      description="ملف PDF أو فيديو أو أي ملف مسموح، أو رابط خارجي."
      size="complex"
      busy={submission.saving}
      onClose={close}
      footer={
        <>
          <Button variant="secondary" onClick={close} disabled={submission.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="material-form" loading={submission.saving}>
            {schedule ? 'جدول المادة' : 'انشر المادة'}
          </Button>
        </>
      }
    >
      <form id="material-form" onSubmit={submit} noValidate className={page.stack}>
        {submission.formError ? <Alert tone="error" live="assertive">{submission.formError}</Alert> : null}
        <div className={page.formGrid}>
          <FormField label="النوع" required error={fieldError('type')}>
            {(control) => (
              <Select
                {...control}
                value={type}
                options={optionsOf(MATERIAL_TYPE)}
                onChange={(next) => {
                  setType(next);
                  setFile(null);
                }}
              />
            )}
          </FormField>
          <FormField label="الترتيب" hint="الأصغر يظهر أولاً." error={fieldError('sort_order')}>
            {(control) => <TextInput {...control} inputMode="numeric" dir="ltr" value={sortOrder} onChange={(event) => setSortOrder(event.target.value)} />}
          </FormField>
          <div className={page.wide}>
            <FormField label="العنوان" required error={fieldError('title')}>
              {(control) => <TextInput {...control} value={title} maxLength={200} onChange={(event) => setTitle(event.target.value)} />}
            </FormField>
          </div>
          <div className={page.wide}>
            {type === 'link' ? (
              <FormField label="الرابط" required error={fieldError('external_url')}>
                {(control) => <TextInput {...control} dir="ltr" type="url" placeholder="https://" value={url} onChange={(event) => setUrl(event.target.value)} />}
              </FormField>
            ) : (
              <FormField label="الملف" required error={fieldError('file')}>
                {(control) => (
                  <FileInput
                    {...control}
                    value={file}
                    onChange={(next) => {
                      setFile(next);
                      setErrors((current) => ({ ...current, file: '' }));
                    }}
                    extensions={materialExtensions(type)}
                    maxKb={UPLOAD_LIMITS.materials.maxKb}
                    onReject={(message) => setErrors((current) => ({ ...current, file: message }))}
                  />
                )}
              </FormField>
            )}
          </div>
          <div className={page.wide}>
            <FormField label="الوصف" error={fieldError('description')}>
              {(control) => <Textarea {...control} rows={3} maxLength={5000} value={description} onChange={(event) => setDescription(event.target.value)} />}
            </FormField>
          </div>
          <div className={page.wide}>
            <Checkbox label="انشرها لاحقاً في موعد محدد" checked={schedule} onChange={(event) => setSchedule(event.target.checked)} />
          </div>
          {schedule ? (
            <div className={page.wide}>
              <FormField label="موعد النشر" required error={fieldError('published_at')}>
                {(control) => <TextInput {...control} type="datetime-local" dir="ltr" value={publishAt || isoToLocalInput(null)} onChange={(event) => setPublishAt(event.target.value)} />}
              </FormField>
            </div>
          ) : null}
        </div>
      </form>
    </Dialog>
  );
}
