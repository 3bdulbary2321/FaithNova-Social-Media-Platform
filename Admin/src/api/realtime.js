import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { API_BASE_URL } from './client';

/** Window event every live update is re-dispatched as, so each page can react to the ones it shows. */
export const REALTIME_EVENT = 'admin:realtime';

const key = import.meta.env.VITE_REVERB_APP_KEY;

/** Open a Reverb connection authorised with the dashboard's token, or null when real-time is not configured. */
export function createEcho(token) {
  if (!key || !token) return null;
  const scheme = import.meta.env.VITE_REVERB_SCHEME || 'http';
  const port = Number(import.meta.env.VITE_REVERB_PORT || 8080);
  return new Echo({
    broadcaster: 'reverb',
    Pusher,
    key,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: port,
    wssPort: port,
    forceTLS: scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: `${API_BASE_URL}/broadcasting/auth`,
    auth: { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } },
  });
}

export function emitRealtime(channel, message) {
  window.dispatchEvent(new CustomEvent(REALTIME_EVENT, { detail: { channel, type: message.type, payload: message.payload || {} } }));
}
