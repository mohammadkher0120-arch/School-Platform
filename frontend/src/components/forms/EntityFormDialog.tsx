import { useEffect, useMemo, useRef, type FormEvent, type ReactNode } from 'react';
import { Button } from '../ui/Button';
import { Dialog } from '../ui/Dialog';
import { Alert } from '../ui/Display';
import { useToast } from '../ui/Toast';
import { toFormValues, useEntityForm, type FieldSpec, type FormMode } from './entityForm';
import { FormFields } from './FormFields';
import styles from './FormFields.module.css';

interface EntityFormDialogProps<T> {
  open: boolean;
  title: string;
  description?: string;
  fields: FieldSpec[];
  /** Current record for edit; null for create. */
  record: Record<string, unknown> | null;
  mode: FormMode;
  submitLabel: string;
  /** Toast after the server confirmed the write, e.g. «حُفظ القسم.». */
  successMessage: string;
  send: (payload: Record<string, unknown>) => Promise<T>;
  onSaved: (result: T) => void;
  onClose: () => void;
  size?: 'standard' | 'complex';
  columns?: 1 | 2;
  /** Extra content above the fields (an explanation, a read-only summary). */
  intro?: ReactNode;
  /** Primary button tone; destructive decisions use `danger`. */
  tone?: 'primary' | 'danger';
}

/** Add/edit dialog for any record, driven by field specs (one implementation for every screen). */
export function EntityFormDialog<T>({
  open,
  title,
  description,
  fields,
  record,
  mode,
  submitLabel,
  successMessage,
  send,
  onSaved,
  onClose,
  size = 'complex',
  columns = 2,
  intro,
  tone = 'primary',
}: EntityFormDialogProps<T>) {
  const toast = useToast();
  const initial = useMemo(() => toFormValues(fields, record), [fields, record]);
  const form = useEntityForm(fields, initial, mode);
  const { reset } = form;
  // Field lists may be rebuilt on every parent render (options arriving); reset only when the dialog opens or the record changes.
  const fieldsRef = useRef(fields);
  fieldsRef.current = fields;

  useEffect(() => {
    if (open) reset(toFormValues(fieldsRef.current, record));
  }, [open, record, reset]);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (form.saving) return;
    if (mode === 'edit' && !form.dirty) {
      onClose();
      return;
    }
    const result = await form.submit(send);
    if (result === null) return;
    toast.show('success', successMessage);
    onSaved(result);
  };

  const formId = `entity-form-${title.replace(/\s+/g, '-')}`;

  return (
    <Dialog
      open={open}
      title={title}
      description={description}
      size={size}
      busy={form.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={form.saving}>
            إلغاء
          </Button>
          <Button type="submit" form={formId} variant={tone === 'danger' ? 'danger' : 'primary'} loading={form.saving}>
            {submitLabel}
          </Button>
        </>
      }
    >
      <form id={formId} className={styles.dialogForm} onSubmit={onSubmit} noValidate>
        {intro}
        {form.formError ? (
          <Alert tone="error" live="assertive">
            {form.formError}
          </Alert>
        ) : null}
        <FormFields fields={fields} form={form} mode={mode} columns={columns} />
      </form>
    </Dialog>
  );
}
