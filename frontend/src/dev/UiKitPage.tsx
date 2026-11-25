import { useState } from 'react';
import { Check, Download, Inbox, Moon, Plus, Search, Sun, Trash2 } from 'lucide-react';
import { useTheme } from '../app/theme';
import { Button, IconButton } from '../components/ui/Button';
import { Checkbox } from '../components/ui/Checkbox';
import { DataTable, type Column } from '../components/ui/DataTable';
import { Dialog } from '../components/ui/Dialog';
import { Alert, CopperDot, EmptyState, Panel, Skeleton, Stat, StatusChip, Tag } from '../components/ui/Display';
import { FormField } from '../components/ui/FormField';
import { PasswordInput, SearchInput, TextInput } from '../components/ui/Input';
import { Select } from '../components/ui/Select';
import { Tabs } from '../components/ui/Tabs';
import { useToast } from '../components/ui/Toast';
import styles from './UiKitPage.module.css';

interface Row {
  id: string;
  number: string;
  name: string;
  status: 'active' | 'suspended';
}

// Clearly marked development fixtures (constitution §1): never used by the product screens.
const FIXTURE_ROWS: Row[] = [
  { id: '1', number: '1001', name: 'أحمد علي', status: 'active' },
  { id: '2', number: '1002', name: 'سارة خالد', status: 'active' },
  { id: '3', number: '1003', name: 'ياسر محمد', status: 'suspended' },
];

/** Development-only gallery of every shared component and state, in both themes (constitution §11.3). */
export default function UiKitPage() {
  const { theme, toggle } = useTheme();
  const toast = useToast();
  const [tab, setTab] = useState<'a' | 'b' | 'c'>('a');
  const [select, setSelect] = useState('all');
  const [search, setSearch] = useState('');
  const [checked, setChecked] = useState(true);
  const [dialog, setDialog] = useState(false);

  const columns: Column<Row>[] = [
    { key: 'number', header: 'رقم الطالب', numeric: true, cell: (row) => <bdi dir="ltr">{row.number}</bdi> },
    { key: 'name', header: 'اسم الطالب', cell: (row) => row.name },
    { key: 'status', header: 'الحالة', cell: (row) => <StatusChip tone={row.status === 'active' ? 'success' : 'warning'} label={row.status === 'active' ? 'نشط' : 'موقوف'} /> },
  ];

  return (
    <div className={styles.page}>
      <header className={styles.header}>
        <div>
          <h1 className={styles.title}>معرض المكونات</h1>
          <p className={styles.note}>صفحة تطوير فقط — بيانات تجريبية واضحة، لا تظهر في الإنتاج.</p>
        </div>
        <Button variant="secondary" icon={theme === 'dark' ? Sun : Moon} onClick={toggle}>
          {theme === 'dark' ? 'الوضع الفاتح' : 'الوضع الداكن'}
        </Button>
      </header>

      <Panel title="الأزرار" titleId="kit-buttons">
        <div className={styles.row}>
          <Button icon={Plus}>أضف طالباً</Button>
          <Button variant="secondary" icon={Download}>تصدير التقرير</Button>
          <Button variant="ghost">إلغاء</Button>
          <Button variant="danger" icon={Trash2}>حذف السجل</Button>
          <Button loading>احفظ الحضور</Button>
          <Button disabled>غير متاح</Button>
          <IconButton icon={Search} label="بحث" variant="secondary" />
          <IconButton icon={Check} label="تأكيد" />
        </div>
        <div className={styles.row}>
          <Button size="auth" fullWidth>
            تسجيل الدخول (48px)
          </Button>
        </div>
      </Panel>

      <Panel title="الحقول" titleId="kit-fields">
        <div className={styles.grid}>
          <FormField label="الاسم بالعربية" required hint="كما يظهر في الوثائق الرسمية.">
            {(control) => <TextInput {...control} placeholder="أدخل الاسم" />}
          </FormField>
          <FormField label="البريد الإلكتروني" required error="أدخل بريداً إلكترونياً صحيحاً.">
            {(control) => <TextInput {...control} dir="ltr" defaultValue="name@" />}
          </FormField>
          <FormField label="كلمة المرور">
            {(control) => <PasswordInput {...control} defaultValue="example-password" />}
          </FormField>
          <FormField label="بحث">
            {(control) => <SearchInput {...control} value={search} onValueChange={setSearch} placeholder="ابحث بالاسم" />}
          </FormField>
          <FormField label="الحالة">
            {(control) => (
              <Select
                id={control.id}
                value={select}
                onChange={setSelect}
                options={[
                  { value: 'all', label: 'جميع الحالات' },
                  { value: 'active', label: 'نشط' },
                  { value: 'suspended', label: 'موقوف' },
                ]}
              />
            )}
          </FormField>
          <FormField label="للقراءة فقط">{(control) => <TextInput {...control} readOnly value="1001" dir="ltr" />}</FormField>
          <FormField label="معطّل">{(control) => <TextInput {...control} disabled value="غير متاح" />}</FormField>
          <Checkbox label="عرض الطلاب المؤرشفين" checked={checked} onChange={(event) => setChecked(event.target.checked)} />
        </div>
      </Panel>

      <Panel title="التبويبات والشارات والعلامة النحاسية" titleId="kit-tabs">
        <div className={styles.stack}>
          <Tabs
            label="مثال"
            idPrefix="kit"
            value={tab}
            onChange={setTab}
            items={[
              { key: 'a', label: 'جميع الإشعارات' },
              { key: 'b', label: 'غير المقروءة', count: 3 },
              { key: 'c', label: 'تبويب ثالث' },
            ]}
          />
          <div className={styles.row}>
            <StatusChip tone="success" label="حاضر" />
            <StatusChip tone="warning" label="متأخر" />
            <StatusChip tone="error" label="غائب" />
            <StatusChip tone="neutral" label="معذور" />
            <Tag>جميع أفراد المدرسة</Tag>
            <span className={styles.row}>
              <CopperDot label="الحالي" /> الفصل الحالي (النقطة النحاسية 8px)
            </span>
          </div>
        </div>
      </Panel>

      <Panel title="التنبيهات" titleId="kit-alerts">
        <div className={styles.stack}>
          <Alert tone="info">معلومة: تُحفظ التغييرات عند الضغط على حفظ.</Alert>
          <Alert tone="success">حُفظت التغييرات.</Alert>
          <Alert tone="warning">الفصل الدراسي يقترب من الإغلاق.</Alert>
          <Alert tone="error">السنة الدراسية مقفلة. افتح القفل من الإعدادات ثم أعد المحاولة.</Alert>
          <div className={styles.row}>
            <Button variant="secondary" onClick={() => toast.show('success', 'حُفظت التغييرات.')}>
              إشعار نجاح
            </Button>
            <Button variant="secondary" onClick={() => toast.show('error', 'تعذّر إتمام العملية. تحقق من الاتصال وأعد المحاولة.')}>
              إشعار خطأ
            </Button>
            <Button variant="secondary" onClick={() => setDialog(true)}>
              فتح نافذة
            </Button>
          </div>
        </div>
      </Panel>

      <Panel title="الأرقام والجداول" titleId="kit-table">
        <div className={styles.stack}>
          <div className={styles.stats}>
            <Stat label="رقم حقيقي" value="96.0%" />
            <Stat label="قيمة غير متاحة" value={null} />
          </div>
          <DataTable
            caption="جدول تجريبي"
            columns={columns}
            rows={FIXTURE_ROWS}
            rowKey={(row) => row.id}
            status="ready"
            selectedKey="2"
            emptyState={null}
            footer={{ hasMore: true, loadingMore: false, loadMoreFailed: false, onLoadMore: () => undefined, countLabel: '3 سجلات معروضة' }}
          />
          <DataTable caption="جدول قيد التحميل" columns={columns} rows={[]} rowKey={(row) => row.id} status="loading" skeletonRows={2} emptyState={null} />
          <EmptyState icon={Inbox} title="لا توجد سجلات بعد" description="ستظهر هنا السجلات عند إضافتها." action={<Button icon={Plus}>أضف سجلاً</Button>} />
          <Skeleton width="40%" />
        </div>
      </Panel>

      <Dialog
        open={dialog}
        title="حذف السجل"
        description="سيُحذف سجل «أحمد علي» نهائياً."
        onClose={() => setDialog(false)}
        footer={
          <>
            <Button variant="secondary" onClick={() => setDialog(false)}>
              إلغاء
            </Button>
            <Button variant="danger" icon={Trash2} onClick={() => setDialog(false)}>
              حذف السجل
            </Button>
          </>
        }
      >
        <p>لا يمكن التراجع عن هذا الإجراء.</p>
      </Dialog>
    </div>
  );
}
