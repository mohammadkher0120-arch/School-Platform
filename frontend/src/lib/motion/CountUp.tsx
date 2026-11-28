import { useRef } from 'react';
import { DURATION, EASE, gsap, prefersReducedMotion, useGSAP } from './motion';

interface CountUpProps {
  /** The real value, known only once the data has loaded: the component is never rendered with a placeholder. */
  value: number;
  format?: (value: number) => string;
}

const plain = (value: number) => String(Math.round(value));

/**
 * A figure that counts up to its value the first time it appears, then simply shows later values. Screen readers get
 * the final value only; the moving digits are hidden from them.
 */
export function CountUp({ value, format = plain }: CountUpProps) {
  const ref = useRef<HTMLSpanElement>(null);
  const played = useRef(false);

  useGSAP(
    () => {
      const element = ref.current;
      if (!element) return;
      if (played.current || prefersReducedMotion()) {
        element.textContent = format(value);
        return;
      }
      played.current = true;
      const state = { current: 0 };
      element.textContent = format(0);
      gsap.to(state, {
        current: value,
        duration: DURATION.count,
        ease: EASE.out,
        onUpdate: () => {
          element.textContent = format(state.current);
        },
        onComplete: () => {
          element.textContent = format(value);
        },
      });
    },
    { dependencies: [value] },
  );

  return (
    <>
      <span ref={ref} aria-hidden="true">
        {format(value)}
      </span>
      <span className="visually-hidden">{format(value)}</span>
    </>
  );
}
