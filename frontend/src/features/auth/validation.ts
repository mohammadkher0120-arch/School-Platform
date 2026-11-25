import { MESSAGES } from '../../lib/api/messages';

// Early client checks only; the backend contract (docs/api/01) stays authoritative.
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export function validateEmail(value: string): string | null {
  if (!value.trim()) return MESSAGES.required;
  if (!EMAIL.test(value.trim()) || value.trim().length > 254) return MESSAGES.invalidEmail;
  return null;
}

export function validateRequired(value: string): string | null {
  return value ? null : MESSAGES.required;
}

/** Reset/change password: min 12 (auth contract), max 4096. */
export function validateNewPassword(value: string): string | null {
  if (!value) return MESSAGES.required;
  if (value.length < 12) return MESSAGES.passwordMin;
  if (value.length > 4096) return 'كلمة المرور أطول من المسموح.';
  return null;
}

export function validateConfirmation(password: string, confirmation: string): string | null {
  if (!confirmation) return MESSAGES.required;
  return password === confirmation ? null : MESSAGES.passwordMismatch;
}
