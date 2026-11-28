import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { getAllPages } from '../../lib/api/endpoints';
import { coursesApi } from '../../lib/api/courses';
import { groupsApi, type GroupPayload } from '../../lib/api/groups';
import { teachersApi } from '../../lib/api/people';
import { ApiError } from '../../lib/api/client';
import { conflictMessage, describeError, fieldErrorsFrom, MESSAGES } from '../../lib/api/messages';
import type { Group, GroupStatus, Weekday } from '../../lib/api/types';
import { GROUP_STATUS, optionsOf } from '../../lib/labels';
import { useOptionList } from '../../lib/useOptions';
import { Button } from '../../components/ui/Button';
import { Alert } from '../../components/ui/Display';
import { Dialog } from '../../components/ui/Dialog';
import { FormField } from '../../components/ui/FormField';
import { TextInput } from '../../components/ui/Input';
import { Select } from '../../components/ui/Select';
import { useToast } from '../../components/ui/Toast';
import { WeekdayPicker } from '../../components/ui/WeekdayPicker';
import page from '../../components/layout/Page.module.css';

interface GroupFormValues {
  name: string;
  course_id: string;
  teacher_id: string;
  capacity: string;
  start_date: string;
  end_date: string;
  schedule_days: Weekday[];
  start_time: string;
  end_time: string;
  room_name: string;
  status: GroupStatus;
}

type FieldName = keyof GroupFormValues;
const FIELDS: FieldName[] = ['name', 'course_id', 'teacher_id', 'capacity', 'start_date', 'end_date', 'schedule_days', 'start_time', 'end_time', 'room_name', 'status'];
const DATE = /^\d{4}-\d{2}-\d{2}$/;
const TIME = /^(?:[01]\d|2[0-3]):[0-5]\d$/;

function initialValues(group: Group | null): GroupFormValues {
  return {
    name: group?.name ?? '',
    course_id: group ? String(group.course_id) : '',
    teacher_id: group ? String(group.teacher_id) : '',
    capacity: group ? String(group.capacity) : '',
    start_date: group?.start_date ?? '',
    end_date: group?.end_date ?? '',
    schedule_days: group?.schedule_days ?? [],
    start_time: group?.start_time ?? '',
    end_time: group?.end_time ?? '',
    room_name: group?.room_name ?? '',
    status: group?.status ?? 'active',
  };
}

function validate(values: GroupFormValues): Partial<Record<FieldName, string>> {
  const errors: Partial<Record<FieldName, string>> = {};
  if (!values.name.trim()) errors.name = MESSAGES.required;
  if (!values.course_id) errors.course_id = 'اختر الدورة.';
  if (!values.teacher_id) errors.teacher_id = 'اختر المدرّس.';
  const capacity = Number(values.capacity);
  if (!/^\d+$/.test(values.capacity) || capacity < 1 || capacity > 1000) errors.capacity = 'أدخل سعة بين 1 و1000.';
  if (!DATE.test(values.start_date)) errors.start_date = 'أدخل تاريخ البداية.';
  if (!DATE.test(values.end_date)) errors.end_date = 'أدخل تاريخ النهاية.';
  else if (DATE.test(values.start_date) && values.end_date < values.start_date) errors.end_date = 'يجب أن يكون تاريخ النهاية في يوم البداية أو بعده.';
  if (values.schedule_days.length === 0) errors.schedule_days = 'اختر يوماً واحداً على الأقل.';
  if (!TIME.test(values.start_time)) errors.start_time = 'أدخل وقت البداية بصيغة HH:MM.';
  if (!TIME.test(values.end_time)) errors.end_time = 'أدخل وقت النهاية بصيغة HH:MM.';
  else if (TIME.test(values.start_time) && values.end_time <= values.start_time) errors.end_time = 'يجب أن يكون وقت النهاية بعد وقت البداية.';
  return errors;
}

function toPayload(values: GroupFormValues): GroupPayload {
  return {
    name: values.name.trim(),
    course_id: Number(values.course_id),
    teacher_id: Number(values.teacher_id),
    capacity: Number(values.capacity),
    start_date: values.start_date,
    end_date: values.end_date,
    schedule_days: values.schedule_days,
    start_time: values.start_time,
    end_time: values.end_time,
    room_name: values.room_name.trim() || null,
    status: values.status,
  };
}

/** Only what changed is sent on edit, so a partial update never trips a rule on an untouched field. */
function changedFields(next: GroupPayload, before: GroupPayload): Partial<GroupPayload> {
  const changes: Partial<GroupPayload> = {};
  for (const key of Object.keys(next) as Array<keyof GroupPayload>) {
    if (JSON.stringify(next[key]) !== JSON.stringify(before[key])) Object.assign(changes, { [key]: next[key] });
  }
  return changes;
}

interface GroupFormDialogProps {
  open: boolean;
  group: Group | null;
  onClose: () => void;
  onSaved: (group: Group) => void;
}

/** Create or edit a group: course, teacher, capacity, dates, meeting days and times, room and status. */
export function GroupFormDialog({ open, group, onClose, onSaved }: GroupFormDialogProps) {
  const toast = useToast();
  const [values, setValues] = useState<GroupFormValues>(() => initialValues(group));
  const [errors, setErrors] = useState<Partial<Record<FieldName, string>>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const courses = useOptionList((signal) => getAllPages((after, s) => coursesApi.page({ is_active: 'true' }, after, s), signal), open, 'group-form-courses');
  const teachers = useOptionList((signal) => getAllPages((after, s) => teachersApi.page({ is_active: 'true' }, after, s), signal), open, 'group-form-teachers');

  useEffect(() => {
    if (!open) return;
    setValues(initialValues(group));
    setErrors({});
    setFormError(null);
  }, [open, group]);

  const courseOptions = useMemo(() => {
    const list = (courses.data ?? []).map((course) => ({ value: String(course.id), label: `${course.name} (${course.code})` }));
    if (group?.course && !list.some((option) => option.value === String(group.course_id))) list.unshift({ value: String(group.course_id), label: group.course.name });
    return [{ value: '', label: courses.status === 'loading' ? 'جارٍ تحميل الدورات…' : 'اختر الدورة' }, ...list];
  }, [courses.data, courses.status, group]);

  const teacherOptions = useMemo(() => {
    const list = (teachers.data ?? []).map((teacher) => ({ value: String(teacher.id), label: teacher.full_name }));
    if (group?.teacher && !list.some((option) => option.value === String(group.teacher_id))) list.unshift({ value: String(group.teacher_id), label: group.teacher.full_name });
    return [{ value: '', label: teachers.status === 'loading' ? 'جارٍ تحميل المدرّسين…' : 'اختر المدرّس' }, ...list];
  }, [teachers.data, teachers.status, group]);

  const set = <K extends FieldName>(name: K, value: GroupFormValues[K]) => {
    setValues((current) => ({ ...current, [name]: value }));
    setErrors((current) => ({ ...current, [name]: undefined }));
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (saving) return;
    const problems = validate(values);
    setErrors(problems);
    setFormError(null);
    if (Object.keys(problems).length > 0) return;
    const payload = toPayload(values);
    const changes = group ? changedFields(payload, toPayload(initialValues(group))) : payload;
    if (group && Object.keys(changes).length === 0) {
      onClose();
      return;
    }
    setSaving(true);
    try {
      const saved = group ? await groupsApi.update(group.id, changes) : await groupsApi.create(payload);
      toast.show('success', group ? 'حُفظت بيانات المجموعة.' : 'أُنشئت المجموعة.');
      onSaved(saved);
    } catch (error) {
      const fieldErrors = fieldErrorsFrom(error, [...FIELDS, 'schedule_days.0', 'schedule_days.1']);
      const days = fieldErrors['schedule_days'] ?? fieldErrors['schedule_days.0'] ?? fieldErrors['schedule_days.1'];
      if (Object.keys(fieldErrors).length > 0) {
        setErrors({ ...fieldErrors, schedule_days: days });
        setFormError(MESSAGES.validation);
      } else {
        setFormError(error instanceof ApiError && error.status === 409 ? conflictMessage(error) : describeError(error));
      }
    } finally {
      setSaving(false);
    }
  };

  const formId = 'group-form';

  return (
    <Dialog
      open={open}
      title={group ? 'تعديل المجموعة' : 'مجموعة جديدة'}
      description="المجموعة دورة يدرّسها مدرّس واحد في أيام ومواعيد ثابتة."
      size="complex"
      busy={saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={saving}>
            إلغاء
          </Button>
          <Button type="submit" form={formId} loading={saving}>
            {group ? 'احفظ التغييرات' : 'أنشئ المجموعة'}
          </Button>
        </>
      }
    >
      <form id={formId} onSubmit={submit} noValidate className={page.stack}>
        {formError ? (
          <Alert tone="error" live="assertive">
            {formError}
          </Alert>
        ) : null}
        {courses.status === 'error' || teachers.status === 'error' ? <Alert tone="error">تعذّر تحميل قوائم الدورات أو المدرّسين. أغلق النافذة وأعد المحاولة.</Alert> : null}
        <div className={page.formGrid}>
          <div className={page.wide}>
            <FormField label="اسم المجموعة" required error={errors.name}>
              {(control) => <TextInput {...control} value={values.name} maxLength={150} onChange={(event) => set('name', event.target.value)} />}
            </FormField>
          </div>
          <FormField label="الدورة" required error={errors.course_id}>
            {(control) => <Select {...control} value={values.course_id} options={courseOptions} onChange={(value) => set('course_id', value)} />}
          </FormField>
          <FormField label="المدرّس" required error={errors.teacher_id}>
            {(control) => <Select {...control} value={values.teacher_id} options={teacherOptions} onChange={(value) => set('teacher_id', value)} />}
          </FormField>
          <FormField label="السعة" required hint="أقصى عدد للطلاب في المجموعة." error={errors.capacity}>
            {(control) => <TextInput {...control} inputMode="numeric" dir="ltr" value={values.capacity} onChange={(event) => set('capacity', event.target.value)} />}
          </FormField>
          <FormField label="الحالة" required error={errors.status}>
            {(control) => <Select {...control} value={values.status} options={optionsOf(GROUP_STATUS)} onChange={(value) => set('status', value)} />}
          </FormField>
          <FormField label="تاريخ البداية" required error={errors.start_date}>
            {(control) => <TextInput {...control} type="date" dir="ltr" value={values.start_date} onChange={(event) => set('start_date', event.target.value)} />}
          </FormField>
          <FormField label="تاريخ النهاية" required error={errors.end_date}>
            {(control) => <TextInput {...control} type="date" dir="ltr" value={values.end_date} onChange={(event) => set('end_date', event.target.value)} />}
          </FormField>
          <div className={page.wide}>
            <FormField label="أيام اللقاء" required error={errors.schedule_days}>
              {(control) => <WeekdayPicker {...control} value={values.schedule_days} onChange={(days) => set('schedule_days', days)} />}
            </FormField>
          </div>
          <FormField label="من الساعة" required error={errors.start_time}>
            {(control) => <TextInput {...control} type="time" dir="ltr" value={values.start_time} onChange={(event) => set('start_time', event.target.value)} />}
          </FormField>
          <FormField label="إلى الساعة" required error={errors.end_time}>
            {(control) => <TextInput {...control} type="time" dir="ltr" value={values.end_time} onChange={(event) => set('end_time', event.target.value)} />}
          </FormField>
          <div className={page.wide}>
            <FormField label="القاعة" error={errors.room_name}>
              {(control) => <TextInput {...control} value={values.room_name} maxLength={100} onChange={(event) => set('room_name', event.target.value)} />}
            </FormField>
          </div>
        </div>
      </form>
    </Dialog>
  );
}
