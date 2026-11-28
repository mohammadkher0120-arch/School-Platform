import { useMemo, useState } from 'react';
import { CircleAlert, Pencil, Power, RotateCw, UserPlus, UsersRound } from 'lucide-react';
import { ROLE_OPTIONS, roleLabel, useAuth } from '../../app/auth';
import { withFieldAliases, describeLoadError } from '../../lib/api/messages';
import { usersApi } from '../../lib/api/settings';
import type { UserAccount } from '../../lib/api/types';
import { formatCount } from '../../lib/format';
import { ACTIVE_FILTER_OPTIONS, useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { useKeyset } from '../../lib/useKeyset';
import type { FieldSpec } from '../../components/forms/entityForm';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/Display';
import { SearchInput } from '../../components/ui/Input';
import { ActiveChip, ConfirmDialog, FilterBar, FilterSlot, RowMenu } from '../../components/ui/Records';
import { Select } from '../../components/ui/Select';
import page from '../../components/layout/Page.module.css';

const ROLE_FILTER = [{ value: 'all', label: 'جميع الأدوار' }, ...ROLE_OPTIONS];

const USER_FIELDS: FieldSpec[] = [
  { name: 'name', label: 'الاسم', required: true, maxLength: 255 },
  { name: 'email', label: 'البريد الإلكتروني', kind: 'email', required: true, dir: 'ltr' },
  { name: 'role', label: 'الدور', kind: 'select', required: true, options: [{ value: '', label: 'اختر الدور' }, ...ROLE_OPTIONS] },
  { name: 'password', label: 'كلمة المرور', kind: 'password', required: true, createOnly: true, hint: 'من 12 إلى 72 حرفاً.' },
  { name: 'new_password', label: 'كلمة مرور جديدة', kind: 'password', editOnly: true, hint: 'اتركها فارغة للإبقاء على الحالية. تغييرها ينهي جلسات المستخدم.' },
  { name: 'is_active', label: 'الحساب نشط', kind: 'boolean', createOnly: true },
];

/** The API's role list and password field mapped back onto the form's single role and new password. */
const USER_ALIASES = { roles: 'role', 'roles.0': 'role', password: 'new_password' } as const;

/** Turns the form payload into the API body: one role → `roles`, the new password → `password`. */
function userBody(payload: Record<string, unknown>): Record<string, unknown> {
  const { role, new_password: newPassword, ...rest } = payload;
  return { ...rest, ...(role !== undefined ? { roles: [role] } : {}), ...(newPassword !== undefined ? { password: newPassword } : {}) };
}

/** Accounts of the institute: search, add, edit, change the role and switch an account on or off. */
export function UsersTab() {
  const { user: me } = useAuth();
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [role, setRole] = useState('all');
  const [active, setActive] = useState('all');
  const [editing, setEditing] = useState<UserAccount | 'new' | null>(null);
  const [toggling, setToggling] = useState<UserAccount | null>(null);
  const list = useKeyset<UserAccount>(
    (afterId, signal) => usersApi.page({ search: query || undefined, role: role === 'all' ? undefined : role, is_active: active === 'all' ? undefined : active }, afterId, signal),
    `users-${query}-${role}-${active}`,
  );
  const record = useMemo(() => (editing && editing !== 'new' ? { ...editing, role: editing.roles[0] ?? '' } : { is_active: true }), [editing]);
  const replace = (saved: UserAccount) => list.update((items) => items.map((item) => (item.id === saved.id ? saved : item)));

  const columns: Column<UserAccount>[] = [
    {
      key: 'name',
      header: 'المستخدم',
      cell: (row) => (
        <span className={page.cellStack}>
          <span>{row.name}</span>
          <bdi dir="ltr" className={page.secondaryLine}>{row.email}</bdi>
        </span>
      ),
    },
    { key: 'role', header: 'الدور', cell: (row) => roleLabel(row.roles) },
    { key: 'status', header: 'الحالة', cell: (row) => <ActiveChip active={row.is_active} /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      hideHeader: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ${row.name}`}
          items={[
            { key: 'edit', label: 'تعديل الحساب', icon: Pencil, onSelect: () => setEditing(row) },
            ...(row.id !== me?.id ? [{ key: 'toggle', label: row.is_active ? 'إيقاف الحساب' : 'تفعيل الحساب', icon: Power, onSelect: () => setToggling(row) }] : []),
          ]}
        />
      ),
    },
  ];

  const filtered = query !== '' || role !== 'all' || active !== 'all';

  return (
    <div className={page.stack}>
      <div className={page.sectionHeader}>
        <h2 className={page.sectionTitle}>المستخدمون</h2>
        <Button icon={UserPlus} onClick={() => setEditing('new')}>
          مستخدم جديد
        </Button>
      </div>
      <FilterBar
        label="تصفية المستخدمين"
        onClear={
          filtered
            ? () => {
                clear();
                setRole('all');
                setActive('all');
              }
            : null
        }
      >
        <FilterSlot grow>
          <SearchInput value={search} onValueChange={setSearch} placeholder="ابحث بالاسم أو البريد" aria-label="ابحث بالاسم أو البريد" maxLength={100} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="الدور" value={role} options={ROLE_FILTER} onChange={setRole} />
        </FilterSlot>
        <FilterSlot>
          <Select ariaLabel="حالة الحساب" value={active} options={ACTIVE_FILTER_OPTIONS} onChange={setActive} />
        </FilterSlot>
      </FilterBar>
      <DataTable
        caption="المستخدمون"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل المستخدمين" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={UsersRound} title={filtered ? 'لا يوجد مستخدمون مطابقون.' : 'لا يوجد مستخدمون.'} />}
        footer={{
          hasMore: list.hasMore,
          loadingMore: list.loadingMore,
          loadMoreFailed: Boolean(list.loadMoreError),
          onLoadMore: list.loadMore,
          countLabel: `${formatCount(list.items.length)} معروض`,
        }}
      />
      <EntityFormDialog
        open={editing !== null}
        title={editing === 'new' ? 'مستخدم جديد' : 'تعديل الحساب'}
        description={editing === 'new' ? 'يُنشأ حساب المدرّس أو الطالب عادةً مع ملفه من شاشة المدرّسين أو الطلاب.' : undefined}
        fields={USER_FIELDS}
        record={record}
        mode={editing === 'new' ? 'create' : 'edit'}
        submitLabel={editing === 'new' ? 'أنشئ الحساب' : 'احفظ التغييرات'}
        successMessage={editing === 'new' ? 'أُنشئ الحساب.' : 'حُفظ الحساب.'}
        send={async (payload) => {
          try {
            return editing && editing !== 'new' ? await usersApi.update(editing.id, userBody(payload)) : await usersApi.create(userBody(payload));
          } catch (error) {
            throw withFieldAliases(error, USER_ALIASES);
          }
        }}
        onSaved={(saved) => {
          if (editing === 'new') list.reload();
          else replace(saved);
          setEditing(null);
        }}
        onClose={() => setEditing(null)}
      />
      <ConfirmDialog
        open={toggling !== null}
        title={toggling?.is_active ? 'إيقاف الحساب' : 'تفعيل الحساب'}
        description={<p>{toggling?.is_active ? `لن يتمكن «${toggling.name}» من الدخول، وتنتهي جلساته الحالية.` : `سيتمكن «${toggling?.name ?? ''}» من الدخول مجدداً.`}</p>}
        confirmLabel={toggling?.is_active ? 'أوقف الحساب' : 'فعّل الحساب'}
        tone={toggling?.is_active ? 'danger' : 'primary'}
        successMessage={toggling?.is_active ? 'أُوقف الحساب.' : 'فُعّل الحساب.'}
        onConfirm={async () => {
          if (toggling) replace(await usersApi.update(toggling.id, { is_active: !toggling.is_active }));
        }}
        onDone={() => setToggling(null)}
        onClose={() => setToggling(null)}
      />
    </div>
  );
}
