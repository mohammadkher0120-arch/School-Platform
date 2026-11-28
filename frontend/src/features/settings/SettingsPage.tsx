import { useRef } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Building2, ShieldCheck, UsersRound, type LucideIcon } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { cx } from '../../lib/cx';
import { EASE, gsap, prefersReducedMotion, useGSAP } from '../../lib/motion/motion';
import { useMediaQuery } from '../../lib/useMediaQuery';
import { PageHeader } from '../../components/layout/PageHeader';
import { Tabs } from '../../components/ui/Tabs';
import { ProfileTab } from './ProfileTab';
import { RolesTab } from './RolesTab';
import { UsersTab } from './UsersTab';
import styles from './SettingsPage.module.css';

type Tab = 'profile' | 'users' | 'roles';

const SECTIONS: Record<Tab, { label: string; description: string; icon: LucideIcon }> = {
  profile: { label: 'ملف المعهد', description: 'الاسم والشعار والعملة وبيانات التواصل', icon: Building2 },
  users: { label: 'المستخدمون', description: 'حسابات الدخول وأدوارها وحالتها', icon: UsersRound },
  roles: { label: 'الأدوار والصلاحيات', description: 'ما يستطيعه المدير والمدرّس والطالب', icon: ShieldCheck },
};

/** Screen (administrator): the institute profile and logo, user accounts and the fixed roles. */
export function SettingsPage() {
  const { can } = useAuth();
  const [params, setParams] = useSearchParams();
  // The side navigation needs room beside the content: from 1280px; tabs below that.
  const wide = useMediaQuery('(min-width: 1280px)');
  const bodyRef = useRef<HTMLDivElement>(null);
  const tabs: Tab[] = [...(can('settings.manage') ? (['profile'] as const) : []), ...(can('users.manage') ? (['users', 'roles'] as const) : [])];
  const requested = params.get('tab');
  const tab: Tab = tabs.find((item) => item === requested) ?? tabs[0] ?? 'profile';
  const select = (next: Tab) => setParams(next === tabs[0] ? {} : { tab: next }, { replace: true });

  useGSAP(
    () => {
      if (!bodyRef.current || prefersReducedMotion()) return;
      gsap.fromTo(bodyRef.current, { autoAlpha: 0, y: 6 }, { autoAlpha: 1, y: 0, duration: 0.24, ease: EASE.out, clearProps: 'opacity,visibility,transform' });
    },
    { dependencies: [tab] },
  );

  return (
    <>
      <PageHeader title="الإعدادات" description="بيانات المعهد وحسابات المستخدمين والأدوار." breadcrumbs={[{ label: 'الإعدادات' }]} />
      <div className={cx(styles.layout, (!wide || tabs.length < 2) && styles.layoutSingle)}>
        {tabs.length > 1 && wide ? (
          <nav className={styles.sideNav} aria-label="أقسام الإعدادات">
            <ul>
              {tabs.map((key) => {
                const section = SECTIONS[key];
                const Icon = section.icon;
                return (
                  <li key={key}>
                    <button type="button" className={cx(styles.sideItem, tab === key && styles.sideItemOn)} aria-current={tab === key ? 'page' : undefined} onClick={() => select(key)}>
                      <Icon size={20} strokeWidth={1.75} aria-hidden="true" />
                      <span className={styles.sideText}>
                        <span className={styles.sideLabel}>{section.label}</span>
                        <span className={styles.sideDescription}>{section.description}</span>
                      </span>
                    </button>
                  </li>
                );
              })}
            </ul>
          </nav>
        ) : null}
        <div className={styles.content}>
          {tabs.length > 1 && !wide ? <Tabs label="الإعدادات" idPrefix="settings" value={tab} onChange={select} items={tabs.map((key) => ({ key, label: SECTIONS[key].label }))} /> : null}
          <div ref={bodyRef} id="settings-panel" role={tabs.length > 1 && !wide ? 'tabpanel' : undefined} aria-labelledby={tabs.length > 1 && !wide ? `settings-tab-${tab}` : undefined}>
            {tab === 'profile' ? <ProfileTab /> : tab === 'users' ? <UsersTab /> : <RolesTab />}
          </div>
        </div>
      </div>
    </>
  );
}
