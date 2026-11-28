import { useState } from 'react';
import { CircleAlert, RotateCw, ScrollText } from 'lucide-react';
import { useShellData } from '../../app/shell-data';
import { financeApi } from '../../lib/api/finance';
import { describeLoadError } from '../../lib/api/messages';
import type { AccountSummary, LedgerEntry } from '../../lib/api/types';
import { formatDate, formatMoney } from '../../lib/format';
import { LEDGER_ENTRY } from '../../lib/labels';
import { useKeyset } from '../../lib/useKeyset';
import { Button } from '../../components/ui/Button';
import { DataTable, type Column } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import { MoneyBand } from './MoneyBand';
import { describeBalance } from './money';

/** «INV-2026-000021» out of the ledger's English description, so the line reads in Arabic. */
const DOCUMENT_NUMBER = /[A-Z]{2,4}-\d{4}-\d+/;

/** The state of a student's account in one sentence: settled, owing, or in credit. */
function accountState(balance: string): string {
  const value = Number(balance);
  if (value > 0) return 'يُسدَّد المبلغ المستحق لدى إدارة المعهد، وتظهر كل دفعة هنا فور تسجيلها.';
  if (value < 0) return 'لك رصيد دائن لدى المعهد يُخصم من فواتيرك القادمة.';
  return 'الحساب مسدّد بالكامل. لا مبالغ مستحقة.';
}

export function SummaryStats({ summary }: { summary: AccountSummary | null }) {
  const { currency } = useShellData();
  const money = (value: string) => <bdi dir="ltr">{formatMoney(value, currency)}</bdi>;
  const balance = summary ? describeBalance(summary.balance) : null;
  const invoiced = summary ? Number(summary.invoiced) : 0;
  const settled = summary ? Number(summary.paid) - Number(summary.refunded) : 0;
  return (
    <MoneyBand
      lead={{ label: balance?.label ?? 'الرصيد المستحق', value: summary && balance ? money(balance.amount) : undefined }}
      note={summary ? accountState(summary.balance) : undefined}
      bar={summary && invoiced > 0 ? { ratio: settled / invoiced, label: `سُدّد ${Math.round(Math.min(1, Math.max(0, settled / invoiced)) * 100)}% من إجمالي الفواتير` } : null}
      figures={[
        { key: 'invoiced', label: 'إجمالي الفواتير', value: summary ? money(summary.invoiced) : undefined },
        { key: 'paid', label: 'المدفوع', value: summary ? money(summary.paid) : undefined },
        { key: 'refunded', label: 'المسترد', value: summary ? money(summary.refunded) : undefined },
        { key: 'credit', label: 'رصيد دائن غير موزّع', value: summary ? money(summary.unallocated_credit) : undefined },
      ]}
    />
  );
}

/** The student's ledger, oldest first, with the balance after each entry and the account summary. */
export function StatementPanel({ studentId }: { studentId: number }) {
  const { currency } = useShellData();
  const [summary, setSummary] = useState<AccountSummary | null>(null);
  const list = useKeyset<LedgerEntry>(async (afterId, signal) => {
    const result = await financeApi.statement(studentId, afterId, signal);
    if (afterId === null) setSummary(result.meta.summary);
    return result;
  }, `statement-${studentId}`);

  const columns: Column<LedgerEntry>[] = [
    { key: 'date', header: 'التاريخ', numeric: true, cell: (row) => formatDate(row.created_at) },
    {
      key: 'entry',
      header: 'الحركة',
      cell: (row) => {
        const number = DOCUMENT_NUMBER.exec(row.description)?.[0];
        return (
          <span>
            {LEDGER_ENTRY[row.entry_type]} {number ? <bdi dir="ltr">{number}</bdi> : null}
          </span>
        );
      },
    },
    { key: 'debit', header: 'مدين', numeric: true, cell: (row) => (row.direction === 'debit' ? formatMoney(row.amount, currency) : '—') },
    { key: 'credit', header: 'دائن', numeric: true, cell: (row) => (row.direction === 'credit' ? formatMoney(row.amount, currency) : '—') },
    { key: 'balance', header: 'الرصيد', numeric: true, cell: (row) => formatMoney(row.running_balance, currency) },
  ];

  return (
    <div className={page.stack}>
      {list.status !== 'error' ? <SummaryStats summary={summary} /> : null}
      <DataTable
        caption="كشف الحساب"
        columns={columns}
        rows={list.items}
        rowKey={(row) => String(row.id)}
        status={list.status}
        skeletonRows={4}
        errorState={<EmptyState tone="error" icon={CircleAlert} title="تعذّر تحميل كشف الحساب" description={describeLoadError(list.error)} action={<Button variant="secondary" icon={RotateCw} onClick={list.reload}>إعادة المحاولة</Button>} />}
        emptyState={<EmptyState icon={ScrollText} title="لا توجد حركات مالية بعد." />}
        footer={{ hasMore: list.hasMore, loadingMore: list.loadingMore, loadMoreFailed: Boolean(list.loadMoreError), onLoadMore: list.loadMore }}
      />
    </div>
  );
}
