import type { FieldSpec } from '../../components/forms/entityForm';
import type { FormPayload } from '../../lib/api/endpoints';
import { withFieldAliases } from '../../lib/api/messages';
import { STUDENT_STATUS } from '../../lib/labels';

/** The optional login created together with a profile; both fields or neither. */
const ACCOUNT_FIELDS: FieldSpec[] = [
  { name: 'account_email', label: 'البريد الإلكتروني للدخول', kind: 'email', createOnly: true, dir: 'ltr', hint: 'اتركه فارغاً لإنشاء الملف دون حساب دخول.' },
  { name: 'account_password', label: 'كلمة المرور الأولى', kind: 'password', createOnly: true, hint: '12 حرفاً على الأقل. يغيّرها صاحب الحساب لاحقاً.' },
];

export const TEACHER_FIELDS: FieldSpec[] = [
  { name: 'full_name', label: 'الاسم الكامل', required: true, maxLength: 200, wide: true },
  { name: 'phone', label: 'الهاتف', dir: 'ltr', maxLength: 30 },
  { name: 'specialization', label: 'التخصص', maxLength: 150 },
  { name: 'is_active', label: 'المدرّس نشط ويمكن إسناد مجموعات إليه', kind: 'boolean', editOnly: true, wide: true },
  ...ACCOUNT_FIELDS,
];

export const STUDENT_FIELDS: FieldSpec[] = [
  { name: 'student_number', label: 'رقم الطالب', required: true, dir: 'ltr', maxLength: 30, hint: 'حروف إنجليزية وأرقام و- أو _ فقط.' },
  { name: 'full_name', label: 'الاسم الكامل', required: true, maxLength: 200 },
  { name: 'phone', label: 'هاتف الطالب', dir: 'ltr', maxLength: 30 },
  {
    name: 'status',
    label: 'الحالة',
    kind: 'select',
    editOnly: true,
    options: [
      { value: 'active', label: STUDENT_STATUS.active.label },
      { value: 'inactive', label: STUDENT_STATUS.inactive.label },
    ],
    hint: 'للأرشفة استخدم إجراء «أرشفة الطالب».',
  },
  { name: 'guardian_name', label: 'اسم ولي الأمر', maxLength: 200 },
  { name: 'guardian_phone', label: 'هاتف ولي الأمر', dir: 'ltr', maxLength: 30 },
  ...ACCOUNT_FIELDS,
];

/**
 * Moves the flat account fields of the form into the nested `account` object the API expects, and maps its
 * validation errors back onto the flat fields.
 */
export async function sendWithAccount<T>(payload: FormPayload, send: (body: FormPayload) => Promise<T>): Promise<T> {
  const { account_email: email, account_password: password, ...rest } = payload;
  const body: FormPayload = email !== undefined || password !== undefined ? { ...rest, account: { email: email ?? null, password: password ?? null } } : rest;
  try {
    return await send(body);
  } catch (error) {
    throw withFieldAliases(error, { 'account.email': 'account_email', 'account.password': 'account_password', account: 'account_email' });
  }
}
