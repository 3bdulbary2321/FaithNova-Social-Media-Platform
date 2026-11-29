import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';

const ToastContext = createContext(() => {});

const ICONS = {
  success: { Icon: CheckCircle2, className: 'bg-success-soft text-success' },
  error: { Icon: AlertCircle, className: 'bg-danger-soft text-danger' },
  info: { Icon: Info, className: 'bg-accent-soft text-accent' },
};
const DURATION_MS = { success: 4500, info: 5000, error: 7000 };
const EXIT_MS = 200;

/**
 * One toast card. Closes itself after a few seconds; the countdown pauses while the pointer or focus is on it.
 */
function Toast({ toast, onDismiss }) {
  const navigate = useNavigate();
  const [leaving, setLeaving] = useState(false);
  const remaining = useRef(DURATION_MS[toast.type] ?? DURATION_MS.success);
  const startedAt = useRef(0);
  const timer = useRef(null);

  const close = useCallback(() => {
    clearTimeout(timer.current);
    setLeaving(true);
    setTimeout(() => onDismiss(toast.id), EXIT_MS);
  }, [onDismiss, toast.id]);

  const resume = useCallback(() => {
    startedAt.current = Date.now();
    clearTimeout(timer.current);
    timer.current = setTimeout(close, remaining.current);
  }, [close]);
  const pause = () => {
    clearTimeout(timer.current);
    remaining.current = Math.max(1000, remaining.current - (Date.now() - startedAt.current));
  };

  useEffect(() => {
    resume();
    return () => clearTimeout(timer.current);
  }, [resume]);

  const runAction = () => {
    if (toast.action.to) navigate(toast.action.to);
    toast.action.onClick?.();
    close();
  };

  const { Icon, className } = ICONS[toast.type] ?? ICONS.success;
  return (
    <div role={toast.type === 'error' ? 'alert' : 'status'} onMouseEnter={pause} onMouseLeave={resume} onFocus={pause} onBlur={resume}
      className={`toast-card pointer-events-auto flex items-center gap-3 rounded-xl border border-line bg-surface py-3 pr-2.5 pl-3 text-ink shadow-[0_12px_28px_#0000001f,0_2px_4px_#00000014] ${leaving ? 'is-leaving' : ''}`}>
      <span className={`grid size-9 shrink-0 place-items-center rounded-full ${className}`} aria-hidden="true"><Icon size={19} /></span>
      <p className="min-w-0 flex-1 text-sm font-medium leading-snug break-words">{toast.message}</p>
      {toast.action && <button type="button" onClick={runAction} className="shrink-0 rounded-lg px-2.5 py-1.5 text-sm font-semibold text-accent hover:bg-accent-soft">{toast.action.label}</button>}
      <button type="button" onClick={close} aria-label="Dismiss notification" className="grid size-7 shrink-0 place-items-center rounded-full text-muted hover:bg-soft hover:text-ink"><X size={15} /></button>
    </div>
  );
}

/**
 * Facebook-style toasts for the whole dashboard, stacked in the bottom-left corner (newest at the bottom, max three).
 * Call `notify(message)` or `notify(message, { type: 'error' | 'info', action: { label, to | onClick } })`.
 */
export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const sequence = useRef(0);

  const notify = useCallback((message, { type = 'success', action } = {}) => {
    if (!message) return;
    sequence.current += 1;
    const id = sequence.current;
    setToasts(current => [...current.filter(toast => toast.message !== message), { id, message, type, action }].slice(-3));
  }, []);
  const dismiss = useCallback(id => setToasts(current => current.filter(toast => toast.id !== id)), []);

  return (
    <ToastContext.Provider value={notify}>
      {children}
      <div aria-live="polite" className="pointer-events-none fixed bottom-6 left-6 z-[60] flex w-[min(380px,calc(100vw-32px))] flex-col gap-2.5 max-sm:right-4 max-sm:bottom-4 max-sm:left-4 max-sm:w-auto">
        {toasts.map(toast => <Toast key={toast.id} toast={toast} onDismiss={dismiss} />)}
      </div>
    </ToastContext.Provider>
  );
}

// eslint-disable-next-line react-refresh/only-export-components
export const useToast = () => useContext(ToastContext);
