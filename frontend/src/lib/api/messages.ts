import { ApiError } from './client';

/*
 * Arabic copy for API failures (constitution §6). Branch on the status code, never on the English server text,
 * except for the documented 409 texts we can translate exactly. Unknown 409 texts fall back to a generic sentence
 * instead of showing English.
 */

export const MESSAGES = {
  required: 'هذا الحقل مطلوب.',
  invalidEmail: 'أدخل بريداً إلكترونياً صحيحاً.',
  passwordMin: 'يجب أن تتكون كلمة المرور من 12 حرفاً على الأقل.',
  passwordMismatch: 'كلمتا المرور غير متطابقتين.',
  wrongCredentials: 'البريد الإلكتروني أو كلمة المرور غير صحيحة. تحقق منهما وأعد المحاولة.',
  sessionExpired: 'انتهت جلستك. سجّل الدخول من جديد.',
  forbidden: 'ليس لديك صلاحية لتنفيذ هذا الإجراء. تواصل مع إدارة المدرسة.',
  notFound: 'لم نتمكن من العثور على السجل. عد إلى القائمة وحدّث البيانات.',
  lockedYear: 'السنة الدراسية مقفلة. افتح القفل من الإعدادات ثم أعد المحاولة.',
  concurrentEdit: 'تم تعديل السجل من مستخدم آخر. حدّث البيانات ثم أعد المحاولة.',
  validation: 'تحقق من البيانات المحددة وأعد المحاولة.',
  rateLimited: 'تم إرسال طلبات كثيرة. يرجى الانتظار قبل إعادة المحاولة.',
  network: 'تعذّر إتمام العملية. تحقق من الاتصال وأعد المحاولة.',
  server: 'تعذّر إتمام العملية بسبب خطأ في الخادم. أعد المحاولة بعد قليل.',
  loadFailed: 'تعذّر تحميل البيانات. أعد المحاولة.',
  conflict: 'تعذّر إتمام العملية لتعارضها مع حالة السجل الحالية. حدّث البيانات ثم أعد المحاولة.',
  saved: 'حُفظت التغييرات.',
} as const;

/** Exact backend 409 texts with an approved Arabic translation (docs/api). */
const CONFLICT_TEXTS: Record<string, string> = {
  'The academic year is locked.': MESSAGES.lockedYear,
  'The academic term is locked.': 'الفصل الدراسي مقفل. افتح القفل من الإعدادات ثم أعد المحاولة.',
  'The academic year or term is locked.': 'السنة أو الفصل الدراسي مقفل. افتح القفل من الإعدادات ثم أعد المحاولة.',
  'A student with that number already exists.': 'يوجد طالب آخر بهذا الرقم. استخدم رقماً مختلفاً.',
  'A student with that identification already exists.': 'يوجد طالب آخر بهذا الرقم الوطني. تحقق من الرقم وأعد المحاولة.',
  'Withdraw or suspend the student enrollment before changing the student status.':
    'اسحب تسجيل الطالب أو علّقه قبل تغيير حالته، ثم أعد المحاولة.',
  'The student profile conflicts with another change.': MESSAGES.concurrentEdit,
  'The request conflicts with another change.': MESSAGES.concurrentEdit,
  // Academic years and terms (docs/api/02)
  'An academic year with that name already exists.': 'توجد سنة دراسية بهذا الاسم. اختر اسماً مختلفاً.',
  'The academic year dates overlap another academic year.': 'تتداخل تواريخ السنة مع سنة دراسية أخرى. عدّل التواريخ وأعد المحاولة.',
  'The academic year dates cannot change while related records exist.': 'لا يمكن تغيير تواريخ السنة بعد إضافة فصول أو شعب إليها. يمكنك تعديل الاسم فقط.',
  'A locked academic year cannot be selected as current.': 'لا يمكن تعيين سنة مقفلة كسنة حالية. افتح القفل أولاً.',
  'The academic year already has the configured number of terms.': 'وصلت السنة إلى عدد الفصول المحدد في إعدادات المدرسة.',
  'An academic term with that order already exists in this year.': 'يوجد فصل بهذا الترتيب في السنة. اختر ترتيباً مختلفاً.',
  'The academic term dates overlap another term in this year.': 'تتداخل تواريخ الفصل مع فصل آخر في السنة. عدّل التواريخ وأعد المحاولة.',
  'A locked academic term cannot be selected as current.': 'لا يمكن تعيين فصل مقفل كفصل حالي. افتح القفل أولاً.',
  'The academic term dates cannot change while teacher assignments exist.': 'لا يمكن تغيير تواريخ الفصل لوجود تكليفات تدريسية مرتبطة به.',
  'The academic term dates cannot change while scheduled lessons exist.': 'لا يمكن تغيير تواريخ الفصل لوجود حصص مجدولة فيه.',
  'The academic term dates would exclude an existing assessment.': 'التواريخ الجديدة تستبعد اختباراً مسجلاً في هذا الفصل.',
  // Teachers, staff, departments, positions (docs/api/04)
  'A teacher with one of those identifiers already exists.': 'يوجد معلم آخر بنفس الرقم الوظيفي أو الرقم الوطني.',
  'The teacher has active class assignments. End them before deactivating the teacher.': 'للمعلم تكليفات تدريسية فعّالة. أنهِها قبل إيقاف المعلم.',
  'A staff member with that employee number already exists.': 'يوجد موظف آخر بهذا الرقم الوظيفي.',
  'A staff member with that identification already exists.': 'يوجد موظف آخر بهذا الرقم الوطني.',
  'The department is inactive or does not exist.': 'القسم غير نشط أو غير موجود. اختر قسماً نشطاً.',
  'The position is inactive or does not exist.': 'المنصب غير نشط أو غير موجود. اختر منصباً نشطاً.',
  'The position belongs to a different department.': 'المنصب المختار يتبع قسماً آخر. اختر منصباً من القسم نفسه.',
  'A department with that code already exists.': 'يوجد قسم بهذا الرمز. اختر رمزاً مختلفاً.',
  'The department still has active positions or staff members.': 'في القسم مناصب أو موظفون نشطون. انقلهم أو أوقفهم أولاً.',
  'A staff position with that code already exists.': 'يوجد منصب بهذا الرمز. اختر رمزاً مختلفاً.',
  'The position is held by active staff members.': 'يشغل هذا المنصب موظفون نشطون. انقلهم قبل إيقافه.',
  'The user account is disabled.': 'حساب المستخدم موقوف. فعّله أولاً من إدارة المستخدمين.',
  'That user account is already linked to a teacher.': 'هذا الحساب مرتبط بمعلم آخر.',
  'That user account is already linked to a staff member.': 'هذا الحساب مرتبط بموظف آخر.',
  'That user account is already linked to a guardian.': 'هذا الحساب مرتبط بولي أمر آخر.',
  // Guardians and admissions (docs/api/03)
  'A guardian with that identification already exists.': 'يوجد ولي أمر آخر بهذا الرقم الوطني.',
  'The guardian and student must both be active.': 'يجب أن يكون ولي الأمر والطالب نشطين لربطهما.',
  'This guardian and student already have a relationship record.': 'الطالب مرتبط بولي الأمر هذا مسبقاً.',
  'The student already has an active primary contact.': 'للطالب ولي أمر أساسي فعّال. ألغِ تعيينه أولاً.',
  'The guardian request conflicts with another change.': MESSAGES.concurrentEdit,
  'Only an application that has not been decided can be changed.': 'لا يمكن تعديل طلب صدر فيه قرار.',
  'The grade level is inactive.': 'الصف الدراسي غير نشط.',
  'Only an accepted application can be converted into a student.': 'يمكن تحويل الطلبات المقبولة فقط إلى طلاب.',
  'The class section belongs to a different grade than the application.': 'الشعبة المختارة من صف مختلف عن الصف المطلوب في الطلب.',
  'The class section is inactive.': 'الشعبة غير نشطة. اختر شعبة أخرى.',
  'The applicant is not eligible for this class section.': 'المتقدم لا يناسب هذه الشعبة (بحسب نوعها). اختر شعبة أخرى.',
  'The class section has reached capacity.': 'اكتملت سعة الشعبة. اختر شعبة أخرى.',
  'Documents cannot be added to a closed application.': 'لا يمكن إضافة مستندات إلى طلب مرفوض أو مسحوب.',
  'The application already has the maximum number of documents.': 'وصل الطلب إلى الحد الأقصى من المستندات (20).',
  'Documents of an enrolled application cannot be removed.': 'لا يمكن حذف مستندات طلب تم تسجيله.',
};

const TRANSITION = /^An application that is (\w+) cannot become (\w+)\.$/;

export function conflictMessage(error: ApiError): string {
  if (error.serverMessage && CONFLICT_TEXTS[error.serverMessage]) return CONFLICT_TEXTS[error.serverMessage]!;
  if (error.serverMessage && TRANSITION.test(error.serverMessage)) return 'تغيّرت حالة الطلب فلم يعد هذا الإجراء متاحاً. حدّث الصفحة وأعد المحاولة.';
  if (error.serverMessage && /conflicts with another change/i.test(error.serverMessage)) return MESSAGES.concurrentEdit;
  return MESSAGES.conflict;
}

/** A general sentence for an error, for banners and toasts. Field errors are mapped separately. */
export function describeError(error: unknown, fallback: string = MESSAGES.network): string {
  if (!(error instanceof ApiError)) return fallback;
  switch (error.status) {
    case 0:
      return MESSAGES.network;
    case 401:
      return MESSAGES.sessionExpired;
    case 403:
      return MESSAGES.forbidden;
    case 404:
      return MESSAGES.notFound;
    case 409:
      return conflictMessage(error);
    case 422:
      return MESSAGES.validation;
    case 429:
      return MESSAGES.rateLimited;
    default:
      return error.status >= 500 ? MESSAGES.server : fallback;
  }
}

/** Load failures read differently from write failures. */
export function describeLoadError(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 403) return MESSAGES.forbidden;
    if (error.status === 404) return MESSAGES.notFound;
    if (error.status === 429) return MESSAGES.rateLimited;
  }
  return MESSAGES.loadFailed;
}

/** Arabic text for a backend field-validation message on a known field; generic otherwise. */
export function translateFieldError(text: string): string {
  if (/field is required|Supply this|is required/i.test(text)) return MESSAGES.required;
  if (/valid email/i.test(text)) return MESSAGES.invalidEmail;
  if (/at least 12 characters/i.test(text)) return MESSAGES.passwordMin;
  if (/already (been taken|exists)/i.test(text)) return 'هذه القيمة مستخدمة في سجل آخر.';
  if (/valid date|date format|Y-m-d/i.test(text)) return 'أدخل تاريخاً صحيحاً بصيغة YYYY-MM-DD.';
  if (/may not be greater than|must not be greater than|characters/i.test(text)) return 'القيمة أطول من المسموح.';
  if (/selected .* is invalid|must be one of/i.test(text)) return 'اختر قيمة من القائمة.';
  return 'القيمة غير صالحة. تحقق منها وأعد المحاولة.';
}

/** Maps a 422 error to Arabic per-field messages for the given known fields. */
export function fieldErrorsFrom(error: unknown, fields: readonly string[]): Record<string, string> {
  if (!(error instanceof ApiError) || error.status !== 422) return {};
  const result: Record<string, string> = {};
  for (const field of fields) {
    const messages = error.fieldErrors[field];
    if (messages && messages[0]) result[field] = translateFieldError(messages[0]);
  }
  return result;
}
