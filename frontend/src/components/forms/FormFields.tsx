import { cx } from '../../lib/cx';
import { Checkbox } from '../ui/Checkbox';
import { FormField } from '../ui/FormField';
import { PasswordInput, Textarea, TextInput } from '../ui/Input';
import { Select } from '../ui/Select';
import { visibleFields, type EntityForm, type FieldSpec, type FormMode } from './entityForm';
import styles from './FormFields.module.css';

/** Renders field specs into the shared two-column form grid (one column on narrow screens). */
export function FormFields({ fields, form, mode, columns = 2 }: { fields: FieldSpec[]; form: EntityForm; mode: FormMode; columns?: 1 | 2 }) {
  return (
    <div className={cx(styles.grid, columns === 1 && styles.single)}>
      {visibleFields(fields, mode).map((field) => {
        const value = form.values[field.name];
        const error = form.errors[field.name];
        const readOnly = mode === 'edit' && field.immutable;

        if (field.kind === 'boolean') {
          return (
            <div key={field.name} data-field={field.name} className={cx(styles.cell, styles.checkboxCell, field.wide && styles.wide)}>
              <Checkbox label={field.label} checked={Boolean(value)} onChange={(event) => form.set(field.name, event.target.checked)} />
            </div>
          );
        }

        return (
          <div key={field.name} data-field={field.name} className={cx(styles.cell, field.wide && styles.wide)}>
            <FormField label={field.label} required={field.required && !readOnly} error={error} hint={readOnly ? field.hint ?? 'لا يمكن تغيير هذه القيمة.' : field.hint}>
              {(control) => {
                if (field.kind === 'select') {
                  return (
                    <Select
                      id={control.id}
                      aria-describedby={control['aria-describedby']}
                      aria-invalid={control['aria-invalid']}
                      value={String(value ?? '')}
                      options={field.options ?? []}
                      onChange={(next) => form.set(field.name, next)}
                      disabled={readOnly}
                    />
                  );
                }
                if (field.kind === 'textarea') {
                  return (
                    <Textarea
                      {...control}
                      value={String(value ?? '')}
                      placeholder={field.placeholder}
                      maxLength={field.maxLength}
                      onChange={(event) => form.set(field.name, event.target.value)}
                    />
                  );
                }
                if (field.kind === 'password') {
                  return (
                    <PasswordInput
                      {...control}
                      value={String(value ?? '')}
                      autoComplete="new-password"
                      maxLength={field.maxLength}
                      onChange={(event) => form.set(field.name, event.target.value)}
                    />
                  );
                }
                const ltr = field.dir === 'ltr' || ['date', 'email', 'integer', 'money', 'time'].includes(field.kind ?? 'text');
                return (
                  <TextInput
                    {...control}
                    type={field.kind === 'email' ? 'email' : 'text'}
                    inputMode={field.kind === 'integer' ? 'numeric' : field.kind === 'money' ? 'decimal' : field.kind === 'email' ? 'email' : undefined}
                    dir={ltr ? 'ltr' : 'auto'}
                    value={String(value ?? '')}
                    placeholder={field.placeholder ?? (field.kind === 'date' ? 'YYYY-MM-DD' : field.kind === 'time' ? 'HH:MM' : field.kind === 'money' ? '0.00' : undefined)}
                    maxLength={field.maxLength}
                    readOnly={readOnly}
                    onChange={(event) => form.set(field.name, event.target.value)}
                  />
                );
              }}
            </FormField>
          </div>
        );
      })}
    </div>
  );
}
