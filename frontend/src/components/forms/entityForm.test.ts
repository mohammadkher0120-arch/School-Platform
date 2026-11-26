import { buildPayload, toFormValues, validateValues, type FieldSpec } from './entityForm';

const FIELDS: FieldSpec[] = [
  { name: 'code', label: 'الرمز', required: true, immutable: true },
  { name: 'name_ar', label: 'الاسم', required: true },
  { name: 'name_en', label: 'الاسم بالإنجليزية' },
  { name: 'department_id', label: 'القسم', kind: 'select', as: 'integer' },
  { name: 'hire_date', label: 'التعيين', kind: 'date' },
  { name: 'email', label: 'البريد', kind: 'email' },
  { name: 'term_order', label: 'الترتيب', kind: 'integer' },
  { name: 'is_active', label: 'نشط', kind: 'boolean', editOnly: true },
];

describe('buildPayload', () => {
  it('create: sends required values, omits blank optional ones and converts integers', () => {
    const values = toFormValues(FIELDS, { code: ' ADM ', name_ar: 'الإدارة', department_id: '3', term_order: '2' });
    expect(buildPayload(FIELDS, values, values, 'create')).toEqual({ code: 'ADM', name_ar: 'الإدارة', department_id: 3, term_order: 2 });
  });

  it('edit: sends only changed fields, never immutable ones, and null for a cleared optional field', () => {
    const initial = toFormValues(FIELDS, { code: 'ADM', name_ar: 'الإدارة', name_en: 'Admin', department_id: '3', is_active: true });
    const values = { ...initial, code: 'NEW', name_en: '', is_active: false };
    expect(buildPayload(FIELDS, values, initial, 'edit')).toEqual({ name_en: null, is_active: false });
  });

  it('edit: nothing changed means an empty payload', () => {
    const initial = toFormValues(FIELDS, { code: 'ADM', name_ar: 'الإدارة' });
    expect(buildPayload(FIELDS, initial, initial, 'edit')).toEqual({});
  });
});

describe('validateValues', () => {
  it('requires required fields and checks date, email and integer formats', () => {
    const values = toFormValues(FIELDS, { name_ar: '', hire_date: '2026/01/01', email: 'x@', term_order: '1.5' });
    expect(Object.keys(validateValues(FIELDS, values, 'create')).sort()).toEqual(['code', 'email', 'hire_date', 'name_ar', 'term_order']);
  });

  it('skips immutable fields on edit', () => {
    const values = toFormValues(FIELDS, { code: '', name_ar: 'الإدارة' });
    expect(validateValues(FIELDS, values, 'edit')).toEqual({});
  });
});

describe('institute field kinds', () => {
  it('validates money, time and password fields', () => {
    const fields = [
      { name: 'price', label: 'السعر', kind: 'money' as const },
      { name: 'at', label: 'الوقت', kind: 'time' as const },
      { name: 'secret', label: 'كلمة المرور', kind: 'password' as const },
    ];
    expect(Object.keys(validateValues(fields, { price: '150.555', at: '25:00', secret: 'short' }, 'create'))).toEqual(['price', 'at', 'secret']);
    expect(validateValues(fields, { price: '150.5', at: '17:30', secret: 'a-long-password' }, 'create')).toEqual({});
  });
});
