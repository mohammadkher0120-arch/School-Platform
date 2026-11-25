import { useState } from 'react';
import { CircleAlert, Link2, Link2Off, RotateCw, UserRoundX } from 'lucide-react';
import { roleLabel, useAuth } from '../../app/auth';
import { api, type Envelope } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import { useCatalog } from '../../lib/useCatalog';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { Button } from '../../components/ui/Button';
import { Alert, EmptyState, Skeleton } from '../../components/ui/Display';
import { ActiveChip, ConfirmDialog, DetailList } from '../../components/ui/Records';
import styles from './People.module.css';

export interface UserAccount {
  id: string;
  name: string;
  email: string;
  is_active: boolean;
  roles: string[];
}

interface LinkedAccountPanelProps {
  title: string;
  description: string;
  /** The profile's `user_id`, or null. */
  userId: string | null;
  canManage: boolean;
  /** Owner noun for messages: «المعلم», «ولي الأمر». */
  owner: string;
  link: (userId: string) => Promise<unknown>;
  unlink: () => Promise<unknown>;
  onChanged: () => void;
  note: string;
}

/**
 * The user account linked to a teacher or guardian profile. Account details need `admin.users.view`; without it the
 * panel shows only whether an account is linked, never invented details.
 */
export function LinkedAccountPanel({ title, description, userId, canManage, owner, link, unlink, onChanged, note }: LinkedAccountPanelProps) {
  const { can } = useAuth();
  const canReadUsers = can('admin.users.view');
  const [dialog, setDialog] = useState<'link' | 'unlink' | null>(null);
  const account = useResource(
    (signal) =>
      userId && canReadUsers
        ? api.get<Envelope<UserAccount>>(`/api/admin/users/${encodeURIComponent(userId)}`, undefined, signal).then((r) => r.data)
        : Promise.resolve(null),
    `user-${userId ?? 'none'}-${canReadUsers}`,
  );
  const users = useCatalog<UserAccount>('/api/admin/users', dialog === 'link' && canReadUsers);

  const linked = userId !== null;
  const userOptions = [
    { value: '', label: users.status === 'loading' ? 'جارٍ تحميل الحسابات…' : 'اختر حساباً' },
    ...users.items.filter((user) => user.is_active).map((user) => ({ value: user.id, label: `${user.name} — ${user.email}` })),
  ];

  return (
    <section aria-labelledby="account-title" className={styles.section}>
      <div className={styles.sectionHeader}>
        <div>
          <h3 id="account-title" className={styles.sectionTitle}>
            {title}
          </h3>
          <p className={styles.muted}>{description}</p>
        </div>
        {canManage && canReadUsers ? (
          linked ? (
            <Button variant="secondary" icon={Link2Off} onClick={() => setDialog('unlink')}>
              إلغاء ربط الحساب
            </Button>
          ) : (
            <Button icon={Link2} onClick={() => setDialog('link')}>
              اربط حساباً
            </Button>
          )
        ) : null}
      </div>

      {!linked ? (
        <EmptyState icon={UserRoundX} title={`لا يوجد حساب مستخدم مرتبط بـ${owner}.`} />
      ) : !canReadUsers ? (
        <DetailList items={[{ label: 'حالة الربط', value: <ActiveChip active activeLabel="مرتبط" /> }]} columns={1} />
      ) : account.status === 'error' ? (
        <EmptyState
          tone="error"
          icon={CircleAlert}
          title="تعذّر تحميل الحساب المرتبط"
          description={describeLoadError(account.error)}
          action={<Button variant="secondary" icon={RotateCw} onClick={account.reload}>إعادة المحاولة</Button>}
        />
      ) : !account.data ? (
        <Skeleton width="50%" />
      ) : (
        <DetailList
          columns={1}
          items={[
            { label: 'حالة الربط', value: <ActiveChip active activeLabel="مرتبط" /> },
            { label: 'اسم المستخدم', value: account.data.name },
            { label: 'البريد الإلكتروني', value: <bdi dir="ltr">{account.data.email}</bdi> },
            { label: 'حالة الحساب', value: <ActiveChip active={account.data.is_active} inactiveLabel="موقوف" /> },
            { label: 'الأدوار المرتبطة بالحساب', value: account.data.roles.length ? account.data.roles.map((role) => roleLabel([role])).join('، ') : null },
          ]}
        />
      )}
      <Alert tone="info">{note}</Alert>

      <EntityFormDialog
        open={dialog === 'link'}
        title="اربط حساب مستخدم"
        description={`يحصل الحساب المختار على وصول ${owner} في المنصة.`}
        fields={[{ name: 'user_id', label: 'حساب المستخدم', kind: 'select', required: true, as: 'decimal', options: userOptions, wide: true }]}
        record={null}
        mode="create"
        columns={1}
        size="standard"
        submitLabel="اربط الحساب"
        successMessage="رُبط الحساب."
        send={(payload) => link(String(payload.user_id))}
        onSaved={() => {
          setDialog(null);
          onChanged();
        }}
        onClose={() => setDialog(null)}
      />

      <ConfirmDialog
        open={dialog === 'unlink'}
        title="إلغاء ربط الحساب"
        description={<p>سيفقد الحساب «{account.data?.name ?? ''}» وصول {owner} المرتبط بهذا الملف. لا يُحذف الحساب نفسه.</p>}
        confirmLabel="ألغِ الربط"
        tone="danger"
        successMessage="أُلغي ربط الحساب."
        onConfirm={unlink}
        onDone={() => {
          setDialog(null);
          onChanged();
        }}
        onClose={() => setDialog(null)}
      />
    </section>
  );
}
