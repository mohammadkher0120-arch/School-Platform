import { useCallback, useMemo, useState } from 'react';
import { ApiError } from '../../lib/api/client';
import { conflictMessage, describeError, fieldErrorsFrom, MESSAGES } from '../../lib/api/messages';

/*
 * One form model for every add/edit screen. Field specs describe the backend contract; the hook validates early,
 * builds the exact payload (create: omit blanks; edit: only changed fields, a cleared nullable field is sent as null)
 * and maps 409/422 answers back to Arabic banner and field messages.
 */

export type FieldKind = 'text' | 'email' | 'date' | 'select' | 'boolean' | 'textarea' | 'integer' | 'password' | 'money' | 'time';

export interface FieldOption {
  value: string;
  label: string;
}

export interface FieldSpec {
  name: string;
  label: string;
  kind?: FieldKind;
  required?: boolean;
  options?: FieldOption[];
  dir?: 'ltr' | 'auto';
  placeholder?: string;
  hint?: string;
  /** Occupies the whole row of the two-column grid. */
  wide?: boolean;
  /** How the value is sent: `string` (default), `integer` (JSON number) or `decimal` (id as a decimal string). */
  as?: 'string' | 'integer' | 'decimal';
  /** Shown read-only on edit and never sent (immutable codes and numbers). */
  immutable?: boolean;
  createOnly?: boolean;
  editOnly?: boolean;
  maxLength?: number;
}

export type FormValues = Record<string, string | boolean>;
export type FormMode = 'create' | 'edit';

const DATE = /^\d{4}-\d{2}-\d{2}$/;
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const INTEGER = /^\d+$/;
/** Money as the API accepts it: up to 12 integer digits and 2 decimals, sent as a string. */
const MONEY = /^(?:0|[1-9]\d{0,11})(?:\.\d{1,2})?$/;
const TIME = /^(?:[01]\d|2[0-3]):[0-5]\d$/;
const PASSWORD_MIN = 12;

export function visibleFields(fields: FieldSpec[], mode: FormMode): FieldSpec[] {
  return fields.filter((field) => !(mode === 'edit' && field.createOnly) && !(mode === 'create' && field.editOnly));
}

function blankValue(field: FieldSpec): string | boolean {
  return field.kind === 'boolean' ? false : '';
}

export function toFormValues(fields: FieldSpec[], source: Record<string, unknown> | null): FormValues {
  const values: FormValues = {};
  for (const field of fields) {
    const raw = source?.[field.name];
    if (field.kind === 'boolean') values[field.name] = raw === undefined || raw === null ? false : Boolean(raw);
    else values[field.name] = raw === undefined || raw === null ? '' : String(raw);
  }
  return values;
}

function convert(field: FieldSpec, value: string | boolean): unknown {
  if (field.kind === 'boolean') return Boolean(value);
  const text = String(value).trim();
  if (text === '') return null;
  if (field.as === 'integer' || field.kind === 'integer') return Number(text);
  return text;
}

export function validateValues(fields: FieldSpec[], values: FormValues, mode: FormMode): Record<string, string> {
  const errors: Record<string, string> = {};
  for (const field of visibleFields(fields, mode)) {
    if (field.kind === 'boolean' || (mode === 'edit' && field.immutable)) continue;
    const text = String(values[field.name] ?? '').trim();
    if (!text) {
      if (field.required) errors[field.name] = MESSAGES.required;
      continue;
    }
    if (field.kind === 'date' && !DATE.test(text)) errors[field.name] = 'أدخل تاريخاً صحيحاً بصيغة YYYY-MM-DD.';
    else if (field.kind === 'email' && !EMAIL.test(text)) errors[field.name] = MESSAGES.invalidEmail;
    else if (field.kind === 'integer' && !INTEGER.test(text)) errors[field.name] = 'أدخل رقماً صحيحاً.';
    else if (field.kind === 'money' && !MONEY.test(text)) errors[field.name] = 'أدخل مبلغاً صحيحاً بمنزلتين عشريتين على الأكثر، مثل 150 أو 150.50.';
    else if (field.kind === 'time' && !TIME.test(text)) errors[field.name] = 'أدخل وقتاً صحيحاً بصيغة HH:MM.';
    else if (field.kind === 'password' && text.length < PASSWORD_MIN) errors[field.name] = MESSAGES.passwordMin;
    else if (field.maxLength && text.length > field.maxLength) errors[field.name] = 'القيمة أطول من المسموح.';
  }
  return errors;
}

export function buildPayload(fields: FieldSpec[], values: FormValues, initial: FormValues, mode: FormMode): Record<string, unknown> {
  const body: Record<string, unknown> = {};
  for (const field of visibleFields(fields, mode)) {
    const value = values[field.name] ?? blankValue(field);
    if (mode === 'create') {
      const converted = convert(field, value);
      if (converted !== null) body[field.name] = converted;
      continue;
    }
    if (field.immutable) continue;
    const before = initial[field.name] ?? blankValue(field);
    const changed = typeof value === 'string' && typeof before === 'string' ? value.trim() !== before.trim() : value !== before;
    if (changed) body[field.name] = convert(field, value);
  }
  return body;
}

export interface EntityForm {
  values: FormValues;
  errors: Record<string, string>;
  formError: string | null;
  saving: boolean;
  dirty: boolean;
  set: (name: string, value: string | boolean) => void;
  reset: (values: FormValues) => void;
  /** Validates, builds the payload and runs `send`; returns the result or null when it did not save. */
  submit: <T>(send: (payload: Record<string, unknown>) => Promise<T>) => Promise<T | null>;
  setFormError: (message: string | null) => void;
}

export function useEntityForm(fields: FieldSpec[], initialValues: FormValues, mode: FormMode): EntityForm {
  const [initial, setInitial] = useState(initialValues);
  const [values, setValues] = useState(initialValues);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const set = useCallback((name: string, value: string | boolean) => {
    setValues((current) => ({ ...current, [name]: value }));
    setErrors((current) => {
      if (!current[name]) return current;
      const next = { ...current };
      delete next[name];
      return next;
    });
  }, []);

  const reset = useCallback((next: FormValues) => {
    setInitial(next);
    setValues(next);
    setErrors({});
    setFormError(null);
  }, []);

  const dirty = useMemo(() => Object.keys(values).some((key) => values[key] !== initial[key]), [values, initial]);

  const submit = useCallback(
    async <T,>(send: (payload: Record<string, unknown>) => Promise<T>): Promise<T | null> => {
      const problems = validateValues(fields, values, mode);
      setErrors(problems);
      setFormError(null);
      if (Object.keys(problems).length > 0) {
        focusField(Object.keys(problems)[0]!);
        return null;
      }
      const payload = buildPayload(fields, values, initial, mode);
      if (mode === 'edit' && Object.keys(payload).length === 0) return null;
      setSaving(true);
      try {
        return await send(payload);
      } catch (error) {
        const fieldErrors = fieldErrorsFrom(error, fields.map((field) => field.name));
        if (Object.keys(fieldErrors).length > 0) {
          setErrors(fieldErrors);
          setFormError(MESSAGES.validation);
          focusField(Object.keys(fieldErrors)[0]!);
        } else if (error instanceof ApiError && error.status === 409) {
          setFormError(conflictMessage(error));
        } else if (error instanceof ApiError && error.status === 404) {
          setFormError('أحد السجلات المختارة لم يعد موجوداً. حدّث البيانات وأعد المحاولة.');
        } else {
          setFormError(describeError(error));
        }
        return null;
      } finally {
        setSaving(false);
      }
    },
    [fields, values, initial, mode],
  );

  return { values, errors, formError, saving, dirty, set, reset, submit, setFormError };
}

function focusField(name: string) {
  window.setTimeout(() => {
    document.querySelector<HTMLElement>(`[data-field="${CSS.escape(name)}"] input, [data-field="${CSS.escape(name)}"] textarea, [data-field="${CSS.escape(name)}"] button`)?.focus();
  });
}
