import { ApiError } from './client';
import { describeError, ERROR_CODE_MESSAGES, fieldErrorsFrom, MESSAGES, nestedFieldErrors } from './messages';

describe('describeError', () => {
  it('maps status codes to the approved Arabic copy', () => {
    expect(describeError(new ApiError(0, null))).toBe(MESSAGES.network);
    expect(describeError(new ApiError(401, 'Unauthenticated.'))).toBe(MESSAGES.sessionExpired);
    expect(describeError(new ApiError(403, 'This action is unauthorized.'))).toBe(MESSAGES.forbidden);
    expect(describeError(new ApiError(404, 'Not Found'))).toBe(MESSAGES.notFound);
    expect(describeError(new ApiError(422, 'x', { email: ['bad'] }, null, 'validation_failed'))).toBe(MESSAGES.validation);
    expect(describeError(new ApiError(429, 'Too Many Attempts.', {}, 30))).toBe(MESSAGES.rateLimited);
    expect(describeError(new ApiError(503, 'The service is temporarily unavailable.'))).toBe(MESSAGES.server);
  });

  it('translates by error code and never shows the English server text', () => {
    expect(describeError(new ApiError(409, 'The group has reached its capacity.', {}, null, 'group_full'))).toBe(ERROR_CODE_MESSAGES.group_full);
    expect(describeError(new ApiError(403, 'Direct messages are only…', {}, null, 'direct_chat_not_allowed'))).toBe(ERROR_CODE_MESSAGES.direct_chat_not_allowed);
    expect(describeError(new ApiError(409, 'Some new backend rule.', {}, null, 'brand_new_code'))).toBe(MESSAGES.conflict);
  });

  it('has Arabic copy for every conflict code of the contract', () => {
    const documented = [
      'email_taken', 'account_protected', 'reset_token_invalid', 'course_code_taken', 'course_inactive', 'teacher_inactive',
      'capacity_below_enrollments', 'student_number_taken', 'student_has_active_enrollments', 'already_enrolled', 'group_full',
      'group_not_open', 'student_not_active', 'enrollment_transition_invalid', 'material_not_a_link', 'material_not_a_file',
      'submission_closed', 'submission_graded', 'max_score_below_grades', 'group_cancelled',
      'session_outside_group_dates', 'session_exists', 'student_not_enrolled', 'correction_required', 'correction_unchanged',
      'correction_immutable', 'max_score_below_marks', 'mark_exceeds_maximum', 'enrollment_already_invoiced',
      'invoice_enrollment_mismatch', 'allocation_target_invalid', 'payment_over_allocation', 'invoice_over_allocation',
      'refund_exceeds_available', 'invoice_not_voidable', 'invoice_lines_mismatch', 'finance_record_immutable',
      'concurrent_update', 'resource_in_use', 'direct_chat_not_allowed',
      'exam_is_online', 'exam_not_online', 'exam_window_invalid', 'exam_has_attempts', 'exam_not_open', 'exam_not_ready',
      'attempt_already_submitted', 'attempt_closed', 'attempt_not_submitted', 'grading_incomplete', 'enrollment_not_completed',
    ];
    expect(documented.filter((code) => !ERROR_CODE_MESSAGES[code])).toEqual([]);
  });
});

describe('fieldErrorsFrom', () => {
  it('maps only known fields of a 422 to Arabic', () => {
    const error = new ApiError(422, 'x', { email: ['The email field is required.'], other: ['x'] });
    expect(fieldErrorsFrom(error, ['email'])).toEqual({ email: MESSAGES.required });
  });

  it('ignores non-validation errors', () => {
    expect(fieldErrorsFrom(new ApiError(409, 'x'), ['email'])).toEqual({});
  });

  it('collects nested row errors by prefix', () => {
    const error = new ApiError(422, 'x', { 'marks.1.score': ['An absent student has no score.'], title: ['x'] });
    expect(nestedFieldErrors(error, 'marks.')).toEqual({ 'marks.1.score': 'الطالب الغائب لا تُرصد له درجة.' });
  });
});
