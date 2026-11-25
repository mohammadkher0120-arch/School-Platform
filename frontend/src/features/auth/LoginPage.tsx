import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Lock, LogIn, Mail } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { ApiError } from '../../lib/api/client';
import { describeError, MESSAGES } from '../../lib/api/messages';
import { Button } from '../../components/ui/Button';
import { Alert } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { PasswordInput, TextInput } from '../../components/ui/Input';
import { AuthLayout } from '../../components/layout/AuthLayout';
import { validateEmail, validateRequired } from './validation';
import styles from './AuthForms.module.css';

type Field = 'email' | 'password';

export function LoginPage() {
  const { login, sessionExpired } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState<Partial<Record<Field, string>>>({});
  const [touched, setTouched] = useState<Partial<Record<Field, boolean>>>({});
  const [formError, setFormError] = useState<string | null>(null);
  const [blockedUntil, setBlockedUntil] = useState<number | null>(null);
  const [submitting, setSubmitting] = useState(false);
  const emailRef = useRef<HTMLInputElement>(null);
  const passwordRef = useRef<HTMLInputElement>(null);

  const from = (location.state as { from?: string } | null)?.from ?? '/';

  useEffect(() => {
    if (blockedUntil === null) return;
    const timer = window.setTimeout(() => setBlockedUntil(null), Math.max(0, blockedUntil - Date.now()));
    return () => window.clearTimeout(timer);
  }, [blockedUntil]);

  const validate = (field: Field, value: string) => (field === 'email' ? validateEmail(value) : validateRequired(value));

  const onBlur = (field: Field, value: string) => {
    setTouched((current) => ({ ...current, [field]: true }));
    setErrors((current) => ({ ...current, [field]: validate(field, value) ?? undefined }));
  };

  const onChange = (field: Field, value: string) => {
    if (field === 'email') setEmail(value);
    else setPassword(value);
    if (touched[field] || errors[field]) setErrors((current) => ({ ...current, [field]: validate(field, value) ?? undefined }));
  };

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (submitting || blockedUntil !== null) return;
    const next = { email: validateEmail(email) ?? undefined, password: validateRequired(password) ?? undefined };
    setErrors(next);
    setTouched({ email: true, password: true });
    setFormError(null);
    if (next.email) return emailRef.current?.focus();
    if (next.password) return passwordRef.current?.focus();

    setSubmitting(true);
    try {
      await login(email.trim(), password);
      navigate(from, { replace: true });
    } catch (error) {
      setPassword('');
      if (error instanceof ApiError && error.status === 401) {
        setFormError(MESSAGES.wrongCredentials);
        passwordRef.current?.focus();
      } else if (error instanceof ApiError && error.status === 429) {
        setFormError(MESSAGES.rateLimited);
        if (error.retryAfter !== null) setBlockedUntil(Date.now() + error.retryAfter * 1000);
      } else if (error instanceof ApiError && error.status === 422) {
        setFormError(MESSAGES.validation);
      } else {
        setFormError(describeError(error));
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <AuthLayout title="تسجيل الدخول" description="مرحباً بك في منصة نَسَق لإدارة التعليم">
      <form className={styles.form} onSubmit={onSubmit} noValidate>
        {sessionExpired && !formError ? (
          <Alert tone="info">{MESSAGES.sessionExpired}</Alert>
        ) : null}
        {formError ? (
          <Alert tone="error" live="assertive">
            {formError}
            {blockedUntil !== null ? <span className={styles.block}>زر الدخول متوقف مؤقتاً حتى انتهاء مدة الانتظار.</span> : null}
          </Alert>
        ) : null}

        <FormField label="البريد الإلكتروني" required error={errors.email}>
          {(control) => (
            <TextInput
              {...control}
              ref={emailRef}
              size="auth"
              type="email"
              inputMode="email"
              autoComplete="username"
              dir="ltr"
              leadingIcon={Mail}
              placeholder="أدخل بريدك الإلكتروني"
              value={email}
              onChange={(event) => onChange('email', event.target.value)}
              onBlur={(event) => onBlur('email', event.target.value)}
              autoFocus
            />
          )}
        </FormField>

        <FormField label="كلمة المرور" required error={errors.password}>
          {(control) => (
            <PasswordInput
              {...control}
              ref={passwordRef}
              size="auth"
              autoComplete="current-password"
              leadingIcon={Lock}
              placeholder="أدخل كلمة المرور"
              value={password}
              onChange={(event) => onChange('password', event.target.value)}
              onBlur={(event) => onBlur('password', event.target.value)}
            />
          )}
        </FormField>

        <div className={styles.inlineLink}>
          <Link to="/forgot-password" className={styles.link}>
            نسيت كلمة المرور؟
          </Link>
        </div>

        <Button type="submit" size="auth" fullWidth icon={LogIn} iconPosition="edge" loading={submitting} disabled={blockedUntil !== null}>
          تسجيل الدخول
        </Button>
      </form>
    </AuthLayout>
  );
}
