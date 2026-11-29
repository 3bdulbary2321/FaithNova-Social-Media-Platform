import { useEffect, useRef } from 'react';
import { REALTIME_EVENT } from '../api/realtime';

/**
 * Run `handler({ channel, type, payload })` for every live update while the component is mounted.
 * The latest handler is always used, so it can read current props and state.
 */
export function useRealtime(handler) {
  const latest = useRef(handler);
  useEffect(() => { latest.current = handler; });
  useEffect(() => {
    const listener = event => latest.current(event.detail);
    window.addEventListener(REALTIME_EVENT, listener);
    return () => window.removeEventListener(REALTIME_EVENT, listener);
  }, []);
}
