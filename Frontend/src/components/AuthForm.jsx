import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Eye, EyeOff, ArrowUpRight, MailCheck } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import GoogleSignIn from './GoogleSignIn';

/**
 * Second sign-up step: the member types the 6-digit code emailed to them, which proves the address is real.
 */
function EmailCodeStep({ email, initialResendIn, onSuccess, onChangeEmail }) {
  const { verifyRegistration, resendRegistrationCode } = useAuth();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [resendIn, setResendIn] = useState(initialResendIn);
  useEffect(() => {
    if (resendIn <= 0) return undefined;
    const timer = setTimeout(() => setResendIn(seconds => seconds - 1), 1000);
    return () => clearTimeout(timer);
  }, [resendIn]);
  const verify = async event => {
    event.preventDefault();
    setBusy(true); setError(''); setNotice('');
    try {
      const result = await verifyRegistration({ email, code });
      if (result.success) onSuccess?.();
      else setError(result.error);
    } catch { setError('We couldn’t connect. Please try again.'); }
    finally { setBusy(false); }
  };
  const resend = async () => {
    setBusy(true); setError(''); setNotice('');
    try {
      const result = await resendRegistrationCode(email);
      if (result.success) { setNotice(result.message); setResendIn(result.resendIn); setCode(''); }
      else setError(result.error);
    } catch { setError('We couldn’t connect. Please try again.'); }
    finally { setBusy(false); }
  };
  return <form className="editor-form" onSubmit={verify}>
    <div className="verify-intro"><MailCheck size={22} /><p>We sent a 6-digit code to <strong>{email}</strong>. Enter it below to confirm your email and finish creating your account.</p></div>
    <label>Verification code<input className="code-input" name="code" value={code} onChange={event => setCode(event.target.value.replace(/\D/g, '').slice(0, 6))} inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" minLength={6} maxLength={6} placeholder="000000" required autoFocus /><small>The code expires in 10 minutes. Check your spam folder if you can’t find it.</small></label>
    {error && <p className="form-error" role="alert">{error}</p>}
    {notice && <p className="form-notice" role="status">{notice}</p>}
    <button className="button primary" disabled={busy || code.length !== 6}>{busy ? 'Please wait…' : 'Verify and create account'}<ArrowUpRight size={17} /></button>
    <div className="verify-actions">
      <button type="button" className="text-button" onClick={resend} disabled={busy || resendIn > 0}>{resendIn > 0 ? `Resend code in ${resendIn}s` : 'Resend code'}</button>
      <button type="button" className="text-button" onClick={onChangeEmail} disabled={busy}>Change details</button>
    </div>
  </form>;
}

/**
 * The email/Google sign-in or registration form. Switching between the two moves between the /login and /register pages.
 */
export default function AuthForm({ mode = 'login', onSuccess }) {
  const { login, register } = useAuth();
  const [visible, setVisible] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [verification, setVerification] = useState(null);
  const registering = mode === 'register';
  const submit = async event => {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    setBusy(true); setError('');
    try {
      const result = registering
        ? await register({ name: data.get('name').trim(), username: data.get('username').trim(), email: data.get('email').trim(), password: data.get('password'), institution: data.get('institution')?.trim() || null })
        : await login({ email: data.get('email').trim(), password: data.get('password') });
      if (result.verificationRequired) setVerification({ email: result.email, resendIn: result.resendIn });
      else if (result.success) onSuccess?.();
      else setError(result.error);
    } catch { setError('We couldn’t connect. Please try again.'); }
    finally { setBusy(false); }
  };
  return <div className="auth-options">
    {verification && <EmailCodeStep email={verification.email} initialResendIn={verification.resendIn} onSuccess={onSuccess} onChangeEmail={() => setVerification(null)} />}
    {/* The details form stays mounted while the code is checked, so "Change details" brings back what was typed. */}
    <div className="auth-details" hidden={Boolean(verification)}>
      {/* Google sign-in is offered on the sign-in form only; new accounts register with email. */}
      {!registering && <><GoogleSignIn onSuccess={onSuccess} disabled={busy} />
        <div className="auth-divider"><span>or continue with email</span></div></>}
      <form key={mode} className="editor-form" onSubmit={submit}>
        {registering && <><label>Full name<input name="name" autoComplete="name" required maxLength={100} /></label><label>Username<input name="username" autoComplete="username" pattern="[a-zA-Z0-9_]+" minLength={3} maxLength={30} required /></label><label>Institution <span className="optional">Optional</span><input name="institution" autoComplete="organization" placeholder="University or organization" /></label></>}
        <label>Email address<input name="email" type="email" autoComplete="email" placeholder="you@example.com" required /></label>
        <label>Password<div className="password-field"><input name="password" type={visible ? 'text' : 'password'} autoComplete={registering ? 'new-password' : 'current-password'} minLength={registering ? 8 : undefined} required /><button type="button" className="icon-button" aria-label={visible ? 'Hide password' : 'Show password'} onClick={() => setVisible(!visible)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button></div></label>
        {registering && <label className="checkbox-label"><input type="checkbox" required /><span>I agree to participate respectfully and cite my sources.</span></label>}
        {error && <p className="form-error" role="alert">{error}</p>}
        <button className="button primary" disabled={busy}>{busy ? 'Please wait…' : registering ? 'Create account' : 'Sign in with email'}<ArrowUpRight size={17} /></button>
      </form>
    </div>
    <p className="auth-switch">{registering ? 'Already have an account?' : 'New to FaithNova?'} <Link to={registering ? '/login' : '/register'} replace>{registering ? 'Log in' : 'Create an account'}</Link></p>
    <p className="auth-session-note">You’ll stay signed in on this browser until you sign out.</p>
  </div>;
}
