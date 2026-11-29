import { useEffect, useState } from 'react';
import QRCode from 'qrcode';
import { ArrowLeft, Copy, Check, Eye, EyeOff, ShieldCheck, Smartphone } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

/** Group the setup key in fours so it is easier to type into Google Authenticator. */
const formatSecret = secret => secret.match(/.{1,4}/g)?.join(' ') ?? secret;

function AuthenticatorSetup({ secret, otpauthUrl }) {
  const [qrCode, setQrCode] = useState('');
  const [copied, setCopied] = useState(false);
  useEffect(() => {
    let cancelled = false;
    QRCode.toDataURL(otpauthUrl, { width: 200, margin: 1 }).then(url => { if (!cancelled) setQrCode(url); }).catch(() => {});
    return () => { cancelled = true; };
  }, [otpauthUrl]);
  const copy = async () => {
    try { await navigator.clipboard.writeText(secret); setCopied(true); setTimeout(() => setCopied(false), 2000); } catch { /* the key stays visible to copy by hand */ }
  };
  return (
    <div className="space-y-4">
      <ol className="list-decimal space-y-1.5 pl-5 text-sm text-muted">
        <li>Install <span className="font-medium text-ink">Google Authenticator</span> on your phone.</li>
        <li>Tap <span className="font-medium text-ink">+</span> then <span className="font-medium text-ink">Scan a QR code</span>.</li>
        <li>Enter the 6-digit code it shows below.</li>
      </ol>
      <div className="mx-auto grid size-[216px] place-items-center rounded-2xl bg-white p-2">
        {qrCode ? <img src={qrCode} alt="QR code to add FaithNova Admin to Google Authenticator" width={200} height={200} /> : <span className="text-xs text-gray-500">Loading QR code…</span>}
      </div>
      <div className="rounded-xl bg-soft p-3">
        <p className="text-xs text-muted">Can’t scan? Choose “Enter a setup key” and type:</p>
        <div className="mt-1 flex items-center justify-between gap-2">
          <code className="font-mono text-sm tracking-wide break-all">{formatSecret(secret)}</code>
          <button type="button" onClick={copy} className="grid size-8 shrink-0 place-items-center rounded-lg text-muted hover:bg-surface hover:text-ink" aria-label="Copy setup key" title="Copy setup key">
            {copied ? <Check size={16} /> : <Copy size={16} />}
          </button>
        </div>
      </div>
    </div>
  );
}

export default function Login() {
  const { login, verifyCode } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordVisible, setPasswordVisible] = useState(false);
  const [error, setError] = useState('');
  const [busy, setBusy] = useState(false);
  const [twoFactor, setTwoFactor] = useState(null);
  const [code, setCode] = useState('');

  const startOver = message => { setTwoFactor(null); setCode(''); setError(message ?? ''); };

  const submitPassword = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    const result = await login(email.trim(), password);
    setBusy(false);
    if (result.success) { setTwoFactor(result); setPassword(''); }
    else setError(result.error);
  };

  const submitCode = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    const result = await verifyCode(twoFactor.challenge, code);
    if (result.success) return;
    setBusy(false); setCode('');
    if (result.expired) startOver(result.error);
    else setError(result.error);
  };

  const settingUp = twoFactor?.step === 'setup';

  return (
    <div className="grid min-h-screen place-items-center px-4 py-8">
      {!twoFactor ? (
        <form onSubmit={submitPassword} className="card w-full max-w-sm space-y-5 p-7">
          <div className="space-y-2 text-center">
            <span className="mx-auto grid size-12 place-items-center rounded-2xl bg-accent text-on-accent"><ShieldCheck /></span>
            <h1 className="text-xl font-semibold">Moderation dashboard</h1>
            <p className="text-sm text-muted">Sign in with a moderator or admin account.</p>
          </div>
          <label className="block">
            <span className="mb-1.5 block text-xs font-medium text-muted">Email address</span>
            <input className="input" type="email" autoComplete="email" placeholder="you@example.com" value={email} onChange={e => setEmail(e.target.value)} required />
          </label>
          <label className="block">
            <span className="mb-1.5 block text-xs font-medium text-muted">Password</span>
            <span className="relative block">
              <input className="input pr-11!" type={passwordVisible ? 'text' : 'password'} autoComplete="current-password" value={password} onChange={e => setPassword(e.target.value)} required />
              <button type="button" onClick={() => setPasswordVisible(visible => !visible)}
                className="absolute inset-y-0 right-1.5 my-auto grid size-8 place-items-center rounded-lg text-muted hover:bg-soft hover:text-ink"
                aria-label={passwordVisible ? 'Hide password' : 'Show password'} title={passwordVisible ? 'Hide password' : 'Show password'}>
                {passwordVisible ? <EyeOff size={17} /> : <Eye size={17} />}
              </button>
            </span>
          </label>
          {error && <p className="rounded-xl bg-danger-soft px-3 py-2 text-sm text-danger" role="alert">{error}</p>}
          <button type="submit" className="btn-primary w-full" disabled={busy}>{busy ? 'Signing in…' : 'Continue'}</button>
        </form>
      ) : (
        <form onSubmit={submitCode} className="card w-full max-w-sm space-y-5 p-7">
          <div className="space-y-2 text-center">
            <span className="mx-auto grid size-12 place-items-center rounded-2xl bg-accent text-on-accent"><Smartphone /></span>
            <h1 className="text-xl font-semibold">{settingUp ? 'Set up Google Authenticator' : 'Enter your authenticator code'}</h1>
            <p className="text-sm text-muted">{settingUp ? 'Staff accounts need a code from your phone every time they sign in.' : 'Open Google Authenticator and enter the 6-digit code for FaithNova Admin.'}</p>
          </div>
          {settingUp && <AuthenticatorSetup secret={twoFactor.secret} otpauthUrl={twoFactor.otpauthUrl} />}
          <label className="block">
            <span className="mb-1.5 block text-xs font-medium text-muted">6-digit code</span>
            <input className="input text-center font-mono text-2xl! tracking-[0.5em]" name="code" inputMode="numeric" autoComplete="one-time-code" pattern="\d{6}" maxLength={6} placeholder="000000"
              value={code} onChange={e => setCode(e.target.value.replace(/\D/g, '').slice(0, 6))} required autoFocus />
          </label>
          {error && <p className="rounded-xl bg-danger-soft px-3 py-2 text-sm text-danger" role="alert">{error}</p>}
          <button type="submit" className="btn-primary w-full" disabled={busy || code.length !== 6}>{busy ? 'Verifying…' : settingUp ? 'Turn on and sign in' : 'Sign in'}</button>
          <button type="button" onClick={() => startOver()} className="mx-auto flex items-center gap-1.5 text-sm text-muted hover:text-ink" disabled={busy}><ArrowLeft size={15} />Use a different account</button>
        </form>
      )}
    </div>
  );
}
