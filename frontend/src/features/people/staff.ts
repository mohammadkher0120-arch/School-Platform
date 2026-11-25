import { api, type Envelope } from '../../lib/api/client';
import type { FieldOption, FieldSpec } from '../../components/forms/entityForm';
import { GENDER_OPTIONS } from './teachers';

/** docs/api/04 — staff members, departments, positions (string ids; family S; FK ids sent as JSON integers). */

export interface StaffMember {
  id: string;
  employee_number: string;
  name_ar: string;
  name_en: string | null;
  national_id: string | null;
  gender: 'male' | 'female' | null;
  birth_date: string | null;
  phone: string | null;
  email: string | null;
  hire_date: string | null;
  department_id: string | null;
  position_id: string | null;
  user_id: string | null;
  is_active: boolean;
}

export interface Department {
  id: string;
  code: string;
  name_ar: string;
  name_en: string | null;
  is_active: boolean;
}

export interface Position extends Department {
  department_id: string | null;
}

export function staffFields(departments: FieldOption[], positions: FieldOption[]): FieldSpec[] {
  return [
    { name: 'name_ar', label: 'اسم الموظف', required: true, maxLength: 255 },
    { name: 'employee_number', label: 'رقم الموظف', required: true, immutable: true, dir: 'ltr', maxLength: 50, placeholder: 'E-009' },
    { name: 'department_id', label: 'القسم', kind: 'select', as: 'integer', options: [{ value: '', label: 'بلا قسم' }, ...departments] },
    { name: 'position_id', label: 'المنصب الوظيفي', kind: 'select', as: 'integer', options: [{ value: '', label: 'بلا منصب' }, ...positions] },
    { name: 'phone', label: 'رقم الهاتف', dir: 'ltr', maxLength: 50 },
    { name: 'email', label: 'البريد الإلكتروني', kind: 'email', maxLength: 255 },
    { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 255 },
    { name: 'national_id', label: 'الرقم الوطني', dir: 'ltr', maxLength: 50 },
    { name: 'gender', label: 'الجنس', kind: 'select', options: GENDER_OPTIONS },
    { name: 'birth_date', label: 'تاريخ الميلاد', kind: 'date' },
    { name: 'hire_date', label: 'تاريخ التعيين', kind: 'date' },
    { name: 'is_active', label: 'الموظف نشط', kind: 'boolean', editOnly: true },
  ];
}

export const DEPARTMENT_FIELDS: FieldSpec[] = [
  { name: 'name_ar', label: 'اسم القسم', required: true, maxLength: 150 },
  { name: 'code', label: 'رمز القسم', required: true, immutable: true, dir: 'ltr', maxLength: 50, placeholder: 'ADM' },
  { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 150 },
  { name: 'is_active', label: 'القسم نشط', kind: 'boolean', editOnly: true },
];

export function positionFields(departments: FieldOption[]): FieldSpec[] {
  return [
    { name: 'name_ar', label: 'اسم المنصب', required: true, maxLength: 150 },
    { name: 'code', label: 'رمز المنصب', required: true, immutable: true, dir: 'ltr', maxLength: 50, placeholder: 'REG' },
    { name: 'department_id', label: 'القسم', kind: 'select', as: 'integer', options: [{ value: '', label: 'بلا قسم' }, ...departments] },
    { name: 'name_en', label: 'الاسم بالإنجليزية', dir: 'ltr', maxLength: 150 },
    { name: 'is_active', label: 'المنصب نشط', kind: 'boolean', editOnly: true },
  ];
}

function crud<T>(base: string) {
  return {
    create: (payload: Record<string, unknown>) => api.post<Envelope<T>>(base, payload).then((r) => r.data),
    update: (id: string, payload: Record<string, unknown>) => api.patch<Envelope<T>>(`${base}/${encodeURIComponent(id)}`, payload).then((r) => r.data),
  };
}

export const staffApi = crud<StaffMember>('/api/academic/staff');
export const departmentsApi = crud<Department>('/api/academic/departments');
export const positionsApi = crud<Position>('/api/academic/staff-positions');
