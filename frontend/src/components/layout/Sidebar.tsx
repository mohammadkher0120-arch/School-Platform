import { useEffect, useState } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { ChevronDown, ChevronsLeft, ChevronsRight, X } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { visibleNavigation, type NavItem } from '../../app/navigation';
import { cx } from '../../lib/cx';
import { BrandMark, LogoTile } from './BrandMark';
import styles from './Sidebar.module.css';

interface SidebarProps {
  /** `rail` = 72px icons only, `expanded` = 240px, `drawer` = overlay 280px (tablet/mobile). */
  mode: 'expanded' | 'rail' | 'drawer';
  onToggleCollapse?: () => void;
  onClose?: () => void;
  id?: string;
}

function isActive(item: NavItem, pathname: string): boolean {
  if (item.to === '/') return pathname === '/';
  if (pathname === item.to || pathname.startsWith(`${item.to}/`)) return true;
  return item.children?.some((child) => pathname === child.to || pathname.startsWith(`${child.to}/`)) ?? false;
}

export function Sidebar({ mode, onToggleCollapse, onClose, id }: SidebarProps) {
  const { canAny, perspective } = useAuth();
  const { pathname } = useLocation();
  const items = visibleNavigation(perspective, canAny);
  const rail = mode === 'rail';
  const [expandedGroups, setExpandedGroups] = useState<Record<string, boolean>>({});

  // Open the group of the current page.
  useEffect(() => {
    const active = items.find((item) => item.children && item.children.length > 0 && isActive(item, pathname));
    if (active) setExpandedGroups((current) => (current[active.key] ? current : { ...current, [active.key]: true }));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pathname]);

  return (
    <aside id={id} className={cx(styles.sidebar, styles[mode])} aria-label="القائمة الرئيسية">
      <div className={styles.brandRow}>
        {rail ? <LogoTile /> : <BrandMark />}
        {mode === 'drawer' ? (
          <button type="button" className={styles.close} aria-label="إغلاق القائمة" onClick={onClose}>
            <X size={20} strokeWidth={1.75} aria-hidden="true" />
          </button>
        ) : null}
      </div>

      <nav className={styles.nav} aria-label="الوحدات">
        <ul className={styles.list}>
          {items.map((item) => {
            const active = isActive(item, pathname);
            const Icon = item.icon;
            const children = item.children ?? [];
            const hasChildren = children.length > 1 && !rail;
            const open = hasChildren && (expandedGroups[item.key] ?? false);
            const target = children.length > 0 ? children[0]!.to : item.to;
            return (
              <li key={item.key} className={styles.entry}>
                <div className={styles.itemRow}>
                  <NavLink
                    to={target}
                    end={target === '/'}
                    className={cx(styles.item, active && styles.active)}
                    aria-current={active && !hasChildren ? 'page' : undefined}
                    onClick={() => {
                      if (hasChildren) setExpandedGroups((current) => ({ ...current, [item.key]: true }));
                      onClose?.();
                    }}
                    title={rail ? item.label : undefined}
                    aria-label={rail ? item.label : undefined}
                  >
                    <Icon size={24} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
                    {rail ? <span className={styles.tooltip} aria-hidden="true">{item.label}</span> : <span className={styles.label}>{item.label}</span>}
                  </NavLink>
                  {hasChildren ? (
                    <button
                      type="button"
                      className={cx(styles.expand, open && styles.expandOpen)}
                      aria-expanded={open}
                      aria-controls={`nav-group-${item.key}`}
                      aria-label={`${open ? 'طي' : 'توسيع'} ${item.label}`}
                      onClick={() => setExpandedGroups((current) => ({ ...current, [item.key]: !open }))}
                    >
                      <ChevronDown size={16} strokeWidth={1.75} aria-hidden="true" />
                    </button>
                  ) : null}
                </div>
                {hasChildren && open ? (
                  <ul id={`nav-group-${item.key}`} className={styles.children}>
                    {children.map((child) => (
                      <li key={child.to}>
                        <NavLink
                          to={child.to}
                          end
                          className={({ isActive: childActive }) => cx(styles.child, (childActive || pathname.startsWith(`${child.to}/`)) && styles.childActive)}
                          onClick={() => onClose?.()}
                        >
                          {child.label}
                        </NavLink>
                      </li>
                    ))}
                  </ul>
                ) : null}
              </li>
            );
          })}
        </ul>
      </nav>

      {mode !== 'drawer' && onToggleCollapse ? (
        <div className={styles.footer}>
          <button
            type="button"
            className={styles.collapse}
            onClick={onToggleCollapse}
            aria-label={rail ? 'توسيع القائمة الجانبية' : 'طي القائمة الجانبية'}
            title={rail ? 'توسيع القائمة الجانبية' : undefined}
          >
            {rail ? <ChevronsLeft size={20} strokeWidth={1.75} aria-hidden="true" /> : <ChevronsRight size={20} strokeWidth={1.75} aria-hidden="true" />}
            {rail ? null : <span>طي القائمة الجانبية</span>}
          </button>
        </div>
      ) : null}
    </aside>
  );
}
