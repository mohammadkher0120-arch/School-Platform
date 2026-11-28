import { useEffect, useRef } from 'react';
import Lenis from 'lenis';
import { gsap, prefersReducedMotion } from './motion';

/*
 * Lenis drives the window scroll (the app shell scrolls the document; the sidebar and top bar are fixed/sticky).
 * - Off with reduced motion and on touch-first devices, where the native scroll is the better scroll.
 * - Dialogs, menus, list boxes, the chat thread and anything marked data-lenis-prevent keep native scrolling, and a
 *   nested element that can still scroll in the wheel's direction scrolls first (allowNestedScroll).
 * - While a dialog or the drawer locks the page (body overflow hidden), wheel input is ignored.
 * - One animation loop: Lenis is ticked by GSAP's ticker, so the two never run separate requestAnimationFrame loops.
 * - Every route change starts at the top of the page.
 */
const NATIVE_SCROLL = '[role="dialog"], [role="menu"], [role="listbox"], [data-lenis-prevent]';

/** The running instance, so a programmatic page scroll goes through Lenis instead of being undone by it. */
let active: Lenis | null = null;

/** Scrolls the page to `top` (pixels): through Lenis when it runs, natively otherwise. */
export function scrollPageTo(top: number) {
  if (active) active.scrollTo(top, { duration: 0.6 });
  else window.scrollTo({ top, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
}

export function useSmoothScroll(routeKey: string) {
  const lenisRef = useRef<Lenis | null>(null);

  useEffect(() => {
    const coarse = typeof window.matchMedia === 'function' && window.matchMedia('(pointer: coarse)').matches;
    if (prefersReducedMotion() || coarse) return;
    const lenis = new Lenis({
      lerp: 0.14,
      smoothWheel: true,
      allowNestedScroll: true,
      prevent: (node) => node.closest(NATIVE_SCROLL) !== null,
      virtualScroll: () => document.body.style.overflow !== 'hidden',
    });
    const tick = (time: number) => lenis.raf(time * 1000);
    gsap.ticker.add(tick);
    gsap.ticker.lagSmoothing(0);
    lenisRef.current = lenis;
    active = lenis;
    return () => {
      gsap.ticker.remove(tick);
      lenis.destroy();
      lenisRef.current = null;
      active = null;
    };
  }, []);

  useEffect(() => {
    if (lenisRef.current) lenisRef.current.scrollTo(0, { immediate: true, force: true });
    else window.scrollTo(0, 0);
  }, [routeKey]);
}
