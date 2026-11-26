import { useSearchParams } from 'react-router-dom';
import { useAuth } from '../../app/auth';
import { PageHeader } from '../../components/layout/PageHeader';
import { Panel } from '../../components/ui/Display';
import { Tabs } from '../../components/ui/Tabs';
import page from '../../components/layout/Page.module.css';
import { CoursesPanel } from './CoursesPanel';
import { GroupsTable } from './GroupsTable';

type Tab = 'groups' | 'courses';

const COPY = {
  admin: { title: 'الدورات والمجموعات', description: 'أدر الدورات التي يقدّمها المعهد ومجموعاتها وأساتذتها ومواعيدها.' },
  teacher: { title: 'مجموعاتي', description: 'المجموعات التي تدرّسها. افتح مجموعة لإدارة محاضراتها ووظائفها وحضورها وامتحاناتها.' },
  student: { title: 'دوراتي', description: 'المجموعات التي تدرس فيها. افتح مجموعة لمتابعة محاضراتها ووظائفها ودرجاتك.' },
  none: { title: 'المجموعات', description: '' },
} as const;

/** Screen: courses and groups for the administrator, «my groups» for a teacher, «my courses» for a student. */
export function GroupsPage() {
  const { perspective } = useAuth();
  const [params, setParams] = useSearchParams();
  const isAdmin = perspective === 'admin';
  const tab: Tab = isAdmin && params.get('tab') === 'courses' ? 'courses' : 'groups';
  const copy = COPY[perspective];

  return (
    <>
      <PageHeader title={copy.title} description={copy.description} breadcrumbs={[{ label: copy.title }]} />
      <Panel>
        <div className={page.stack}>
          {isAdmin ? (
            <Tabs
              label="الدورات والمجموعات"
              idPrefix="catalog"
              value={tab}
              onChange={(next) => setParams(next === 'courses' ? { tab: 'courses' } : {}, { replace: true })}
              items={[
                { key: 'groups', label: 'المجموعات' },
                { key: 'courses', label: 'الدورات' },
              ]}
            />
          ) : null}
          <div id="catalog-panel" role={isAdmin ? 'tabpanel' : undefined} aria-labelledby={isAdmin ? `catalog-tab-${tab}` : undefined}>
            {tab === 'courses' ? <CoursesPanel /> : <GroupsTable />}
          </div>
        </div>
      </Panel>
    </>
  );
}
