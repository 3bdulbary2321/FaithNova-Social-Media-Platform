import { useEffect, useRef } from 'react';
import { X } from 'lucide-react';

/**
 * A modal dialog. With `dismissible={false}` it has no close button and ignores Escape and backdrop clicks,
 * so it only goes away when the parent sets `open` to false.
 */
export default function Dialog({ open, onClose, title, description, children, busy = false, dismissible = true }) {
  const ref = useRef(null);
  const canClose = dismissible && !busy;
  useEffect(() => {
    const dialog = ref.current;
    if (open && !dialog.open) dialog.showModal();
    else if (!open && dialog.open) dialog.close();
  }, [open]);
  return <dialog ref={ref} className="form-dialog" aria-label={title} onCancel={event => { event.preventDefault(); if (canClose) onClose?.(); }} onClick={event => { if (event.target === ref.current && canClose) onClose?.(); }}><div className="dialog-content"><header className="dialog-header"><div><h2>{title}</h2>{description && <p>{description}</p>}</div>{dismissible && <button type="button" className="icon-button" aria-label="Close dialog" onClick={onClose} disabled={busy}><X size={20} /></button>}</header>{children}</div></dialog>;
}
