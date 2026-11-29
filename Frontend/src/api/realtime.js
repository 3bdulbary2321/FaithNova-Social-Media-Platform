import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { API_BASE_URL } from './axios';

/** Window event every live update is re-dispatched as, so any page can react to the ones it cares about. */
export const REALTIME_EVENT = 'faithnova:realtime';

const key = import.meta.env.VITE_REVERB_APP_KEY;

/**
 * Open a Reverb connection. Guests can follow the public feed; a token also unlocks the member's
 * private channel. Returns null when real-time is not configured, and the app then works as before.
 */
export function createEcho(token) {
  if (!key) return null;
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
    auth: { headers: token ? { Authorization: `Bearer ${token}`, Accept: 'application/json' } : {} },
  });
}

/** Re-dispatch a live update as a window event. */
export function emitRealtime(channel, message) {
  window.dispatchEvent(new CustomEvent(REALTIME_EVENT, { detail: { channel, type: message.type, payload: message.payload || {} } }));
}
