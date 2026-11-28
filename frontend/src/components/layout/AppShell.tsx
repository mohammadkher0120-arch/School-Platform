import { Suspense, useEffect, useRef, useState } from 'react';
import { Outlet, useLocation } from 'react-router-dom';
import { cx } from '../../lib/cx';
import { useBreakpoint } from '../../lib/useMediaQuery';
import { DURATION, EASE, gsap, prefersReducedMotion, useGSAP } from '../../lib/motion/motion';
import { useSmoothScroll } from '../../lib/motion/useSmoothScroll';
import { Skeleton } from '../ui/Display';
import { Sidebar } from './Sidebar';
import { TopBar } from './TopBar';
import styles from './AppShell.module.css';

const COLLAPSE_KEY = 'nasaq.sidebar-collapsed';
const DRAWER_ID = 'navigation-drawer';

function savedCollapsed(): boolean {
  try {
    return localStorage.getItem(COLLAPSE_KEY) === '1';
  } catch {
    return false;
  }
}

/** While a screen's code arrives: the page shape in skeletons, inside the shell that stays in place. */
function PageLoading() {
  return (
    <div className={styles.loading} role="status" aria-label="جارٍ تحميل الصفحة">
      <Skeleton width="30%" height={40} />
      <Skeleton width="55%" height={20} />
      <Skeleton height={240} />
    </div>
  );
}

/** Authenticated layout: right sidebar (240 / rail 72 / drawer), 64px top bar, content with 24px gutters. */
export function AppShell() {
  const breakpoint = useBreakpoint();
  const { pathname } = useLocation();
  const [collapsed, setCollapsed] = useState(savedCollapsed);
  const [drawerOpen, setDrawerOpen] = useState(false);
  const pageRef = useRef<HTMLDivElement>(null);

  useSmoothScroll(pathname);

  // Page transition: only the page content moves; the sidebar and the top bar stay still.
  useGSAP(
    () => {
      if (!pageRef.current || prefersReducedMotion()) return;
      gsap.fromTo(pageRef.current, { autoAlpha: 0, y: 8 }, { autoAlpha: 1, y: 0, duration: DURATION.page, ease: EASE.out, clearProps: 'opacity,visibility,transform' });
    },
    { dependencies: [pathname] },
  );

  useEffect(() => setDrawerOpen(false), [pathname, breakpoint]);

  useEffect(() => {
    if (!drawerOpen) return;
    const onKey = (event: KeyboardEvent) => event.key === 'Escape' && setDrawerOpen(false);
    document.addEventListener('keydown', onKey);
    const previous = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    window.setTimeout(() => document.querySelector<HTMLElement>(`#${DRAWER_ID} a, #${DRAWER_ID} button`)?.focus({ preventScroll: true }));
    return () => {
      document.removeEventListener('keydown', onKey);
      document.body.style.overflow = previous;
    };
  }, [drawerOpen]);

  const toggleCollapsed = () => {
    if (breakpoint === 'tablet') {
      setDrawerOpen(true);
      return;
    }
    setCollapsed((value) => {
      try {
        localStorage.setItem(COLLAPSE_KEY, value ? '0' : '1');
      } catch {
        /* storage blocked */
      }
      return !value;
    });
  };

  const railMode = breakpoint === 'tablet' || (breakpoint === 'desktop' && collapsed);

  return (
    <div className={cx(styles.shell, breakpoint === 'mobile' && styles.mobile, railMode && styles.withRail)}>
      <a href="#main-content" className={styles.skip} data-print-hide>
        تخطَّ إلى المحتوى
      </a>
      {breakpoint !== 'mobile' ? (
        <div className={styles.sidebarSlot} data-print-hide>
          <Sidebar mode={railMode ? 'rail' : 'expanded'} onToggleCollapse={toggleCollapsed} />
        </div>
      ) : null}
      {drawerOpen ? (
        <div className={styles.drawerLayer} data-print-hide>
          <div className={styles.scrim} onClick={() => setDrawerOpen(false)} aria-hidden="true" />
          <div className={styles.drawer} role="dialog" aria-modal="true" aria-label="القائمة الرئيسية">
            <Sidebar mode="drawer" id={DRAWER_ID} onClose={() => setDrawerOpen(false)} />
          </div>
        </div>
      ) : null}
      <div className={styles.workspace}>
        <TopBar onOpenNavigation={() => setDrawerOpen(true)} navigationOpen={drawerOpen} navigationId={DRAWER_ID} />
        <main id="main-content" className={styles.main} tabIndex={-1}>
          <div ref={pageRef} className={styles.page}>
            <Suspense fallback={<PageLoading />}>
              <Outlet />
            </Suspense>
          </div>
        </main>
      </div>
    </div>
  );
}
