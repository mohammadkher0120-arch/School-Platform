import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Button } from './Button';
import { DataTable, type Column } from './DataTable';
import { CopperDot, EmptyState, StatusChip } from './Display';
import { Inbox } from 'lucide-react';

describe('Button', () => {
  it('defaults to type=button and runs the click handler', async () => {
    const onClick = vi.fn();
    render(<Button onClick={onClick}>احفظ الحضور</Button>);
    const button = screen.getByRole('button', { name: 'احفظ الحضور' });
    expect(button).toHaveAttribute('type', 'button');
    await userEvent.click(button);
    expect(onClick).toHaveBeenCalledTimes(1);
  });

  it('keeps the label, sets aria-busy and blocks duplicate clicks while loading', async () => {
    const onClick = vi.fn();
    render(
      <Button loading onClick={onClick}>
        احفظ الحضور
      </Button>,
    );
    const button = screen.getByRole('button', { name: 'احفظ الحضور' });
    expect(button).toHaveAttribute('aria-busy', 'true');
    await userEvent.click(button);
    expect(onClick).not.toHaveBeenCalled();
  });

  it('is not clickable when disabled', async () => {
    const onClick = vi.fn();
    render(
      <Button disabled onClick={onClick}>
        حذف
      </Button>,
    );
    await userEvent.click(screen.getByRole('button', { name: 'حذف' }));
    expect(onClick).not.toHaveBeenCalled();
  });
});

describe('Display', () => {
  it('status chips always carry a word, not only a colour', () => {
    render(<StatusChip tone="error" label="غائب" />);
    expect(screen.getByText('غائب')).toBeInTheDocument();
  });

  it('the copper dot has an accessible label', () => {
    render(<CopperDot label="الحالي" />);
    expect(screen.getByRole('img', { name: 'الحالي' })).toBeInTheDocument();
  });
});

interface Row {
  id: string;
  name: string;
}

const columns: Column<Row>[] = [{ key: 'name', header: 'الاسم', cell: (row) => row.name }];

describe('DataTable', () => {
  it('renders a semantic table with column headers', () => {
    render(<DataTable caption="الطلاب" columns={columns} rows={[{ id: '1', name: 'أحمد' }]} rowKey={(row) => row.id} status="ready" emptyState={null} />);
    expect(screen.getByRole('table', { name: 'الطلاب' })).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'الاسم' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'أحمد' })).toBeInTheDocument();
  });

  it('shows the empty state only when ready with no rows', () => {
    const empty = <EmptyState icon={Inbox} title="لا يوجد طلاب بعد" />;
    const { rerender } = render(<DataTable caption="الطلاب" columns={columns} rows={[]} rowKey={(row) => row.id} status="loading" emptyState={empty} />);
    expect(screen.queryByText('لا يوجد طلاب بعد')).not.toBeInTheDocument();
    rerender(<DataTable caption="الطلاب" columns={columns} rows={[]} rowKey={(row) => row.id} status="ready" emptyState={empty} />);
    expect(screen.getByText('لا يوجد طلاب بعد')).toBeInTheDocument();
  });

  it('offers «تحميل المزيد» only while a cursor exists and keeps rows when a page fails', async () => {
    const onLoadMore = vi.fn();
    const rows = [{ id: '1', name: 'أحمد' }];
    const { rerender } = render(
      <DataTable caption="الطلاب" columns={columns} rows={rows} rowKey={(row) => row.id} status="ready" emptyState={null} footer={{ hasMore: true, loadingMore: false, loadMoreFailed: false, onLoadMore }} />,
    );
    await userEvent.click(screen.getByRole('button', { name: 'تحميل المزيد' }));
    expect(onLoadMore).toHaveBeenCalled();

    rerender(<DataTable caption="الطلاب" columns={columns} rows={rows} rowKey={(row) => row.id} status="ready" emptyState={null} footer={{ hasMore: true, loadingMore: false, loadMoreFailed: true, onLoadMore }} />);
    expect(screen.getByRole('alert')).toHaveTextContent('تعذّر تحميل المزيد');
    expect(screen.getByRole('cell', { name: 'أحمد' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'إعادة المحاولة' })).toBeInTheDocument();

    rerender(<DataTable caption="الطلاب" columns={columns} rows={rows} rowKey={(row) => row.id} status="ready" emptyState={null} footer={{ hasMore: false, loadingMore: false, loadMoreFailed: false, onLoadMore }} />);
    expect(screen.queryByRole('button', { name: 'تحميل المزيد' })).not.toBeInTheDocument();
  });
});
