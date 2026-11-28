import { useRef } from 'react';
import { NavLink, useLocation } from 'react-router-dom';
import { ChevronsLeft, ChevronsRight, X } from 'lucide-react';
import { useAuth } from '../../app/auth';
import { visibleSections, type NavItem } from '../../app/navigation';
import { cx } from '../../lib/cx';
import { DURATION, EASE, gsap, prefersReducedMotion, useGSAP } from '../../lib/motion/motion';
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
  return pathname === item.to || pathname.startsWith(`${item.to}/`);
}

/**
 * The main menu, in the sections of the signed-in perspective. One copper marker (the "current" dot of the identity,
 * stretched to a bar) slides to the active page instead of each link drawing its own.
 */
export function Sidebar({ mode, onToggleCollapse, onClose, id }: SidebarProps) {
  const { canAny, perspective } = useAuth();
  const { pathname } = useLocation();
  const sections = visibleSections(perspective, canAny);
  const rail = mode === 'rail';
  const navRef = useRef<HTMLDivElement>(null);
  const markerRef = useRef<HTMLSpanElement>(null);
  const placed = useRef(false);

  useGSAP(
    () => {
      const marker = markerRef.current;
      const active = navRef.current?.querySelector<HTMLElement>('[data-nav-active="true"]');
      if (!marker) return;
      if (!active) {
        gsap.set(marker, { autoAlpha: 0 });
        return;
      }
      const geometry = { y: active.offsetTop, height: active.offsetHeight, autoAlpha: 1 };
      if (!placed.current || prefersReducedMotion()) gsap.set(marker, geometry);
      else gsap.to(marker, { ...geometry, duration: DURATION.tab, ease: EASE.out, overwrite: true });
      placed.current = true;
    },
    { dependencies: [pathname, mode, sections.length], scope: navRef },
  );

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

      <nav className={styles.nav} aria-label="الوحدات" data-lenis-prevent>
        <div ref={navRef} className={styles.sections}>
          <span ref={markerRef} className={styles.marker} aria-hidden="true" />
          {sections.map((section) => {
            const headingId = `nav-section-${section.key}${id ? `-${id}` : ''}`;
            return (
              <section key={section.key} className={styles.section} aria-labelledby={section.title && !rail ? headingId : undefined}>
                {section.title ? (
                  rail ? (
                    <span className={styles.railDivider} aria-hidden="true" />
                  ) : (
                    <h2 id={headingId} className={styles.sectionTitle}>
                      {section.title}
                    </h2>
                  )
                ) : null}
                <ul className={styles.list}>
                  {section.items.map((item) => {
                    const active = isActive(item, pathname);
                    const Icon = item.icon;
                    return (
                      <li key={item.key}>
                        <NavLink
                          to={item.to}
                          end={item.to === '/'}
                          className={cx(styles.item, active && styles.active)}
                          aria-current={active ? 'page' : undefined}
                          data-nav-active={active || undefined}
                          onClick={() => onClose?.()}
                          title={rail ? item.label : undefined}
                          aria-label={rail ? item.label : undefined}
                        >
                          <Icon size={22} strokeWidth={1.75} aria-hidden="true" className={styles.icon} />
                          {rail ? (
                            <span className={styles.tooltip} aria-hidden="true">
                              {item.label}
                            </span>
                          ) : (
                            <span className={styles.label}>{item.label}</span>
                          )}
                        </NavLink>
                      </li>
                    );
                  })}
                </ul>
              </section>
            );
          })}
        </div>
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
