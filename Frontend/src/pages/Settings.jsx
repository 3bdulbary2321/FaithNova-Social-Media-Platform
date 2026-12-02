import { useCallback, useEffect, useState } from 'react';
import { Link, NavLink, Navigate, useParams } from 'react-router-dom';
import { UserRound, ShieldCheck, Bell, Palette, Mail, KeyRound, MonitorSmartphone, Trash2, Sun, Moon, Laptop, ChevronRight, ArrowUpRight } from 'lucide-react';
import api from '../api/axios';
import { useAuth } from '../context/AuthContext';
import { useTheme } from '../context/ThemeContext';
import Avatar from '../components/Avatar';
import ConfirmDialog from '../components/ConfirmDialog';
import { requestError } from '../api/errors';
import { ChangeEmailDialog, ChangePasswordDialog, DeleteAccountDialog } from '../components/SecurityDialogs';

const SECTIONS = [
  { id: 'profile', label: 'Profile', icon: UserRound, description: 'How you appear to the community.' },
  { id: 'account', label: 'Account & security', icon: ShieldCheck, description: 'Email, password, signed-in devices and your account.' },
  { id: 'notifications', label: 'Notifications', icon: Bell, description: 'Choose what you want to hear about.' },
  { id: 'appearance', label: 'Appearance', icon: Palette, description: 'Light, dark, or match your device.' },
];

const NOTIFICATION_OPTIONS = [
  { kind: 'comment', label: 'Comments on your posts', hint: 'When someone joins the discussion on something you published.' },
  { kind: 'reply', label: 'Replies to your comments', hint: 'When someone answers a comment you wrote.' },
  { kind: 'reaction', label: 'Reactions to your posts', hint: 'Likes and “insightful” marks on your posts.' },
  { kind: 'comment_like', label: 'Likes on your comments', hint: 'When someone likes one of your comments.' },
  { kind: 'follow', label: 'New followers', hint: 'When someone starts following you.' },
];

const THEMES = [
  { value: 'light', label: 'Light', icon: Sun },
  { value: 'dark', label: 'Dark', icon: Moon },
  { value: 'system', label: 'Match device', icon: Laptop },
];

const relativeTime = iso => {
  if (!iso) return 'Not used yet';
  const minutes = Math.round((new Date(iso).getTime() - Date.now()) / 60000);
  const format = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
  if (Math.abs(minutes) < 60) return format.format(minutes, 'minute');
  if (Math.abs(minutes) < 1440) return format.format(Math.round(minutes / 60), 'hour');
  return format.format(Math.round(minutes / 1440), 'day');
};
const longDate = iso => (iso ? new Date(iso).toLocaleDateString('en-US', { day: 'numeric', month: 'short', year: 'numeric' }) : '');

function SettingsCard({ title, description, children, tone }) {
  return <section className={`settings-card${tone ? ` settings-card-${tone}` : ''}`}>
    <header><h2>{title}</h2>{description && <p>{description}</p>}</header>
    {children}
  </section>;
}

function ProfileSettings() {
  const { user, updateProfile } = useAuth();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [preview, setPreview] = useState('');
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const save = async event => {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    if (!data.get('avatar')?.size) data.delete('avatar');
    setBusy(true); setError('');
    try {
      const result = await updateProfile(data);
      if (result.success) setPreview('');
      else setError(result.error);
    } finally { setBusy(false); }
  };

  return <SettingsCard title="Public profile" description="This information appears on your profile and next to your posts.">
    <form key={user.id} className="editor-form" onSubmit={save}>
      <div className="settings-avatar">
        <Avatar src={preview || user.avatar} name={user.name} />
        <label className="button">Change photo<input name="avatar" type="file" accept="image/jpeg,image/png,image/webp" className="visually-hidden" onChange={event => { const file = event.target.files?.[0]; setPreview(file ? URL.createObjectURL(file) : ''); }} /></label>
        <small>JPG, PNG or WebP, up to 2 MB.</small>
      </div>
      <div className="settings-grid">
        <label>Full name<input name="name" defaultValue={user.name} autoComplete="name" maxLength={100} required /></label>
        <label>Username<div className="username-field"><span aria-hidden="true">@</span><input name="username" defaultValue={user.username} autoComplete="username" pattern="[a-zA-Z0-9_\-]+" minLength={3} maxLength={30} required /></div><small>Your profile link: /profile/{user.username}</small></label>
      </div>
      <label>Institution <span className="optional">Optional</span><input name="institution" defaultValue={user.institutionName} autoComplete="organization" maxLength={150} placeholder="University or organization" /></label>
      <label>About you<textarea name="bio" defaultValue={user.bio} rows={4} maxLength={1000} placeholder="Your field, interests, or what brings you to FaithNova." /></label>
      {error && <p className="form-error" role="alert">{error}</p>}
      <div className="settings-actions"><Link to="/profile" className="text-button">View your profile <ArrowUpRight size={14} /></Link><button className="button primary" disabled={busy}>{busy ? 'Saving…' : 'Save changes'}</button></div>
    </form>
  </SettingsCard>;
}

function SessionsCard() {
  const { showToast } = useAuth();
  const [sessions, setSessions] = useState(null);
  const [failed, setFailed] = useState(false);
  const [confirmingAll, setConfirmingAll] = useState(false);
  const [busyId, setBusyId] = useState(null);

  const load = useCallback(async () => {
    setFailed(false);
    try { const { data } = await api.get('/user/sessions'); setSessions(data.sessions); }
    catch { setFailed(true); }
  }, []);
  useEffect(() => { load(); }, [load]);

  const others = (sessions || []).filter(session => !session.is_current);
  const signOutOne = async session => {
    setBusyId(session.id);
    try { await api.delete(`/user/sessions/${session.id}`); showToast('That device has been signed out.'); }
    catch (failure) { showToast(requestError(failure, 'Could not sign out that device.'), { type: 'error' }); }
    finally { setBusyId(null); load(); }
  };
  const signOutOthers = async () => {
    try {
      const { data } = await api.delete('/user/sessions/others');
      showToast(data.message);
    } catch (failure) { throw new Error(requestError(failure, 'Could not sign out your other devices.')); }
    load();
  };

  return <SettingsCard title="Where you’re signed in" description="Sign out of any device you don’t recognise or no longer use.">
    {failed && <p className="form-error" role="alert">Your devices didn’t load. <button className="text-button" onClick={load}>Try again</button></p>}
    {!sessions && !failed && <p className="settings-hint" role="status">Loading your devices…</p>}
    {sessions && <ul className="session-list">
      {sessions.map(session => <li key={session.id}>
        <MonitorSmartphone size={20} />
        <div><strong>{session.label}{session.is_current && <span className="session-badge">This device</span>}</strong><small>Signed in {longDate(session.created_at)} · Active {session.is_current ? 'now' : relativeTime(session.last_used_at)}</small></div>
        {!session.is_current && <button className="button" disabled={busyId === session.id} onClick={() => signOutOne(session)}>{busyId === session.id ? 'Signing out…' : 'Sign out'}</button>}
      </li>)}
    </ul>}
    {others.length > 0 && <div className="settings-actions"><span /><button className="button" onClick={() => setConfirmingAll(true)}>Sign out all other devices</button></div>}
    <ConfirmDialog open={confirmingAll} onClose={() => setConfirmingAll(false)} onConfirm={signOutOthers} tone="neutral"
      title="Sign out other devices?" message={`You’ll stay signed in here, but ${others.length === 1 ? 'the other device' : `the other ${others.length} devices`} will need to sign in again.`}
      confirmLabel="Sign out others" busyLabel="Signing out…" />
  </SettingsCard>;
}

function AccountSettings() {
  const { user } = useAuth();
  const [dialog, setDialog] = useState(null);
  const close = () => setDialog(null);
  const isAdmin = user.rawRole === 'admin';

  return <>
    <SettingsCard title="Sign-in details" description="Changes here are confirmed with a 6-digit code we email to you.">
      <div className="settings-rows">
        <button type="button" className="settings-row" onClick={() => setDialog('email')}><Mail size={20} /><div><strong>Email address</strong><small>{user.email}</small></div><ChevronRight size={18} /></button>
        <button type="button" className="settings-row" onClick={() => setDialog('password')}><KeyRound size={20} /><div><strong>Password</strong><small>{user.has_google_sign_in ? 'Google sign-in is connected. Set a password to also sign in with email.' : 'Change the password you sign in with.'}</small></div><ChevronRight size={18} /></button>
      </div>
    </SettingsCard>
    <SessionsCard />
    <SettingsCard title="Delete account" tone="danger" description="Permanently remove your account, profile and everything you’ve shared. This can’t be undone.">
      {isAdmin
        ? <p className="settings-hint">Administrator accounts can’t be deleted from settings. Ask another administrator to remove the account.</p>
        : <div className="settings-actions"><span /><button className="button danger" onClick={() => setDialog('delete')}><Trash2 size={16} />Delete my account</button></div>}
    </SettingsCard>
    <ChangeEmailDialog open={dialog === 'email'} onClose={close} />
    <ChangePasswordDialog open={dialog === 'password'} onClose={close} />
    <DeleteAccountDialog open={dialog === 'delete'} onClose={close} />
  </>;
}

function NotificationSettings() {
  const { user, patchUser, showToast } = useAuth();
  const preferences = user.notification_preferences || {};
  const [saving, setSaving] = useState(null);

  const toggle = async (kind, enabled) => {
    const previous = preferences;
    patchUser({ notification_preferences: { ...preferences, [kind]: enabled } });
    setSaving(kind);
    try {
      const { data } = await api.put('/user/notification-preferences', { preferences: { [kind]: enabled } });
      patchUser({ notification_preferences: data.notification_preferences });
    } catch (failure) {
      patchUser({ notification_preferences: previous });
      showToast(requestError(failure, 'Could not save that setting. Please try again.'), { type: 'error' });
    } finally { setSaving(null); }
  };

  return <SettingsCard title="Community activity" description="Pick what appears in your notifications. Messages from the moderation team are always delivered.">
    <div className="settings-rows">
      {NOTIFICATION_OPTIONS.map(option => {
        const enabled = preferences[option.kind] !== false;
        return <label key={option.kind} className="settings-row switch-row">
          <div><strong>{option.label}</strong><small>{option.hint}</small></div>
          <input type="checkbox" role="switch" className="switch" checked={enabled} disabled={saving === option.kind} onChange={event => toggle(option.kind, event.target.checked)} />
        </label>;
      })}
    </div>
  </SettingsCard>;
}

function AppearanceSettings() {
  const { preference, setPreference } = useTheme();
  return <SettingsCard title="Theme" description="Saved on this browser.">
    <div className="theme-options" role="radiogroup" aria-label="Theme">
      {THEMES.map(({ value, label, icon: Icon }) => <label key={value} className={`theme-option${preference === value ? ' selected' : ''}`}>
        <input type="radio" name="theme" value={value} checked={preference === value} onChange={() => setPreference(value)} className="visually-hidden" />
        <span className={`theme-preview theme-preview-${value}`} aria-hidden="true"><Icon size={20} /></span>
        <span>{label}</span>
      </label>)}
    </div>
  </SettingsCard>;
}

const PANELS = { profile: ProfileSettings, account: AccountSettings, notifications: NotificationSettings, appearance: AppearanceSettings };

export default function Settings() {
  const { section = 'profile' } = useParams();
  const { user } = useAuth();
  const active = SECTIONS.find(item => item.id === section);
  if (!active) return <Navigate to="/settings" replace />;
  const Panel = PANELS[active.id];

  return <div className="settings-page">
    <div className="page-heading"><div><p className="eyebrow">Your account</p><h1>Settings</h1></div></div>
    <div className="settings-layout">
      <nav className="settings-nav" aria-label="Settings sections">
        <div className="settings-identity"><Avatar src={user.avatar} name={user.name} /><div><strong>{user.name}</strong><small>{user.handle}</small></div></div>
        {SECTIONS.map(({ id, label, icon: Icon }) => <NavLink key={id} to={id === 'profile' ? '/settings' : `/settings/${id}`} end className={({ isActive }) => `nav-item${isActive ? ' active' : ''}`}><Icon size={18} /><span>{label}</span></NavLink>)}
      </nav>
      <div className="settings-content">
        <header className="settings-section-heading"><h2>{active.label}</h2><p>{active.description}</p></header>
        <Panel />
      </div>
    </div>
  </div>;
}
