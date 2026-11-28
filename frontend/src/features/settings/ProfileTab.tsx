import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { CircleAlert, ImageUp, RotateCw, Save } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { describeLoadError } from '../../lib/api/messages';
import { settingsApi } from '../../lib/api/settings';
import type { InstituteProfile } from '../../lib/api/types';
import { UPLOAD_LIMITS } from '../../lib/uploads';
import { useResource } from '../../lib/useKeyset';
import { toFormValues, useEntityForm, type FieldSpec } from '../../components/forms/entityForm';
import { FormFields } from '../../components/forms/FormFields';
import { useSubmission } from '../../components/forms/useSubmission';
import { Button } from '../../components/ui/Button';
import { Alert, EmptyState, Skeleton } from '../../components/ui/Display';
import { FileInput } from '../../components/ui/FileInput';
import { FormField } from '../../components/ui/FormField';
import { useToast } from '../../components/ui/Toast';
import page from '../../components/layout/Page.module.css';
import styles from './SettingsPage.module.css';

const CURRENCY = /^[A-Z]{3}$/;

const PROFILE_FIELDS: FieldSpec[] = [
  { name: 'name', label: 'اسم المعهد', required: true, maxLength: 200, wide: true },
  { name: 'phone', label: 'الهاتف', dir: 'ltr', maxLength: 30 },
  { name: 'email', label: 'البريد الإلكتروني', kind: 'email', dir: 'ltr' },
  { name: 'currency_code', label: 'رمز العملة', required: true, dir: 'ltr', maxLength: 3, hint: 'ثلاثة أحرف لاتينية كبيرة، مثل JOD أو USD.' },
  { name: 'address', label: 'العنوان', kind: 'textarea', maxLength: 500, wide: true },
];

/** The institute's name, contacts and currency (a full replacement), and its logo. */
export function ProfileTab() {
  const toast = useToast();
  const { setProfile } = useShellData();
  const profile = useResource((signal) => settingsApi.profile(signal), 'settings-profile');
  const initial = useMemo(() => toFormValues(PROFILE_FIELDS, profile.data ? { ...profile.data } : null), [profile.data]);
  const form = useEntityForm(PROFILE_FIELDS, initial, 'edit');
  const { reset } = form;
  const [logo, setLogo] = useState<File | null>(null);
  const [logoError, setLogoError] = useState('');
  const uploading = useSubmission(['logo']);
  const [brokenLogo, setBrokenLogo] = useState<string | null>(null);
  // A local preview of the chosen logo before it is uploaded; the object URL is released when it changes.
  const [preview, setPreview] = useState<string | null>(null);
  useEffect(() => {
    if (!logo) {
      setPreview(null);
      return;
    }
    const url = URL.createObjectURL(logo);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [logo]);

  useEffect(() => {
    reset(initial);
  }, [initial, reset]);

  const saved = (next: InstituteProfile) => {
    setProfile(next);
    profile.setData(next);
  };

  const text = (name: string) => {
    const value = form.values[name];
    return typeof value === 'string' && value.trim() !== '' ? value.trim() : null;
  };

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    const currency = (text('currency_code') ?? '').toUpperCase();
    if (!CURRENCY.test(currency)) {
      form.setFormError('رمز العملة ثلاثة أحرف لاتينية كبيرة، مثل JOD.');
      return;
    }
    const result = await form.submit(() =>
      settingsApi.updateProfile({ name: text('name'), phone: text('phone'), email: text('email'), address: text('address'), currency_code: currency }),
    );
    if (result) {
      saved(result);
      toast.show('success', 'حُفظت بيانات المعهد.');
    }
  };

  const upload = async () => {
    if (!logo) return setLogoError('اختر صورة الشعار أولاً.');
    setLogoError('');
    const result = await uploading.run(() => settingsApi.uploadLogo(logo));
    if (result) {
      saved(result);
      setLogo(null);
      toast.show('success', 'حُدّث شعار المعهد.');
    }
  };

  if (profile.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل بيانات المعهد" description={describeLoadError(profile.error)} action={<Button variant="secondary" icon={RotateCw} onClick={profile.reload}>إعادة المحاولة</Button>} />;
  }
  if (!profile.data) {
    return (
      <div className={page.stack} aria-hidden="true">
        <Skeleton width="50%" height={20} />
        <Skeleton width="70%" />
        <Skeleton width="60%" />
      </div>
    );
  }

  const shownLogo = preview ?? (profile.data.logo_url && brokenLogo !== profile.data.logo_url ? profile.data.logo_url : null);
  const shownName = text('name') ?? profile.data.name;

  return (
    <div className={page.sections}>
      {!profile.data.is_configured ? <Alert tone="warning" title="لم تُحفظ بيانات المعهد بعد">أكمل البيانات واحفظها لتظهر في الواجهة والفواتير.</Alert> : null}
      <section className={styles.card} aria-labelledby="logo-title">
        <div className={styles.cardHead}>
          <h2 id="logo-title" className={styles.cardTitle}>
            هوية المعهد
          </h2>
          <p className={page.muted}>هكذا يظهر المعهد في أعلى المنصة وعلى الشهادات.</p>
        </div>
        <div className={styles.brandPreview} aria-label="معاينة الهوية">
          <span className={styles.previewLogo}>
            {shownLogo ? <img src={shownLogo} alt="" onError={() => !preview && setBrokenLogo(profile.data?.logo_url ?? null)} /> : <span aria-hidden="true">{shownName.trim().charAt(0)}</span>}
          </span>
          <span className={styles.previewName}>{shownName}</span>
          {preview ? <span className={styles.previewTag}>معاينة قبل الرفع</span> : null}
        </div>
        <div className={styles.logoRow}>
          {profile.data.logo_url && brokenLogo !== profile.data.logo_url ? (
            <img src={profile.data.logo_url} alt="شعار المعهد الحالي" className={styles.logo} onError={() => setBrokenLogo(profile.data?.logo_url ?? null)} />
          ) : (
            <span className={styles.logoEmpty}>{profile.data.logo_url ? 'تعذّر عرض الشعار' : 'لا يوجد شعار'}</span>
          )}
          <div className={styles.logoForm}>
            {uploading.formError ? <Alert tone="error" live="assertive">{uploading.formError}</Alert> : null}
            <FormField label="صورة الشعار" hint="JPG أو PNG أو WEBP حتى 2 MB. يُفضَّل شعار مربع بخلفية شفافة." error={logoError || uploading.fieldErrors.logo}>
              {(control) => (
                <FileInput
                  {...control}
                  value={logo}
                  onChange={(file) => {
                    setLogo(file);
                    setLogoError('');
                  }}
                  extensions={UPLOAD_LIMITS.logo.extensions}
                  maxKb={UPLOAD_LIMITS.logo.maxKb}
                  onReject={setLogoError}
                  disabled={uploading.saving}
                />
              )}
            </FormField>
            <div className={page.actionsRow}>
              <Button variant="secondary" icon={ImageUp} loading={uploading.saving} disabled={!logo} onClick={upload}>
                ارفع الشعار
              </Button>
            </div>
          </div>
        </div>
      </section>
      <section className={styles.card} aria-labelledby="profile-title">
        <form onSubmit={submit} noValidate className={page.stack}>
          <div className={styles.cardHead}>
            <h2 id="profile-title" className={styles.cardTitle}>
              بيانات المعهد
            </h2>
            <p className={page.muted}>تظهر على الفواتير والشهادات وكشوف الدرجات.</p>
          </div>
          {form.formError ? <Alert tone="error" live="assertive">{form.formError}</Alert> : null}
          <FormFields fields={PROFILE_FIELDS} form={form} mode="edit" />
          <div className={styles.saveRow}>
            <span className={page.muted} aria-live="polite">
              {form.dirty ? 'تغييرات لم تُحفظ بعد.' : 'كل التغييرات محفوظة.'}
            </span>
            <Button type="submit" icon={Save} loading={form.saving} disabled={!form.dirty}>
              احفظ التغييرات
            </Button>
          </div>
        </form>
      </section>
    </div>
  );
}
