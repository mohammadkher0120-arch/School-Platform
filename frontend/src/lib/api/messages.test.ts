import { ApiError } from './client';
import { describeError, fieldErrorsFrom, MESSAGES } from './messages';

describe('describeError', () => {
  it('maps status codes to the approved Arabic copy', () => {
    expect(describeError(new ApiError(0, null))).toBe(MESSAGES.network);
    expect(describeError(new ApiError(401, 'Unauthenticated.'))).toBe(MESSAGES.sessionExpired);
    expect(describeError(new ApiError(403, 'This action is unauthorized.'))).toBe(MESSAGES.forbidden);
    expect(describeError(new ApiError(404, 'Not Found'))).toBe(MESSAGES.notFound);
    expect(describeError(new ApiError(422, 'x', { email: ['bad'] }))).toBe(MESSAGES.validation);
    expect(describeError(new ApiError(429, 'Too Many Attempts.', {}, 30))).toBe(MESSAGES.rateLimited);
    expect(describeError(new ApiError(503, 'The service is temporarily unavailable.'))).toBe(MESSAGES.server);
  });

  it('translates known 409 texts and never shows unknown English', () => {
    expect(describeError(new ApiError(409, 'The academic year is locked.'))).toBe(MESSAGES.lockedYear);
    expect(describeError(new ApiError(409, 'The student profile conflicts with another change.'))).toBe(MESSAGES.concurrentEdit);
    expect(describeError(new ApiError(409, 'Some new backend rule.'))).toBe(MESSAGES.conflict);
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
});
