import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ChevronLeft, House } from 'lucide-react';
import styles from './PageHeader.module.css';

export interface Crumb {
  label: string;
  to?: string;
}

interface PageHeaderProps {
  title: string;
  description?: string;
  /** Trail after «الرئيسية»; the last item is the current page. */
  breadcrumbs: Crumb[];
  actions?: ReactNode;
  /** Facts beside the title (status chip, counts) on detail pages. */
  meta?: ReactNode;
  /** Leaves the whole header off the printed page, for a page that prints as its own document. */
  hideInPrint?: boolean;
}

/** Breadcrumb, then the Ruqaa title, short secondary copy and one primary action (constitution §7). */
export function PageHeader({ title, description, breadcrumbs, actions, meta, hideInPrint = false }: PageHeaderProps) {
  return (
    <header className={styles.header} data-print-hide={hideInPrint || undefined}>
      <nav aria-label="مسار التنقل" className={styles.breadcrumb} data-print-hide>
        <ol>
          <li>
            <Link to="/" className={styles.crumbLink}>
              <House size={16} strokeWidth={1.75} aria-hidden="true" />
              <span>الرئيسية</span>
            </Link>
          </li>
          {breadcrumbs.map((crumb, index) => {
            const last = index === breadcrumbs.length - 1;
            return (
              <li key={`${crumb.label}-${index}`}>
                <ChevronLeft size={16} strokeWidth={1.75} aria-hidden="true" className={styles.separator} />
                {last || !crumb.to ? (
                  <span aria-current={last ? 'page' : undefined} className={styles.crumbCurrent}>
                    {crumb.label}
                  </span>
                ) : (
                  <Link to={crumb.to} className={styles.crumbLink}>
                    {crumb.label}
                  </Link>
                )}
              </li>
            );
          })}
        </ol>
      </nav>
      <div className={styles.row}>
        <div className={styles.titles}>
          <h1 className={styles.title}>{title}</h1>
          {description ? <p className={styles.description}>{description}</p> : null}
          {meta ? <div className={styles.meta}>{meta}</div> : null}
        </div>
        {actions ? (
          <div className={styles.actions} data-print-hide>
            {actions}
          </div>
        ) : null}
      </div>
    </header>
  );
}
