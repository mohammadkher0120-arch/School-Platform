import type { ReactNode } from 'react';
import { RotateCw } from 'lucide-react';
import { cx } from '../../lib/cx';
import { Button } from './Button';
import { Skeleton } from './Display';
import styles from './DataTable.module.css';

export interface Column<T> {
  key: string;
  header: string;
  cell: (row: T) => ReactNode;
  /** Numbers, dates and ids: tabular and LTR-isolated by the cell renderer. */
  numeric?: boolean;
  /** Row action column «…» on the inline end (left in RTL), 64px. */
  action?: boolean;
  width?: string;
  /** Hide the visible header text (the action column); the accessible name stays. */
  hideHeader?: boolean;
  /** Hidden below 768px when the compact record list folds this value into another cell. */
  hideOnMobile?: boolean;
}

interface DataTableProps<T> {
  caption: string;
  columns: Column<T>[];
  rows: T[];
  rowKey: (row: T) => string;
  status: 'loading' | 'ready' | 'error';
  /** Replaces the body when the first page failed. */
  errorState?: ReactNode;
  /** Shown when there are no rows at all. */
  emptyState: ReactNode;
  selectedKey?: string | null;
  skeletonRows?: number;
  footer?: {
    hasMore: boolean;
    loadingMore: boolean;
    loadMoreFailed: boolean;
    onLoadMore: () => void;
    /** Accurate label of what is visible, e.g. «12 سجلاً معروضاً». */
    countLabel?: string;
  };
}

/** The one table foundation (constitution §5). Keyset paging appends; a failed page keeps the loaded rows. */
export function DataTable<T>({ caption, columns, rows, rowKey, status, errorState, emptyState, selectedKey, skeletonRows = 8, footer }: DataTableProps<T>) {
  if (status === 'error' && errorState) return <>{errorState}</>;
  if (status === 'ready' && rows.length === 0) return <>{emptyState}</>;

  const loading = status === 'loading';

  return (
    <div className={styles.wrap}>
      <div className={styles.scroller} tabIndex={0} role="region" aria-label={caption}>
        <table className={styles.table} aria-busy={loading || undefined}>
          <caption className="visually-hidden">{caption}</caption>
          <thead>
            <tr>
              {columns.map((column) => (
                <th
                  key={column.key}
                  scope="col"
                  className={cx(column.numeric && styles.numeric, column.action && styles.actionCell, column.hideOnMobile && styles.hideOnMobile)}
                  style={column.width ? { inlineSize: column.width } : undefined}
                >
                  {column.hideHeader ? <span className="visually-hidden">{column.header}</span> : column.header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {loading
              ? Array.from({ length: skeletonRows }, (_, index) => (
                  <tr key={`skeleton-${index}`} aria-hidden="true">
                    {columns.map((column) => (
                      <td key={column.key} className={cx(column.action && styles.actionCell, column.hideOnMobile && styles.hideOnMobile)}>
                        <Skeleton width={column.action ? 24 : column.numeric ? 64 : `${55 + ((index * 17) % 35)}%`} />
                      </td>
                    ))}
                  </tr>
                ))
              : rows.map((row) => {
                  const key = rowKey(row);
                  const selected = selectedKey === key;
                  return (
                    <tr key={key} className={cx(selected && styles.selected)} aria-selected={selected || undefined}>
                      {columns.map((column) => (
                        <td key={column.key} className={cx(column.numeric && styles.numeric, column.action && styles.actionCell, column.hideOnMobile && styles.hideOnMobile)}>
                          {column.cell(row)}
                        </td>
                      ))}
                    </tr>
                  );
                })}
          </tbody>
        </table>
      </div>
      {loading ? <p className="visually-hidden" role="status">جارٍ تحميل البيانات…</p> : null}
      {footer && !loading ? (
        <div className={styles.footer}>
          {footer.countLabel ? <p className={styles.count}>{footer.countLabel}</p> : <span />}
          <div className={styles.footerActions}>
            {footer.loadMoreFailed ? (
              <p className={styles.loadError} role="alert">
                تعذّر تحميل المزيد من السجلات. السجلات المعروضة ما زالت صحيحة.
              </p>
            ) : null}
            {footer.hasMore ? (
              <Button variant="secondary" icon={footer.loadMoreFailed ? RotateCw : undefined} loading={footer.loadingMore} onClick={footer.onLoadMore}>
                {footer.loadMoreFailed ? 'إعادة المحاولة' : 'تحميل المزيد'}
              </Button>
            ) : null}
          </div>
        </div>
      ) : null}
    </div>
  );
}
