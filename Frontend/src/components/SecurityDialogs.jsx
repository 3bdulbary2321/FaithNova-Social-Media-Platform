import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Eye, EyeOff, MailCheck, ShieldCheck, AlertTriangle } from 'lucide-react';
import api from '../api/axios';
import { useAuth } from '../context/AuthContext';
import { requestError } from '../api/errors';
import Dialog from './Dialog';

/**
 * Asks the server to email a one-time code for a sensitive change, and tracks the resend countdown.
 */
function useEmailedCode(purpose) {
  const [sentTo, setSentTo] = useState('');
  const [resendIn, setResendIn] = useState(0);
  const lastRequest = useRef({});

  useEffect(() => {
    if (resendIn <= 0) return undefined;
    const timer = setTimeout(() => setResendIn(seconds => seconds - 1), 1000);
    return () => clearTimeout(timer);
  }, [resendIn]);

  const request = async (extra = lastRequest.current) => {
    lastRequest.current = extra;
    const { data } = await api.post('/user/security-codes', { purpose, ...extra });
    setSentTo(data.email);
    setResendIn(data.resend_available_in ?? 60);
    return data;
  };
  const reset = () => { setSentTo(''); lastRequest.current = {}; };

  return { sentTo, resendIn, request, reset };
}

/** The 6-digit code box with the "we sent it to…" note and a resend button. */
function CodeField({ code, setCode, sentTo, resendIn, onResend, busy }) {
  return <>
    <div className="verify-intro"><MailCheck size={22} /><p>We sent a 6-digit code to <strong>{sentTo}</strong>. It expires in 10 minutes — check your spam folder if you can’t find it.</p></div>
    <label>Verification code<input className="code-input" name="code" value={code} onChange={event => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" minLength={6} maxLength={6} placeholder="000000" required autoFocus /></label>
    <div className="verify-actions"><button type="button" className="text-button" onClick={onResend} disabled={busy || resendIn > 0}>{resendIn > 0 ? `Resend code in ${resendIn}s` : 'Resend code'}</button></div>
  </>;
}

/**
 * Shared shell for the three code-confirmed changes: a first step that sends the code,
 * then a second step where the member types it (plus any other fields) to confirm.
 */
function CodeConfirmedDialog({ open, onClose, title, description, purpose, firstStep, secondStep, sendLabel, confirmLabel, busyLabel, onConfirm, tone = 'primary', canSend = true }) {
  const emailed = useEmailedCode(purpose);
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const close = () => {
    if (busy) return;
    emailed.reset(); setCode(''); setError(''); setNotice('');
    onClose();
  };
  const run = async (action, fallback) => {
    setBusy(true); setError(''); setNotice('');
    try { await action(); }
    catch (failure) { setError(requestError(failure, fallback)); }
    finally { setBusy(false); }
  };
  const send = event => {
    event.preventDefault();
    const extra = Object.fromEntries(new FormData(event.currentTarget));
    run(() => emailed.request(extra), 'We couldn’t send a code. Please try again.');
  };
  const resend = () => run(async () => { const data = await emailed.request(); setNotice(data.message); setCode(''); }, 'We couldn’t send a new code. Please try again.');
  const confirm = event => {
    event.preventDefault();
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    run(async () => {
      await onConfirm({ ...fields, code });
      emailed.reset(); setCode('');
      onClose();
    }, 'Something went wrong. Please try again.');
  };

  return <Dialog open={open} onClose={close} title={title} description={description} busy={busy}>
    {emailed.sentTo
      ? <form className="editor-form" onSubmit={confirm}>
        <CodeField code={code} setCode={setCode} sentTo={emailed.sentTo} resendIn={emailed.resendIn} onResend={resend} busy={busy} />
        {secondStep}
        {error && <p className="form-error" role="alert">{error}</p>}
        {notice && <p className="form-notice" role="status">{notice}</p>}
        <div className="dialog-actions"><button type="button" className="button" onClick={close} disabled={busy}>Cancel</button><button className={`button ${tone}`} disabled={busy || code.length !== 6}>{busy ? busyLabel : confirmLabel}</button></div>
      </form>
      : <form className="editor-form" onSubmit={send}>
        {firstStep}
        {error && <p className="form-error" role="alert">{error}</p>}
        <div className="dialog-actions"><button type="button" className="button" onClick={close} disabled={busy}>Cancel</button><button className={`button ${tone}`} disabled={busy || !canSend}>{busy ? 'Sending…' : sendLabel}</button></div>
      </form>}
  </Dialog>;
}

function PasswordInput({ name, label, autoComplete, hint }) {
  const [visible, setVisible] = useState(false);
  return <label>{label}<div className="password-field"><input name={name} type={visible ? 'text' : 'password'} autoComplete={autoComplete} minLength={8} required /><button type="button" className="icon-button" aria-label={visible ? 'Hide password' : 'Show password'} onClick={() => setVisible(!visible)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button></div>{hint && <small>{hint}</small>}</label>;
}

export function ChangePasswordDialog({ open, onClose }) {
  const { user, showToast } = useAuth();
  const viaGoogle = user.has_google_sign_in;
  const confirm = async ({ code, password, password_confirmation }) => {
    if (password !== password_confirmation) throw Object.assign(new Error('Passwords differ'), { userMessage: 'The two passwords don’t match.' });
    const { data } = await api.put('/user/password', { code, password, password_confirmation });
    const others = data.signed_out_sessions;
    showToast(others ? `Password changed. ${others === 1 ? '1 other device was' : `${others} other devices were`} signed out.` : 'Your password has been changed.');
  };
  return <CodeConfirmedDialog open={open} onClose={onClose} purpose="password" title="Change password"
    description="For your security, we confirm this change with a code sent to your email."
    firstStep={<div className="verify-intro"><ShieldCheck size={22} /><p>We’ll email a 6-digit code to <strong>{user.email}</strong>. {viaGoogle ? 'You signed up with Google — setting a password lets you also sign in with your email.' : 'After the change, your other devices will be signed out.'}</p></div>}
    sendLabel="Email me a code"
    secondStep={<><PasswordInput name="password" label="New password" autoComplete="new-password" hint="At least 8 characters." /><PasswordInput name="password_confirmation" label="Confirm new password" autoComplete="new-password" /></>}
    confirmLabel="Change password" busyLabel="Saving…" onConfirm={confirm} />;
}

export function ChangeEmailDialog({ open, onClose }) {
  const { user, applyUser, showToast } = useAuth();
  const confirm = async ({ code }) => {
    const { data } = await api.put('/user/email', { code });
    applyUser(data.user);
    showToast(`Your email is now ${data.user.email}.`);
  };
  return <CodeConfirmedDialog open={open} onClose={onClose} purpose="email" title="Change email address"
    description="We’ll send a code to the new address to make sure it’s yours."
    firstStep={<><p className="settings-hint">Your current email is <strong>{user.email}</strong>.</p><label>New email address<input name="new_email" type="email" autoComplete="email" placeholder="you@example.com" maxLength={255} required autoFocus /></label></>}
    sendLabel="Send code to new email" confirmLabel="Confirm new email" busyLabel="Confirming…" onConfirm={confirm} />;
}

export function DeleteAccountDialog({ open, onClose }) {
  const { user, endSession } = useAuth();
  const navigate = useNavigate();
  const [understood, setUnderstood] = useState(false);
  const confirm = async ({ code }) => {
    await api.delete('/user/account', { data: { code } });
    endSession('Your account has been deleted. We’re sorry to see you go.');
    navigate('/', { replace: true });
  };
  const close = () => { setUnderstood(false); onClose(); };
  return <CodeConfirmedDialog open={open} onClose={close} purpose="delete" title="Delete your account" tone="danger" canSend={understood}
    description="This is permanent and can’t be undone."
    firstStep={<>
      <div className="confirm-body confirm-danger"><span className="confirm-icon" aria-hidden="true"><AlertTriangle size={22} /></span><p>Deleting <strong>{user.handle}</strong> removes your profile, posts, comments, reactions, saved posts and followers. We’ll email a code to <strong>{user.email}</strong> to confirm.</p></div>
      <label className="checkbox-label"><input type="checkbox" checked={understood} onChange={event => setUnderstood(event.target.checked)} /><span>I understand that my account and everything I’ve shared will be permanently deleted.</span></label>
    </>}
    sendLabel="Email me a code" confirmLabel="Delete my account" busyLabel="Deleting…" onConfirm={confirm} />;
}
