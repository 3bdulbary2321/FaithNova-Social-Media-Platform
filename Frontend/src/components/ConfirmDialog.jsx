import { useState } from 'react';
import { AlertTriangle, LogOut } from 'lucide-react';
import Dialog from './Dialog';

/**
 * "Are you sure?" dialog for actions that can't be undone, such as deleting or signing out.
 * `onConfirm` may be async; the dialog stays open with a spinner label until it finishes, and shows any error it throws.
 */
export default function ConfirmDialog({ open, onClose, onConfirm, title, message, confirmLabel = 'Confirm', busyLabel = 'Please wait…', tone = 'danger' }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const close = () => { if (!busy) { setError(''); onClose(); } };
  const confirm = async () => {
    setBusy(true); setError('');
    try {
      await onConfirm();
      setBusy(false);
      onClose();
    } catch (failure) {
      setBusy(false);
      setError(failure?.message || 'Something went wrong. Please try again.');
    }
  };

  const Icon = tone === 'danger' ? AlertTriangle : LogOut;
  return (
    <Dialog open={open} onClose={close} title={title} busy={busy}>
      <div className={`confirm-body confirm-${tone}`}>
        <span className="confirm-icon" aria-hidden="true"><Icon size={22} /></span>
        <p>{message}</p>
      </div>
      {error && <p className="form-error" role="alert">{error}</p>}
      <footer className="dialog-actions">
        <button type="button" className="button" onClick={close} disabled={busy}>Cancel</button>
        <button type="button" className={`button ${tone === 'danger' ? 'danger' : 'primary'}`} onClick={confirm} disabled={busy} autoFocus>{busy ? busyLabel : confirmLabel}</button>
      </footer>
    </Dialog>
  );
}
