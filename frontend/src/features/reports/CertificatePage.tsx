import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { Award, CircleAlert, Printer, RotateCw } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { describeLoadError } from '../../lib/api/messages';
import { reportsApi } from '../../lib/api/reports';
import { countOf, NOUNS } from '../../lib/arabicCount';
import { useResource } from '../../lib/useKeyset';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import { percent } from './TranscriptView';
import styles from './Reports.module.css';

/** Screen: the completion certificate of one enrollment, ready to print or save as PDF. */
export function CertificatePage() {
  const enrollmentId = Number(useParams().enrollmentId);
  const { profile } = useShellData();
  const certificate = useResource((signal) => reportsApi.certificate(enrollmentId, signal), `certificate-${enrollmentId}`);
  const data = certificate.data;
  const [logoFailed, setLogoFailed] = useState(false);

  return (
    <>
      <PageHeader
        title="شهادة إتمام"
        hideInPrint
        breadcrumbs={[{ label: 'شهادة إتمام' }]}
        actions={data ? <Button icon={Printer} onClick={() => window.print()}>اطبع أو احفظ PDF</Button> : undefined}
      />
      {certificate.status === 'error' ? (
        <Panel>
          <EmptyState tone="error" icon={CircleAlert} title="تعذّر عرض الشهادة" description={describeLoadError(certificate.error)} action={<Button variant="secondary" icon={RotateCw} onClick={certificate.reload}>إعادة المحاولة</Button>} />
        </Panel>
      ) : !data ? (
        <Panel>
          <div className={page.stack} aria-hidden="true">
            <Skeleton width="50%" height={28} />
            <Skeleton width="80%" />
          </div>
        </Panel>
      ) : (
        <article className={styles.certificate} aria-label="شهادة إتمام">
          {profile?.logo_url && !logoFailed ? <img src={profile.logo_url} alt="" className={styles.logo} onError={() => setLogoFailed(true)} /> : <Award size={64} strokeWidth={1.25} aria-hidden="true" />}
          <p className={styles.institute}>{profile?.name}</p>
          <h2 className={styles.heading}>شهادة إتمام دورة</h2>
          <p className={styles.statement}>يشهد المعهد بإتمام</p>
          <p className={styles.name}>{data.student.full_name}</p>
          <p className={styles.statement}>
            دورة «{data.course.name}»{data.course.duration_hours ? ` (${countOf(data.course.duration_hours, NOUNS.hour)})` : ''} بنجاح، ضمن مجموعة «{data.group.name}» بإشراف {data.teacher_name}.
          </p>
          <ul className={styles.facts}>
            <li>
              <span className={styles.factLabel}>من</span>
              <bdi dir="ltr">{data.started_on}</bdi>
            </li>
            <li>
              <span className={styles.factLabel}>إلى</span>
              <bdi dir="ltr">{data.completed_on}</bdi>
            </li>
            <li>
              <span className={styles.factLabel}>النسبة</span>
              <bdi dir="ltr">{percent(data.percentage)}</bdi>
            </li>
            <li>
              <span className={styles.factLabel}>الحضور</span>
              <bdi dir="ltr">{percent(data.attendance.rate)}</bdi>
            </li>
          </ul>
          <div className={styles.signatures}>
            <span className={styles.signature}>توقيع الأستاذ</span>
            <span className={styles.signature}>توقيع الإدارة</span>
          </div>
          <p className={styles.number}>
            رقم الشهادة <bdi dir="ltr">{data.certificate_number}</bdi> · رقم الطالب <bdi dir="ltr">{data.student.student_number}</bdi>
          </p>
        </article>
      )}
    </>
  );
}

