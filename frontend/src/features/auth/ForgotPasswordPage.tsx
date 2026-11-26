import { useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { ArrowRight, Mail } from 'lucide-react';
import { ApiError } from '../../lib/api/client';
import { authApi } from '../../lib/api/auth';
import { describeError, fieldErrorsFrom, MESSAGES } from '../../lib/api/messages';
import { Button } from '../../components/ui/Button';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { TextInput } from '../../components/ui/Input';
import { AuthLayout } from '../../components/layout/AuthLayout';
import { validateEmail } from './validation';
import styles from './AuthForms.module.css';

export function ForgotPasswordPage() {
  const [email, setEmail] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const [sent, setSent] = useState(false);
  const emailRef = useRef<HTMLInputElement>(null);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (submitting) return;
    const problem = validateEmail(email);
    setError(problem);
    setFormError(null);
    if (problem) return emailRef.current?.focus();

    setSubmitting(true);
    try {
      await authApi.forgotPassword(email.trim());
      setSent(true);
    } catch (reason) {
      const fields = fieldErrorsFrom(reason, ['email']);
      if (fields.email) {
        setError(fields.email);
        emailRef.current?.focus();
      } else if (reason instanceof ApiError && reason.status === 429) {
        setFormError(MESSAGES.rateLimited);
      } else {
        setFormError(describeError(reason));
      }
    } finally {
      setSubmitting(false);
    }
  };

  const backLink = (
    <div className={styles.center}>
      <Link to="/login" className={`${styles.link} ${styles.backLink}`}>
        <ArrowRight size={16} strokeWidth={1.75} aria-hidden="true" />
        العودة إلى تسجيل الدخول
      </Link>
    </div>
  );

  if (sent) {
    return (
      <AuthLayout variant="plain" title="تحقق من بريدك" description="أرسلنا التعليمات إن كان العنوان مسجلاً لدينا.">
        <div className={styles.success}>
          {/* The backend answers the same for every address, so the screen never reveals whether an account exists. */}
          <Alert tone="success">إذا كان البريد الإلكتروني مرتبطاً بحساب فعّال، فستصلك رسالة تحتوي على رابط لإعادة تعيين كلمة المرور.</Alert>
          {backLink}
        </div>
      </AuthLayout>
    );
  }

  return (
    <AuthLayout variant="plain" title="نسيت كلمة المرور؟" description="أدخل البريد الإلكتروني المرتبط بحسابك، وسنرسل إليك رابطاً لإعادة تعيين كلمة المرور.">
      <form className={styles.form} onSubmit={onSubmit} noValidate>
        {formError ? (
          <Alert tone="error" live="assertive">
            {formError}
          </Alert>
        ) : null}
        <FormField label="البريد الإلكتروني" error={error}>
          {(control) => (
            <TextInput
              {...control}
              ref={emailRef}
              size="auth"
              type="email"
              inputMode="email"
              autoComplete="email"
              dir="ltr"
              leadingIcon={Mail}
              placeholder="name@school.edu"
              value={email}
              onChange={(event) => {
                setEmail(event.target.value);
                if (error) setError(validateEmail(event.target.value));
              }}
              onBlur={(event) => setError(validateEmail(event.target.value))}
              autoFocus
            />
          )}
        </FormField>
        <Button type="submit" size="auth" fullWidth loading={submitting}>
          إرسال رابط الاستعادة
        </Button>
        {backLink}
      </form>
    </AuthLayout>
  );
}
