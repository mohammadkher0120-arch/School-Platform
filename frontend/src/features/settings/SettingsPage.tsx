import { useSearchParams } from 'react-router-dom';
import { useAuth } from '../../app/auth';
import { PageHeader } from '../../components/layout/PageHeader';
import { Panel } from '../../components/ui/Display';
import { Tabs } from '../../components/ui/Tabs';
import page from '../../components/layout/Page.module.css';
import { ProfileTab } from './ProfileTab';
import { RolesTab } from './RolesTab';
import { UsersTab } from './UsersTab';

type Tab = 'profile' | 'users' | 'roles';

/** Screen (administrator): the institute profile and logo, user accounts and the fixed roles. */
export function SettingsPage() {
  const { can } = useAuth();
  const [params, setParams] = useSearchParams();
  const tabs: Array<{ key: Tab; label: string }> = [
    ...(can('settings.manage') ? [{ key: 'profile' as const, label: 'ملف المعهد' }] : []),
    ...(can('users.manage')
      ? [
          { key: 'users' as const, label: 'المستخدمون' },
          { key: 'roles' as const, label: 'الأدوار والصلاحيات' },
        ]
      : []),
  ];
  const requested = params.get('tab');
  const tab: Tab = tabs.find((item) => item.key === requested)?.key ?? tabs[0]?.key ?? 'profile';

  return (
    <>
      <PageHeader title="الإعدادات" description="بيانات المعهد وحسابات المستخدمين." breadcrumbs={[{ label: 'الإعدادات' }]} />
      <Panel>
        <div className={page.stack}>
          {tabs.length > 1 ? (
            <Tabs label="الإعدادات" idPrefix="settings" value={tab} onChange={(next) => setParams(next === tabs[0]?.key ? {} : { tab: next }, { replace: true })} items={tabs} />
          ) : null}
          <div id="settings-panel" role={tabs.length > 1 ? 'tabpanel' : undefined} aria-labelledby={tabs.length > 1 ? `settings-tab-${tab}` : undefined}>
            {tab === 'profile' ? <ProfileTab /> : tab === 'users' ? <UsersTab /> : <RolesTab />}
          </div>
        </div>
      </Panel>
    </>
  );
}
