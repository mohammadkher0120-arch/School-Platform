import { ApiError } from './client';

/*
 * Arabic copy for API failures. The client branches on the stable `error_code` of the error envelope
 * (docs/api/00 §5), never on the English server text, so a new backend sentence can never leak into the UI.
 */

export const MESSAGES = {
  required: 'هذا الحقل مطلوب.',
  invalidEmail: 'أدخل بريداً إلكترونياً صحيحاً.',
  passwordMin: 'يجب أن تتكون كلمة المرور من 12 حرفاً على الأقل.',
  passwordMismatch: 'كلمتا المرور غير متطابقتين.',
  wrongCredentials: 'البريد الإلكتروني أو كلمة المرور غير صحيحة. تحقق منهما وأعد المحاولة.',
  sessionExpired: 'انتهت جلستك. سجّل الدخول من جديد.',
  forbidden: 'ليس لديك صلاحية لتنفيذ هذا الإجراء.',
  notFound: 'لم نتمكن من العثور على السجل. عد إلى القائمة وحدّث البيانات.',
  concurrentEdit: 'تم تعديل السجل من مستخدم آخر في الوقت نفسه. حدّث البيانات ثم أعد المحاولة.',
  validation: 'تحقق من البيانات المحددة وأعد المحاولة.',
  rateLimited: 'تم إرسال طلبات كثيرة. يرجى الانتظار قليلاً قبل إعادة المحاولة.',
  network: 'تعذّر إتمام العملية. تحقق من الاتصال وأعد المحاولة.',
  server: 'تعذّر إتمام العملية بسبب خطأ في الخادم. أعد المحاولة بعد قليل.',
  loadFailed: 'تعذّر تحميل البيانات. أعد المحاولة.',
  conflict: 'تعذّر إتمام العملية لتعارضها مع حالة السجل الحالية. حدّث البيانات ثم أعد المحاولة.',
  saved: 'حُفظت التغييرات.',
} as const;

/** One sentence per documented error code: the cause, then what to do. */
export const ERROR_CODE_MESSAGES: Readonly<Record<string, string>> = {
  unauthenticated: MESSAGES.sessionExpired,
  invalid_credentials: MESSAGES.wrongCredentials,
  too_many_attempts: 'محاولات دخول كثيرة. انتظر قليلاً ثم أعد المحاولة.',
  too_many_requests: MESSAGES.rateLimited,
  forbidden: MESSAGES.forbidden,
  not_found: MESSAGES.notFound,
  csrf_token_mismatch: 'انتهت صلاحية الصفحة. حدّثها ثم أعد المحاولة.',
  concurrent_update: MESSAGES.concurrentEdit,
  resource_in_use: 'لا يمكن حذف هذا السجل لأنه مرتبط بسجلات أخرى. يمكنك إيقافه أو إلغاؤه بدلاً من ذلك.',
  server_error: MESSAGES.server,
  email_taken: 'هذا البريد الإلكتروني مستخدم لحساب آخر. استخدم بريداً مختلفاً.',
  account_protected: 'لا يمكنك إيقاف حسابك أو إزالة صلاحية المدير عن نفسك.',
  account_link_invalid: 'هذا الحساب مرتبط بملف آخر.',
  reset_token_invalid: 'رابط إعادة التعيين غير صالح أو منتهي الصلاحية. اطلب رابطاً جديداً.',
  course_code_taken: 'يوجد دورة بهذا الرمز. اختر رمزاً مختلفاً.',
  course_inactive: 'الدورة موقوفة، ولا يمكن فتح مجموعة جديدة لها. فعّل الدورة أولاً.',
  teacher_inactive: 'المدرّس موقوف، ولا يمكن إسناد مجموعة إليه. فعّله أولاً أو اختر مدرّساً آخر.',
  capacity_below_enrollments: 'لا يمكن أن تقل السعة عن عدد الطلاب المسجلين حالياً.',
  student_number_taken: 'يوجد طالب آخر بهذا الرقم. استخدم رقماً مختلفاً.',
  student_has_active_enrollments: 'للطالب تسجيلات فعّالة. اسحبها أو أكملها قبل الأرشفة.',
  already_enrolled: 'الطالب مسجّل في هذه المجموعة بالفعل.',
  group_full: 'اكتملت سعة المجموعة. زِد السعة أو اختر مجموعة أخرى.',
  group_not_open: 'لا يمكن التسجيل في مجموعة مكتملة أو ملغاة.',
  student_not_active: 'لا يمكن تسجيل طالب غير نشط. فعّل الطالب أولاً.',
  enrollment_transition_invalid: 'لا يتغير إلا التسجيل الفعّال. هذا التسجيل منتهٍ بالفعل.',
  material_not_a_link: 'هذه المادة ملف وليست رابطاً. ارفع مادة جديدة لاستبدال الملف.',
  material_not_a_file: 'هذه المادة رابط خارجي ولا تحتوي ملفاً للتنزيل.',
  submission_closed: 'انتهى موعد التسليم ولا تقبل هذه الوظيفة التسليم المتأخر.',
  submission_graded: 'صُحّح الحل ولم يعد تعديله ممكناً.',
  max_score_below_grades: 'لا يمكن أن تقل الدرجة القصوى عن درجة سبق منحها.',
  group_cancelled: 'المجموعة ملغاة ولا تُضاف لها جلسات.',
  session_outside_group_dates: 'تاريخ الجلسة يجب أن يقع ضمن تاريخي بداية المجموعة ونهايتها.',
  session_exists: 'توجد جلسة لهذه المجموعة في هذا التاريخ.',
  student_not_enrolled: 'أحد الطلاب غير مسجّل حالياً في هذه المجموعة.',
  correction_required: 'سُجّلت قيمة لهذا الطالب من قبل. استخدم «تصحيح» مع ذكر السبب لتغييرها.',
  correction_unchanged: 'القيمة الجديدة مطابقة للقيمة المسجلة.',
  correction_immutable: 'سجل التصحيحات لا يُعدَّل ولا يُحذف.',
  max_score_below_marks: 'لا يمكن أن تقل الدرجة القصوى عن درجة مرصودة.',
  mark_exceeds_maximum: 'الدرجة أعلى من الدرجة القصوى للامتحان.',
  exam_is_online: 'هذا امتحان إلكتروني؛ يُصحَّح من محاولات الطلاب لا برصد الدرجات.',
  exam_not_online: 'هذا امتحان حضوري؛ تُرصد درجاته بدل حلّه في المنصة.',
  exam_window_invalid: 'يجب أن ينتهي الامتحان بعد موعد بدايته.',
  exam_has_attempts: 'بدأ طالب الامتحان، فلم يعد تغيير الأسئلة أو ورقة الامتحان أو موعد البدء والمدة ممكناً.',
  exam_not_open: 'الامتحان غير متاح الآن: لم يبدأ بعد أو انتهى وقته.',
  exam_not_ready: 'لم يُجهَّز الامتحان بعد: لا أسئلة ولا ورقة امتحان.',
  exam_still_open: 'الامتحان ما زال مفتوحاً. انشر نتائجه بعد موعد إغلاقه، حتى لا تصل الإجابات الصحيحة لمن لم يقدّمه بعد.',
  attempt_already_submitted: 'سلّمت هذا الامتحان من قبل.',
  attempt_closed: 'انتهى وقت الامتحان وسُلّمت إجاباتك تلقائياً.',
  attempt_not_submitted: 'لم يسلّم الطالب الامتحان بعد.',
  grading_incomplete: 'أعطِ درجة لكل سؤال قبل حفظ التصحيح.',
  enrollment_not_completed: 'تصدر الشهادة بعد إكمال الطالب الدورة فقط.',
  direct_chat_not_allowed: 'المراسلة المباشرة متاحة فقط بين المدرّس وطلاب مجموعاته، أو مع الإدارة.',
  enrollment_already_invoiced: 'لهذا التسجيل فاتورة قائمة. ألغِها قبل إصدار فاتورة جديدة.',
  invoice_enrollment_mismatch: 'التسجيل يخص طالباً آخر.',
  allocation_target_invalid: 'يمكن توزيع الدفعة على فواتير الطالب نفسه غير الملغاة فقط.',
  payment_over_allocation: 'المبالغ الموزعة أكبر من المتبقي في الدفعة.',
  invoice_over_allocation: 'المبلغ أكبر من المستحق على الفاتورة.',
  refund_exceeds_available: 'مبلغ الاسترداد أكبر من المتاح على الدفعة.',
  invoice_not_voidable: 'لا تُلغى إلا الفاتورة الصادرة التي لم يُدفع منها شيء. استرد الدفعات أولاً.',
  invoice_lines_mismatch: 'مجموع بنود الفاتورة لا يساوي إجماليها.',
  finance_record_immutable: 'السجلات المالية لا تُعدَّل ولا تُحذف.',
};

/** The Arabic sentence for a 409 (or any coded) error; a generic sentence for an unknown code. */
export function conflictMessage(error: ApiError): string {
  return (error.errorCode && ERROR_CODE_MESSAGES[error.errorCode]) || MESSAGES.conflict;
}

/** A general sentence for an error, for banners and toasts. Field errors are mapped separately. */
export function describeError(error: unknown, fallback: string = MESSAGES.network): string {
  if (!(error instanceof ApiError)) return fallback;
  if (error.status === 0) return MESSAGES.network;
  if (error.errorCode && error.errorCode !== 'validation_failed' && ERROR_CODE_MESSAGES[error.errorCode]) {
    return ERROR_CODE_MESSAGES[error.errorCode]!;
  }
  switch (error.status) {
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
  if (/field is required|is required|must be present/i.test(text)) return MESSAGES.required;
  if (/valid email/i.test(text)) return MESSAGES.invalidEmail;
  if (/at least 12 characters/i.test(text)) return MESSAGES.passwordMin;
  if (/already (been taken|exists)/i.test(text)) return 'هذه القيمة مستخدمة في سجل آخر.';
  if (/valid date|date format|Y-m-d/i.test(text)) return 'أدخل تاريخاً صحيحاً بصيغة YYYY-MM-DD.';
  if (/H:i|time format/i.test(text)) return 'أدخل وقتاً صحيحاً بصيغة HH:MM.';
  if (/after or equal|must be a date after|after/i.test(text)) return 'يجب أن تكون القيمة بعد قيمة البداية.';
  if (/cannot exceed|may not be greater than|must not be greater than/i.test(text)) return 'القيمة أكبر من المسموح.';
  if (/characters/i.test(text)) return 'القيمة أطول من المسموح.';
  if (/must be a file|must be an image|must be a file of type|extension/i.test(text)) return 'نوع الملف غير مسموح. اختر ملفاً من الأنواع المذكورة.';
  if (/kilobytes/i.test(text)) return 'حجم الملف أكبر من المسموح.';
  if (/absent student has no score/i.test(text)) return 'الطالب الغائب لا تُرصد له درجة.';
  if (/Give a score/i.test(text)) return 'أدخل الدرجة أو حدّد الطالب غائباً.';
  if (/selected .* is invalid|must be one of/i.test(text)) return 'اختر قيمة من القائمة.';
  if (/decimal|numeric|number|integer/i.test(text)) return 'أدخل رقماً صحيحاً بمنزلتين عشريتين على الأكثر.';
  return 'القيمة غير صالحة. تحقق منها وأعد المحاولة.';
}

/** Maps a 422 error to Arabic per-field messages for the given known fields (nested keys such as `marks.0.score`). */
export function fieldErrorsFrom(error: unknown, fields: readonly string[]): Record<string, string> {
  if (!(error instanceof ApiError) || error.status !== 422) return {};
  const result: Record<string, string> = {};
  for (const field of fields) {
    const messages = error.fieldErrors[field];
    if (messages && messages[0]) result[field] = translateFieldError(messages[0]);
  }
  return result;
}

/** Field errors whose key starts with the prefix, e.g. `marks.` → { 'marks.0.score': '…' }. */
export function nestedFieldErrors(error: unknown, prefix: string): Record<string, string> {
  if (!(error instanceof ApiError) || error.status !== 422) return {};
  const result: Record<string, string> = {};
  for (const [key, messages] of Object.entries(error.fieldErrors)) {
    if (key.startsWith(prefix) && messages[0]) result[key] = translateFieldError(messages[0]);
  }
  return result;
}

/**
 * Renames the keys of a 422 so nested API fields map onto flat form fields, e.g. `account.email` → `account_email`.
 * Any other error is returned unchanged.
 */
export function withFieldAliases(error: unknown, aliases: Readonly<Record<string, string>>): unknown {
  if (!(error instanceof ApiError) || error.status !== 422) return error;
  const renamed: Record<string, string[]> = {};
  for (const [key, messages] of Object.entries(error.fieldErrors)) renamed[aliases[key] ?? key] = messages;
  return new ApiError(error.status, error.serverMessage, renamed, error.retryAfter, error.errorCode);
}
