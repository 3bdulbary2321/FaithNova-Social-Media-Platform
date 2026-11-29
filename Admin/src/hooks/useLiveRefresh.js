import { useEffect, useRef } from 'react';
import { REALTIME_EVENT } from '../api/realtime';

/**
 * Re-run `refresh` when a live update of one of `types` arrives (any type when omitted).
 * Bursts are merged so a page reloads once even when several changes land together.
 * 'reconnected' is always included: after a dropped connection the page catches up on what it missed.
 */
export function useLiveRefresh(refresh, types = null) {
  const latest = useRef(refresh);
  useEffect(() => { latest.current = refresh; });
  const typeKey = types ? types.join('|') : '';

  useEffect(() => {
    const wanted = typeKey ? new Set([...typeKey.split('|'), 'reconnected']) : null;
    let timer;
    const listener = ({ detail }) => {
      if (wanted && !wanted.has(detail.type)) return;
      clearTimeout(timer);
      timer = setTimeout(() => latest.current(), 300);
    };
    window.addEventListener(REALTIME_EVENT, listener);
    return () => { window.removeEventListener(REALTIME_EVENT, listener); clearTimeout(timer); };
  }, [typeKey]);
}
