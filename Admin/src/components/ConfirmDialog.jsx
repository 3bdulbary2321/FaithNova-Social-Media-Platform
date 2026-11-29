import { useState } from 'react';
import { AlertTriangle, LogOut } from 'lucide-react';
import Modal from './Modal';

/**
 * "Are you sure?" dialog, matching the main platform's. `onConfirm` may be async; the buttons stay disabled
 * until it finishes, and an error it throws is shown in the dialog.
 */
export default function ConfirmDialog({ title, message, confirmLabel = 'Confirm', busyLabel = 'Please wait…', tone = 'danger', onConfirm, onClose }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const close = () => { if (!busy) onClose(); };
  const confirm = async () => {
    setBusy(true); setError('');
    try {
      await onConfirm();
      onClose();
    } catch (failure) {
      setError(failure?.message || 'Something went wrong. Please try again.');
      setBusy(false);
    }
  };

  const danger = tone === 'danger';
  const Icon = danger ? AlertTriangle : LogOut;
  return (
    <Modal title={title} onClose={close} footer={<>
      <button type="button" className="btn-ghost" onClick={close} disabled={busy}>Cancel</button>
      <button type="button" className={danger ? 'btn-danger' : 'btn-primary'} onClick={confirm} disabled={busy} autoFocus>{busy ? busyLabel : confirmLabel}</button>
    </>}>
      <div className="flex items-start gap-3.5">
        <span className={`grid size-10 shrink-0 place-items-center rounded-full ${danger ? 'bg-danger-soft text-danger' : 'bg-accent-soft text-accent'}`} aria-hidden="true"><Icon size={20} /></span>
        <p className="pt-2 text-sm leading-relaxed">{message}</p>
      </div>
      {error && <p className="rounded-xl bg-danger-soft px-3 py-2 text-sm text-danger" role="alert">{error}</p>}
    </Modal>
  );
}
