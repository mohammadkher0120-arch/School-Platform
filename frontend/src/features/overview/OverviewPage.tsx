import { useAuth } from '../../app/auth';
import { PageHeader } from '../../components/layout/PageHeader';
import { AdminDashboard } from './AdminDashboard';
import { StudentDashboard } from './StudentDashboard';
import { TeacherDashboard } from './TeacherDashboard';

/** The landing screen: one dashboard per perspective, each built around that person's day. */
export function OverviewPage() {
  const { perspective } = useAuth();
  if (perspective === 'admin') return <AdminDashboard />;
  if (perspective === 'teacher') return <TeacherDashboard />;
  if (perspective === 'student') return <StudentDashboard />;
  return <PageHeader title="لوحة المتابعة" breadcrumbs={[{ label: 'لوحة المتابعة' }]} description="لا يرتبط حسابك بمدرّس أو طالب بعد. تواصل مع إدارة المعهد." />;
}
