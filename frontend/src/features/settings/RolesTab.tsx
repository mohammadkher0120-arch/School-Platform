import { CircleAlert, RotateCw, ShieldCheck } from 'lucide-react';
import { describeLoadError } from '../../lib/api/messages';
import { usersApi } from '../../lib/api/settings';

import { useResource } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { EmptyState, Skeleton, Tag } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import styles from './SettingsPage.module.css';
import { countOf, NOUNS } from '../../lib/arabicCount';

/** The three fixed roles and their permissions (read-only: they change only with a deployment). */
export function RolesTab() {
  const roles = useResource((signal) => usersApi.roles(signal), 'roles');

  if (roles.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الأدوار" description={describeLoadError(roles.error)} action={<Button variant="secondary" icon={RotateCw} onClick={roles.reload}>إعادة المحاولة</Button>} />;
  }
  if (!roles.data) {
    return (
      <div className={page.stack} aria-hidden="true">
        <Skeleton width="40%" height={20} />
        <Skeleton width="80%" />
      </div>
    );
  }
  if (roles.data.length === 0) return <EmptyState icon={ShieldCheck} title="لا توجد أدوار." />;

  return (
    <div className={page.stack}>
      <p className={page.muted}>الأدوار ثابتة في النظام؛ يُسند الدور للحساب من تبويب المستخدمين.</p>
      {roles.data.map((role) => (
        <section key={role.id} className={styles.role} aria-labelledby={`role-${role.id}`}>
          <div className={page.sectionHeader}>
            <h2 id={`role-${role.id}`} className={page.sectionTitle}>
              {role.display_name_ar}
            </h2>
            <span className={page.muted}>{countOf(role.permissions.length, NOUNS.permission)}</span>
          </div>
          <ul className={styles.permissions} aria-label={`صلاحيات ${role.display_name_ar}`}>
            {role.permissions.map((permission) => (
              <li key={permission}>
                <Tag>
                  <bdi dir="ltr">{permission}</bdi>
                </Tag>
              </li>
            ))}
          </ul>
        </section>
      ))}
    </div>
  );
}
