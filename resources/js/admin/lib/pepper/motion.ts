import { useEffect, useState } from 'react';
import type { PepperMotion } from './contextEngine';

/**
 * Lightweight motion hooks for PePper. Animations are optional — never required to understand UI.
 * Complex timelines deferred; CSS classes under prefers-reduced-motion collapse to none.
 */
export function pepperMotionClass(motion: PepperMotion, reduced: boolean): string {
  if (reduced || motion === 'none') return 'wpapm-pepper-motion wpapm-pepper-motion--none';
  return `wpapm-pepper-motion wpapm-pepper-motion--${motion}`;
}

export function usePrefersReducedMotion(): boolean {
  const [reduced, setReduced] = useState(() => {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
      return false;
    }
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  });

  useEffect(() => {
    if (typeof window.matchMedia !== 'function') {
      return;
    }
    const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
    const onChange = () => setReduced(mq.matches);
    mq.addEventListener('change', onChange);
    return () => mq.removeEventListener('change', onChange);
  }, []);

  return reduced;
}
