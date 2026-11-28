import { CircleAlert, GraduationCap, RotateCw, ShieldCheck, UserCog, UsersRound, type LucideIcon } from 'lucide-react';
import { describeLoadError } from '../../lib/api/messages';
import { usersApi } from '../../lib/api/settings';
import { countOf, NOUNS } from '../../lib/arabicCount';
import { PERMISSION_AREAS, PERMISSION_LABELS } from '../../lib/labels';
import { useResource } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { EmptyState, Skeleton } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import styles from './SettingsPage.module.css';

const ROLE_ICON: Record<string, LucideIcon> = { institute_admin: UserCog, teacher: UsersRound, student: GraduationCap };

/** The three fixed roles and their permissions, grouped by area (read-only: they change only with a deployment). */
export function RolesTab() {
  const roles = useResource((signal) => usersApi.roles(signal), 'roles');

  if (roles.status === 'error') {
    return <EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل الأدوار" description={describeLoadError(roles.error)} action={<Button variant="secondary" icon={RotateCw} onClick={roles.reload}>إعادة المحاولة</Button>} />;
  }
  if (!roles.data) {
    return (
      <div className={styles.roles} aria-hidden="true">
        <Skeleton height={280} />
        <Skeleton height={280} />
        <Skeleton height={280} />
      </div>
    );
  }
  if (roles.data.length === 0) return <EmptyState icon={ShieldCheck} title="لا توجد أدوار." />;

  return (
    <div className={page.stack}>
      <p className={page.muted}>الأدوار ثابتة في النظام؛ يُسند الدور للحساب من قسم المستخدمين.</p>
      <div className={styles.roles}>
        {roles.data.map((role) => {
          const Icon = ROLE_ICON[role.name] ?? ShieldCheck;
          const granted = new Set(role.permissions);
          const areas = PERMISSION_AREAS.map((area) => ({ ...area, items: role.permissions.filter((permission) => permission.startsWith(`${area.key}.`)) })).filter((area) => area.items.length > 0);
          const other = role.permissions.filter((permission) => !PERMISSION_AREAS.some((area) => permission.startsWith(`${area.key}.`)));
          return (
            <section key={role.id} className={styles.role} aria-labelledby={`role-${role.id}`}>
              <div className={styles.roleHead}>
                <span className={styles.roleIcon} aria-hidden="true">
                  <Icon size={22} strokeWidth={1.75} />
                </span>
                <div className={page.cellStack}>
                  <h2 id={`role-${role.id}`} className={styles.roleTitle}>
                    {role.display_name_ar}
                  </h2>
                  <span className={page.muted}>{countOf(granted.size, NOUNS.permission)}</span>
                </div>
              </div>
              <dl className={styles.areas}>
                {[...areas, ...(other.length > 0 ? [{ key: 'other', label: 'أخرى', items: other }] : [])].map((area) => (
                  <div key={area.key} className={styles.area}>
                    <dt>{area.label}</dt>
                    <dd>
                      <ul className={styles.permissions}>
                        {area.items.map((permission) => (
                          <li key={permission} title={permission}>
                            {PERMISSION_LABELS[permission] ?? permission}
                          </li>
                        ))}
                      </ul>
                    </dd>
                  </div>
                ))}
              </dl>
            </section>
          );
        })}
      </div>
    </div>
  );
}
