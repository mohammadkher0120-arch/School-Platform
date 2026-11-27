import { useParams } from 'react-router-dom';
import { useAuth } from '../../app/auth';
import { PageHeader } from '../../components/layout/PageHeader';
import { Panel, EmptyState } from '../../components/ui/Display';
import { ScrollText } from 'lucide-react';
import { TranscriptView } from './TranscriptView';

/** Screen (student): their own transcript. */
export function MyTranscriptPage() {
  const { user } = useAuth();
  return (
    <>
      <PageHeader title="كشف الدرجات" hideInPrint description="نتائجك المنشورة وحضورك في كل دوراتك." breadcrumbs={[{ label: 'كشف الدرجات' }]} />
      {user?.student_id ? (
        <TranscriptView studentId={user.student_id} certificatePath={(id) => `/certificates/${id}`} />
      ) : (
        <Panel>
          <EmptyState icon={ScrollText} title="لا يوجد ملف طالب مرتبط بحسابك." />
        </Panel>
      )}
    </>
  );
}

/** Screen (administrator, teacher): a student's transcript, from their profile. */
export function StudentTranscriptPage() {
  const studentId = Number(useParams().studentId);
  const { perspective } = useAuth();
  return (
    <>
      <PageHeader
        title="كشف الدرجات"
        hideInPrint
        breadcrumbs={[{ label: perspective === 'teacher' ? 'طلابي' : 'الطلاب', to: '/students' }, { label: 'ملف الطالب', to: `/students/${studentId}` }, { label: 'كشف الدرجات' }]}
      />
      <TranscriptView studentId={studentId} certificatePath={(id) => `/certificates/${id}`} />
    </>
  );
}
