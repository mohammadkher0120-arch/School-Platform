import type { RefObject } from 'react';
import { DURATION, EASE, STAGGER, gsap, prefersReducedMotion, useGSAP } from './motion';

/**
 * Brings the `[data-reveal]` elements inside `scope` in with a short staggered rise, once each: an element is marked
 * when it has been shown, so data arriving later reveals only what is new and a re-render never replays the sequence.
 * With reduced motion nothing moves. Cleanup is automatic (useGSAP reverts its context on unmount).
 */
export function useReveal(scope: RefObject<HTMLElement | null>, dependencies: unknown[] = []) {
  useGSAP(
    () => {
      const root = scope.current;
      if (!root) return;
      const targets = Array.from(root.querySelectorAll<HTMLElement>('[data-reveal]:not([data-revealed])'));
      if (targets.length === 0) return;
      targets.forEach((target) => target.setAttribute('data-revealed', ''));
      if (prefersReducedMotion()) return;
      gsap.from(targets, {
        autoAlpha: 0,
        y: 14,
        duration: 0.44,
        ease: EASE.outStrong,
        stagger: STAGGER,
        clearProps: 'opacity,visibility,transform',
      });
    },
    { scope, dependencies },
  );
}

/** The hero entrance: headline, supporting line, actions, then the visual, in one orchestrated sequence. */
export function useHeroEntrance(scope: RefObject<HTMLElement | null>) {
  useGSAP(
    () => {
      if (!scope.current || prefersReducedMotion()) return;
      const timeline = gsap.timeline({ defaults: { ease: EASE.outStrong, duration: DURATION.hero } });
      timeline
        .from('[data-hero="title"]', { autoAlpha: 0, y: 18, clearProps: 'opacity,visibility,transform' })
        .from('[data-hero="lead"]', { autoAlpha: 0, y: 12, clearProps: 'opacity,visibility,transform' }, '-=0.45')
        .from('[data-hero="actions"] > *', { autoAlpha: 0, y: 10, stagger: STAGGER, duration: 0.45, clearProps: 'opacity,visibility,transform' }, '-=0.4')
        .from('[data-hero="visual"]', { autoAlpha: 0, scale: 1.03, duration: 0.7, clearProps: 'opacity,visibility,transform' }, 0.05);
    },
    { scope },
  );
}
