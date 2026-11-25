import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowRight, CircleAlert, Pencil, RotateCw, UserPlus, UserRound, UsersRound } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { api, type Page } from '../../lib/api/client';
import { describeLoadError } from '../../lib/api/messages';
import type { StudentDetail } from '../../lib/api/types';
import { useResource } from '../../lib/useKeyset';
import { EntityFormDialog } from '../../components/forms/EntityFormDialog';
import { PageHeader } from '../../components/layout/PageHeader';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState, Panel, Skeleton } from '../../components/ui/Display';
import { ActiveChip, DetailList, MetaSeparator, ProfileHeader, RowMenu } from '../../components/ui/Records';
import { Tabs } from '../../components/ui/Tabs';
import { fetchStudent } from '../students/api';
import { GUARDIAN_FIELDS, guardiansApi, LINK_FIELDS, RELATIONSHIPS, type GuardianStudentLink } from './guardians';
import { LinkedAccountPanel } from './LinkedAccountPanel';
import { LinkStudentDialog } from './LinkStudentDialog';
import styles from './People.module.css';

type TabKey = 'personal' | 'students' | 'account';

interface LinkRow {
  link: GuardianStudentLink;
  student: StudentDetail | null;
}

const yesNo = (value: boolean) => (value ? 'نعم' : 'لا');

/** Screen 15 (profile) — guardian data, linked students and the portal account. */
export function GuardianProfilePage() {
  const { guardianId = '' } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canManage = can('academic.guardians.manage');
  const [tab, setTab] = useState<TabKey>('personal');
  const [dialog, setDialog] = useState<{ kind: 'edit' } | { kind: 'link' } | { kind: 'editLink'; row: LinkRow } | null>(null);
  const guardian = useResource((signal) => guardiansApi.show(guardianId, signal), `guardian-${guardianId}`);
  const data = guardian.data;

  const links = useResource(async (signal): Promise<LinkRow[]> => {
    const rows: GuardianStudentLink[] = [];
    let after: string | null = null;
    do {
      const page: Page<GuardianStudentLink> = await api.get<Page<GuardianStudentLink>>(`/api/academic/guardians/${encodeURIComponent(guardianId)}/students`, { after_id: after ?? undefined }, signal);
      rows.push(...page.data);
      after = page.meta.next_after_id;
    } while (after);
    const canStudents = can('academic.students.view');
    return Promise.all(rows.map(async (link) => ({ link, student: canStudents ? await fetchStudent(link.student_id, signal).catch(() => null) : null })));
  }, `guardian-links-${guardianId}`);

  const columns: Column<LinkRow>[] = [
    { key: 'number', header: 'رقم الطالب', numeric: true, hideOnMobile: true, cell: (row) => (row.student ? <bdi dir="ltr">{row.student.student_number}</bdi> : '—') },
    {
      key: 'name',
      header: 'اسم الطالب',
      cell: (row) =>
        row.student ? (
          <Link to={`/students/${row.student.id}`} className={styles.link}>
            {row.student.name_ar}
          </Link>
        ) : (
          'غير متاح'
        ),
    },
    { key: 'relation', header: 'صلة القرابة', cell: (row) => RELATIONSHIPS[row.link.relationship_type] ?? 'غير معروف' },
    { key: 'primary', header: 'ولي الأمر الأساسي', cell: (row) => yesNo(row.link.is_primary_contact) },
    { key: 'emergency', header: 'جهة اتصال للطوارئ', hideOnMobile: true, cell: (row) => yesNo(row.link.is_emergency_contact) },
    { key: 'custody', header: 'الحضانة', hideOnMobile: true, cell: (row) => yesNo(row.link.has_custody) },
    { key: 'pickup', header: 'صلاحية الاستلام', hideOnMobile: true, cell: (row) => yesNo(row.link.can_pickup) },
    { key: 'active', header: 'حالة الربط', cell: (row) => <ActiveChip active={row.link.is_active} activeLabel="فعّال" inactiveLabel="غير فعّال" /> },
    {
      key: 'actions',
      header: 'الإجراءات',
      action: true,
      cell: (row) => (
        <RowMenu
          label={`إجراءات ربط ${row.student?.name_ar ?? 'الطالب'}`}
          items={canManage ? [{ key: 'edit', label: 'تعديل الربط', icon: Pencil, onSelect: () => setDialog({ kind: 'editLink', row }) }] : []}
        />
      ),
    },
  ];

  return (
    <>
      <PageHeader
        title="الملف الشخصي لولي الأمر"
        description="استعرض بيانات ولي الأمر والطلاب المرتبطين به وحساب البوابة."
        breadcrumbs={[{ label: 'الطلاب', to: '/students' }, { label: 'أولياء الأمور', to: '/guardians' }, { label: 'الملف الشخصي' }]}
        actions={
          <>
            <Button variant="secondary" icon={ArrowRight} onClick={() => navigate('/guardians')}>
              العودة إلى أولياء الأمور
            </Button>
            {canManage && data ? (
              <Button icon={Pencil} onClick={() => setDialog({ kind: 'edit' })}>
                عدّل البيانات
              </Button>
            ) : null}
          </>
        }
      />
      {guardian.status === 'error' ? (
        <Panel>
          <EmptyState
            tone="error"
            icon={CircleAlert}
            title="تعذّر تحميل ملف ولي الأمر"
            description={describeLoadError(guardian.error)}
            action={<Button variant="secondary" icon={RotateCw} onClick={guardian.reload}>إعادة المحاولة</Button>}
          />
        </Panel>
      ) : (
        <>
          <Panel>
            {data ? (
              <ProfileHeader
                icon={UserRound}
                name={data.name_ar}
                meta={
                  <>
                    {data.primary_phone ? <bdi dir="ltr">{data.primary_phone}</bdi> : null}
                    {data.primary_phone && data.email ? <MetaSeparator /> : null}
                    {data.email ? <bdi dir="ltr">{data.email}</bdi> : null}
                    {data.primary_phone || data.email ? <MetaSeparator /> : null}
                    <ActiveChip active={data.user_id !== null} activeLabel="حساب مرتبط" inactiveLabel="بلا حساب" />
                    {!data.is_active ? <ActiveChip active={false} /> : null}
                  </>
                }
              />
            ) : (
              <Skeleton width="40%" height={24} />
            )}
          </Panel>
          {data ? (
            <Panel>
              <div className={styles.tabsStack}>
                <Tabs
                  label="أقسام ملف ولي الأمر"
                  idPrefix="guardian"
                  value={tab}
                  onChange={setTab}
                  items={[
                    { key: 'personal', label: 'البيانات الشخصية' },
                    { key: 'students', label: 'الطلاب المرتبطون' },
                    { key: 'account', label: 'حساب البوابة' },
                  ]}
                />
                <div id="guardian-panel" role="tabpanel" aria-labelledby={`guardian-tab-${tab}`}>
                  {tab === 'personal' ? (
                    <section aria-labelledby="guardian-basic" className={styles.section}>
                      <h3 id="guardian-basic" className={styles.sectionTitle}>
                        البيانات الأساسية
                      </h3>
                      <DetailList
                        items={[
                          { label: 'اسم ولي الأمر', value: data.name_ar },
                          { label: 'الاسم بالإنجليزية', value: data.name_en ? <bdi dir="ltr">{data.name_en}</bdi> : null },
                          { label: 'رقم الهاتف', value: data.primary_phone ? <bdi dir="ltr">{data.primary_phone}</bdi> : null },
                          { label: 'رقم هاتف إضافي', value: data.secondary_phone ? <bdi dir="ltr">{data.secondary_phone}</bdi> : null },
                          { label: 'البريد الإلكتروني', value: data.email ? <bdi dir="ltr">{data.email}</bdi> : null },
                          { label: 'المهنة', value: data.occupation },
                          { label: 'العنوان', value: data.address },
                          { label: 'الرقم الوطني', value: data.national_id ? <bdi dir="ltr">{data.national_id}</bdi> : null },
                          { label: 'الحالة', value: <ActiveChip active={data.is_active} /> },
                        ]}
                      />
                    </section>
                  ) : null}
                  {tab === 'students' ? (
                    <section aria-labelledby="guardian-students" className={styles.section}>
                      <div className={styles.sectionHeader}>
                        <h3 id="guardian-students" className={styles.sectionTitle}>
                          الطلاب المرتبطون بولي الأمر
                        </h3>
                        {canManage && data.is_active ? (
                          <Button icon={UserPlus} onClick={() => setDialog({ kind: 'link' })}>
                            اربط طالباً
                          </Button>
                        ) : null}
                      </div>
                      <DataTable
                        caption="الطلاب المرتبطون بولي الأمر"
                        columns={columns}
                        rows={links.data ?? []}
                        rowKey={(row) => row.link.id}
                        status={links.status}
                        skeletonRows={2}
                        errorState={
                          <EmptyState
                            tone="error"
                            icon={CircleAlert}
                            title="تعذّر تحميل الطلاب المرتبطين"
                            description={describeLoadError(links.error)}
                            action={<Button variant="secondary" icon={RotateCw} onClick={links.reload}>إعادة المحاولة</Button>}
                          />
                        }
                        emptyState={<EmptyState icon={UsersRound} title="لا يوجد طلاب مرتبطون بولي الأمر هذا." />}
                      />
                    </section>
                  ) : null}
                  {tab === 'account' ? (
                    <LinkedAccountPanel
                      title="حساب البوابة"
                      description="الحساب المرتبط بسجل ولي الأمر يستقبل الإشعارات والإعلانات في المنصة."
                      userId={data.user_id}
                      canManage={canManage}
                      owner="ولي الأمر"
                      link={(userId) => guardiansApi.linkUser(data.id, userId)}
                      unlink={() => guardiansApi.unlinkUser(data.id)}
                      onChanged={guardian.reload}
                      note="يرتبط الحساب بسجل ولي الأمر لأغراض الوصول فقط، ولا تُعرض بيانات تسجيل الدخول (مثل كلمة المرور)."
                    />
                  ) : null}
                </div>
              </div>
            </Panel>
          ) : null}
        </>
      )}

      <EntityFormDialog
        open={dialog?.kind === 'edit'}
        title="تعديل بيانات ولي الأمر"
        fields={GUARDIAN_FIELDS}
        record={data as unknown as Record<string, unknown> | null}
        mode="edit"
        submitLabel="احفظ التغييرات"
        successMessage="حُفظت بيانات ولي الأمر."
        send={(payload) => guardiansApi.update(guardianId, payload)}
        onSaved={() => {
          setDialog(null);
          guardian.reload();
        }}
        onClose={() => setDialog(null)}
      />
      <LinkStudentDialog
        open={dialog?.kind === 'link'}
        guardianId={guardianId}
        onClose={() => setDialog(null)}
        onSaved={() => {
          setDialog(null);
          links.reload();
        }}
      />
      <EntityFormDialog
        open={dialog?.kind === 'editLink'}
        title="تعديل الربط"
        description={dialog?.kind === 'editLink' ? `ربط ولي الأمر بالطالب ${dialog.row.student?.name_ar ?? ''}` : undefined}
        fields={LINK_FIELDS}
        record={dialog?.kind === 'editLink' ? (dialog.row.link as unknown as Record<string, unknown>) : null}
        mode="edit"
        submitLabel="احفظ التغييرات"
        successMessage="حُفظ الربط."
        send={(payload) => (dialog?.kind === 'editLink' ? guardiansApi.updateLink(guardianId, dialog.row.link.student_id, payload) : Promise.reject(new Error('no link')))}
        onSaved={() => {
          setDialog(null);
          links.reload();
        }}
        onClose={() => setDialog(null)}
      />
    </>
  );
}
