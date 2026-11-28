import { gsap } from 'gsap';
import { useGSAP } from '@gsap/react';

gsap.registerPlugin(useGSAP);

/*
 * The motion vocabulary (CLAUDE.md, motion): short, precise and answering the person. Durations in seconds for GSAP;
 * tokens.css carries the same values for CSS transitions (--duration-*, --ease-*).
 */
export const DURATION = {
  press: 0.14,
  menu: 0.2,
  tab: 0.24,
  dialog: 0.24,
  page: 0.28,
  hero: 0.6,
  count: 0.9,
} as const;

export const STAGGER = 0.05;

export const EASE = {
  /** Everyday entrances and state changes. */
  out: 'power2.out',
  /** Larger entrances (hero, reveal). */
  outStrong: 'power3.out',
} as const;

/** True when the person asked the system for less motion (or the environment cannot tell). */
export function prefersReducedMotion(): boolean {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return true;
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

export { gsap, useGSAP };
