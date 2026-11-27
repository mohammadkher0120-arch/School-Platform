import type { FieldControlProps } from '../../components/ui/FormField';

/** The FormField wiring a Select accepts (it carries its own required state in the label). */
export function selectControl(control: FieldControlProps) {
  return { id: control.id, 'aria-describedby': control['aria-describedby'], 'aria-invalid': control['aria-invalid'] };
}
