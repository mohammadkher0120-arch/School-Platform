import { Link } from 'react-router-dom';
import { FileQuestion, ShieldAlert } from 'lucide-react';
import { MESSAGES } from '../../lib/api/messages';
import { PageHeader } from '../../components/layout/PageHeader';
import { EmptyState, Panel } from '../../components/ui/Display';
import styles from './SystemPages.module.css';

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
              العودة إلى لوحة المتابعة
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
          description="تحقق من الرابط أو عد إلى لوحة المتابعة."
          action={
            <Link to="/" className={styles.link}>
              العودة إلى لوحة المتابعة
            </Link>
          }
        />
      </Panel>
    </>
  );
}
