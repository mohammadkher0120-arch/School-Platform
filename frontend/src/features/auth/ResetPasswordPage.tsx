import { useRef, useState, type FormEvent } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { ArrowRight, Circle, CircleCheck, Lock } from 'lucide-react';
import { ApiError } from '../../lib/api/client';
import { authApi } from '../../lib/api/auth';
import { describeError, fieldErrorsFrom, MESSAGES } from '../../lib/api/messages';
import { Button } from '../../components/ui/Button';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { PasswordInput } from '../../components/ui/Input';
import { AuthLayout } from '../../components/layout/AuthLayout';
import { validateConfirmation, validateNewPassword } from './validation';
import styles from './AuthForms.module.css';

const INVALID_TOKEN = 'رابط إعادة التعيين غير صالح أو انتهت صلاحيته. اطلب رابطاً جديداً.';

/** Target of the mailed link `/reset-password?token=…&email=…` (docs/api/00 §1 step 8). */
export function ResetPasswordPage() {
  const [params] = useSearchParams();
  const token = params.get('token') ?? '';
  const email = params.get('email') ?? '';
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [errors, setErrors] = useState<{ password?: string | null; confirmation?: string | null }>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [tokenInvalid, setTokenInvalid] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [done, setDone] = useState(false);
  const passwordRef = useRef<HTMLInputElement>(null);
  const confirmationRef = useRef<HTMLInputElement>(null);

  const backLink = (
    <div className={styles.center}>
      <Link to="/login" className={`${styles.link} ${styles.backLink}`}>
        <ArrowRight size={16} strokeWidth={1.75} aria-hidden="true" />
        العودة إلى تسجيل الدخول
      </Link>
    </div>
  );

  if (!token || !email) {
    return (
      <AuthLayout variant="plain" title="إعادة تعيين كلمة المرور">
        <div className={styles.success}>
          <Alert tone="error">الرابط غير مكتمل. افتح الرابط من رسالة البريد كما هو، أو اطلب رابطاً جديداً.</Alert>
          <Link to="/forgot-password" className={styles.link}>
            طلب رابط جديد
          </Link>
          {backLink}
        </div>
      </AuthLayout>
    );
  }

  if (done) {
    return (
      <AuthLayout variant="plain" title="تم تغيير كلمة المرور">
        <div className={styles.success}>
          <Alert tone="success">حُفظت كلمة المرور الجديدة. سجّل الدخول بها الآن.</Alert>
          <Link to="/login" className={styles.link}>
            الانتقال إلى تسجيل الدخول
          </Link>
        </div>
      </AuthLayout>
    );
  }

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (submitting) return;
    const next = { password: validateNewPassword(password), confirmation: validateConfirmation(password, confirmation) };
    setErrors(next);
    setFormError(null);
    if (next.password) return passwordRef.current?.focus();
    if (next.confirmation) return confirmationRef.current?.focus();

    setSubmitting(true);
    try {
      await authApi.resetPassword({ email, token, password });
      setDone(true);
    } catch (reason) {
      const fields = fieldErrorsFrom(reason, ['password']);
      if (fields.password) {
        setErrors({ password: fields.password });
        passwordRef.current?.focus();
      } else if (reason instanceof ApiError && (reason.errorCode === 'reset_token_invalid' || reason.status === 422)) {
        setTokenInvalid(true);
      } else if (reason instanceof ApiError && reason.status === 429) {
        setFormError(MESSAGES.rateLimited);
      } else {
        setFormError(describeError(reason));
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <AuthLayout variant="plain" title="إعادة تعيين كلمة المرور" description="أنشئ كلمة مرور جديدة وآمنة لحسابك في نَسَق.">
      <form className={styles.form} onSubmit={onSubmit} noValidate>
        {tokenInvalid ? (
          <Alert tone="error" live="assertive" action={<Link to="/forgot-password" className={styles.link}>طلب رابط جديد</Link>}>
            {INVALID_TOKEN}
          </Alert>
        ) : null}
        {formError ? (
          <Alert tone="error" live="assertive">
            {formError}
          </Alert>
        ) : null}
        <FormField label="كلمة المرور الجديدة" error={errors.password}>
          {(control) => (
            <PasswordInput
              {...control}
              ref={passwordRef}
              size="auth"
              autoComplete="new-password"
              leadingIcon={Lock}
              placeholder="أدخل كلمة المرور الجديدة"
              value={password}
              onChange={(event) => {
                setPassword(event.target.value);
                if (errors.password) setErrors((current) => ({ ...current, password: validateNewPassword(event.target.value) }));
              }}
              onBlur={(event) => event.target.value && setErrors((current) => ({ ...current, password: validateNewPassword(event.target.value) }))}
              autoFocus
            />
          )}
        </FormField>
        {/* Live length requirement, as in the reference (circle → check once 12 characters are typed). */}
        <p className={`${styles.requirement} ${password.length >= 12 ? styles.requirementMet : ''}`} aria-live="polite">
          {password.length >= 12 ? <CircleCheck size={16} strokeWidth={1.75} aria-hidden="true" /> : <Circle size={16} strokeWidth={1.75} aria-hidden="true" />}
          <span>12 حرفاً على الأقل</span>
          <span className="visually-hidden">{password.length >= 12 ? '(متحقق)' : '(غير متحقق بعد)'}</span>
        </p>
        <FormField label="تأكيد كلمة المرور الجديدة" error={errors.confirmation}>
          {(control) => (
            <PasswordInput
              {...control}
              ref={confirmationRef}
              size="auth"
              autoComplete="new-password"
              leadingIcon={Lock}
              placeholder="أعد إدخال كلمة المرور الجديدة"
              value={confirmation}
              onChange={(event) => {
                setConfirmation(event.target.value);
                if (errors.confirmation) setErrors((current) => ({ ...current, confirmation: validateConfirmation(password, event.target.value) }));
              }}
              onBlur={(event) => event.target.value && setErrors((current) => ({ ...current, confirmation: validateConfirmation(password, event.target.value) }))}
            />
          )}
        </FormField>
        <Button type="submit" size="auth" fullWidth loading={submitting}>
          حفظ كلمة المرور الجديدة
        </Button>
        {backLink}
      </form>
    </AuthLayout>
  );
}
