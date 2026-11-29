import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const ICONS = { success: CheckCircle2, error: AlertCircle, info: Info };
const DURATION_MS = { success: 4500, info: 5000, error: 7000 };
const EXIT_MS = 200;

/**
 * One toast. It closes itself after a few seconds; the countdown pauses while the pointer or keyboard focus is on it.
 */
function Toast({ toast, onDismiss }) {
  const navigate = useNavigate();
  const [leaving, setLeaving] = useState(false);
  const remaining = useRef(DURATION_MS[toast.type] ?? DURATION_MS.success);
  const startedAt = useRef(0);
  const timer = useRef(null);

  const close = () => {
    clearTimeout(timer.current);
    setLeaving(true);
    setTimeout(() => onDismiss(toast.id), EXIT_MS);
  };
  const closeRef = useRef(close);
  closeRef.current = close;

  const resume = () => {
    startedAt.current = Date.now();
    clearTimeout(timer.current);
    timer.current = setTimeout(() => closeRef.current(), remaining.current);
  };
  const pause = () => {
    clearTimeout(timer.current);
    remaining.current = Math.max(1000, remaining.current - (Date.now() - startedAt.current));
  };

  useEffect(() => {
    resume();
    return () => clearTimeout(timer.current);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- the countdown starts once per toast
  }, []);

  const runAction = () => {
    const { action } = toast;
    if (action.to) navigate(action.to);
    action.onClick?.();
    close();
  };

  const Icon = ICONS[toast.type] ?? CheckCircle2;
  return (
    <div className={`toast-item toast-${toast.type}${leaving ? ' is-leaving' : ''}`} role={toast.type === 'error' ? 'alert' : 'status'}
      onMouseEnter={pause} onMouseLeave={resume} onFocus={pause} onBlur={resume}>
      <span className="toast-icon" aria-hidden="true"><Icon size={20} /></span>
      <p className="toast-message">{toast.message}</p>
      {toast.action && <button type="button" className="toast-action" onClick={runAction}>{toast.action.label}</button>}
      <button type="button" className="toast-close" onClick={close} aria-label="Dismiss notification"><X size={16} /></button>
    </div>
  );
}

/**
 * Facebook-style notifications: small cards stacked in the bottom-left corner, newest at the bottom.
 */
export default function Toaster() {
  const { toasts, dismissToast } = useAuth();
  return (
    <div className="toaster" aria-live="polite">
      {toasts.map(toast => <Toast key={toast.id} toast={toast} onDismiss={dismissToast} />)}
    </div>
  );
}
