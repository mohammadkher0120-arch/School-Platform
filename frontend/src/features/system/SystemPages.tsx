import { Link } from 'react-router-dom';
import { Construction, FileQuestion, ShieldAlert } from 'lucide-react';
import { MESSAGES } from '../../lib/api/messages';
import { PageHeader } from '../../components/layout/PageHeader';
import { EmptyState, Panel } from '../../components/ui/Display';
import styles from './SystemPages.module.css';

/** A permitted module whose screens are not built yet: says so plainly, shows no fake data. */
export function PendingModulePage({ title }: { title: string }) {
  return (
    <>
      <PageHeader title={title} breadcrumbs={[{ label: title }]} />
      <Panel>
        <EmptyState icon={Construction} title="لم تُبنَ واجهة هذه الوحدة بعد." description="البيانات موجودة في النظام، وستتوفر شاشاتها في مرحلة لاحقة من تطوير الواجهة." />
      </Panel>
    </>
  );
}

export function Forbidden() {
  return (
    <>
      <PageHeader title="لا تملك صلاحية الوصول" breadcrumbs={[{ label: 'صلاحية غير متاحة' }]} />
      <Panel>
        <EmptyState
          icon={ShieldAlert}
          title={MESSAGES.forbidden}
          action={
            <Link to="/" className={styles.link}>
              العودة إلى نظرة عامة
            </Link>
          }
        />
      </Panel>
    </>
  );
}

export function NotFoundPage() {
  return (
    <>
      <PageHeader title="الصفحة غير موجودة" breadcrumbs={[{ label: 'صفحة غير موجودة' }]} />
      <Panel>
        <EmptyState
          icon={FileQuestion}
          title="لم نجد هذه الصفحة."
          description="تحقق من الرابط أو عد إلى نظرة عامة."
          action={
            <Link to="/" className={styles.link}>
              العودة إلى نظرة عامة
            </Link>
          }
        />
      </Panel>
    </>
  );
}
