import { useCallback, useRef, useState } from 'react';
import { describeError, fieldErrorsFrom, MESSAGES } from '../../lib/api/messages';

/**
 * Saving state for hand-built dialogs: blocks double submits, and turns a failure into an Arabic banner plus
 * per-field messages for the named fields (422), or the coded sentence (409, 403…).
 */
export function useSubmission(fieldNames: readonly string[] = []) {
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const busy = useRef(false);
  const names = useRef(fieldNames);
  names.current = fieldNames;

  /**
   * Runs the write. `handle` may claim a failure first (for row errors of a bulk save) by returning true; the banner
   * then shows the validation sentence.
   */
  const run = useCallback(async <T,>(action: () => Promise<T>, handle?: (error: unknown) => boolean): Promise<T | null> => {
    if (busy.current) return null;
    busy.current = true;
    setSaving(true);
    setFormError(null);
    setFieldErrors({});
    try {
      return await action();
    } catch (error) {
      if (handle?.(error)) {
        setFormError(MESSAGES.validation);
        return null;
      }
      const fields = fieldErrorsFrom(error, names.current);
      if (Object.keys(fields).length > 0) {
        setFieldErrors(fields);
        setFormError(MESSAGES.validation);
      } else {
        setFormError(describeError(error));
      }
      return null;
    } finally {
      busy.current = false;
      setSaving(false);
    }
  }, []);

  const reset = useCallback(() => {
    setFormError(null);
    setFieldErrors({});
  }, []);

  return { saving, formError, setFormError, fieldErrors, setFieldErrors, run, reset };
}
