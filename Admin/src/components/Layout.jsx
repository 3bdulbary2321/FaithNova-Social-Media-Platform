import { useCallback, useEffect, useState } from 'react';
import { NavLink, Outlet } from 'react-router-dom';
import { Bell, BookOpen, Flag, LayoutDashboard, LogOut, Menu, ShieldCheck, Sparkles, Users, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import { moderation, TOKEN_KEY } from '../api/client';
import { createEcho, emitRealtime } from '../api/realtime';
import { useLiveRefresh } from '../hooks/useLiveRefresh';
import Avatar from './Avatar';
import ConfirmDialog from './ConfirmDialog';

const NAV = [
  { to: '/', label: 'Overview', icon: LayoutDashboard, end: true },
  { to: '/reports', label: 'Reports', icon: Flag },
  { to: '/ai-moderation', label: 'AI Moderation', icon: Sparkles },
  { to: '/users', label: 'Users', icon: Users },
  { to: '/topics', label: 'Topics', icon: BookOpen, adminOnly: true },
  { to: '/notifications', label: 'Notifications', icon: Bell },
];

export default function Layout() {
  const { user, logout } = useAuth();
  const [unread, setUnread] = useState(0);
  const [menuOpen, setMenuOpen] = useState(false);
  const [confirmingSignOut, setConfirmingSignOut] = useState(false);
  const notify = useToast();

  const refreshUnread = useCallback(() => {
    moderation.notifications({ unread: 1, per_page: 1 }).then(r => setUnread(r.unread_count)).catch(() => {});
  }, []);

  useEffect(() => {
    refreshUnread();
    const timer = setInterval(refreshUnread, 30000);
    return () => clearInterval(timer);
  }, [refreshUnread]);
  useLiveRefresh(refreshUnread, ['notification.created', 'notifications.read']);

  // One live connection for the whole dashboard. Pages subscribe to the updates they show via useLiveRefresh.
  // The 30-second refreshes stay as a safety net in case the connection drops.
  const [live, setLive] = useState('connecting');
  useEffect(() => {
    const echo = createEcho(localStorage.getItem(TOKEN_KEY));
    if (!echo) { setLive('off'); return undefined; }
    echo.private('moderation').listen('.update', message => emitRealtime('moderation', message));
    echo.private(`App.Models.User.${user.id}`).listen('.update', message => emitRealtime('user', message));
    let wasConnected = false;
    echo.connector.pusher.connection.bind('state_change', ({ current }) => {
      setLive(current === 'connected' ? 'live' : 'connecting');
      if (current === 'connected' && wasConnected) emitRealtime('moderation', { type: 'reconnected' });
      if (current === 'connected') wasConnected = true;
    });
    return () => echo.disconnect();
  }, [user.id]);


  const sidebar = (
    <nav className="flex h-full flex-col gap-1 p-4">
      <div className="mb-6 flex items-center gap-2 px-2">
        <span className="grid size-9 place-items-center rounded-xl bg-accent text-on-accent"><ShieldCheck size={18} /></span>
        <div>
          <p className="font-heading text-base font-semibold leading-tight">FaithNova</p>
          <p className="flex items-center gap-1.5 text-xs text-muted" role="status" title={live === 'live' ? 'Changes appear instantly' : live === 'off' ? 'Real-time is not configured; pages refresh every 30 seconds' : 'Trying to reach the real-time server; pages refresh every 30 seconds'}>
            Moderation
            <span className={`inline-block size-1.5 rounded-full ${live === 'live' ? 'bg-success' : live === 'off' ? 'bg-muted' : 'bg-warn'}`} aria-hidden="true" />
            {live === 'live' ? 'Live' : live === 'off' ? 'Live off' : 'Connecting…'}
          </p>
        </div>
      </div>
      {NAV.filter(item => !item.adminOnly || user.is_admin).map(({ to, label, icon: Icon, end }) => (
        <NavLink key={to} to={to} end={end} onClick={() => setMenuOpen(false)}
          className={({ isActive }) => `flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition ${isActive ? 'bg-accent-soft text-accent' : 'text-muted hover:bg-soft hover:text-ink'}`}>
          <Icon size={18} />{label}
          {to === '/notifications' && unread > 0 && <span className="chip ml-auto bg-danger text-on-accent">{unread > 99 ? '99+' : unread}</span>}
        </NavLink>
      ))}
      <div className="mt-auto flex items-center gap-3 rounded-xl border border-line p-3">
        <Avatar user={user} size={34} />
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-semibold">{user.name}</p>
          <p className="text-xs capitalize text-muted">{user.role}</p>
        </div>
        <button type="button" onClick={() => { setMenuOpen(false); setConfirmingSignOut(true); }} className="rounded-lg p-1.5 text-muted hover:bg-soft hover:text-danger" aria-label="Sign out" title="Sign out"><LogOut size={16} /></button>
      </div>
    </nav>
  );

  return (
    <div className="min-h-screen lg:grid lg:grid-cols-[250px_1fr]">
      <aside className="sticky top-0 hidden h-screen border-r border-line bg-surface lg:block">{sidebar}</aside>

      <header className="sticky top-0 z-30 flex items-center justify-between border-b border-line bg-surface px-4 py-3 lg:hidden">
        <span className="font-heading font-semibold">FaithNova Moderation</span>
        <button type="button" onClick={() => setMenuOpen(true)} className="rounded-lg p-1.5 hover:bg-soft" aria-label="Open menu"><Menu size={20} /></button>
      </header>
      {menuOpen && (
        <div className="fixed inset-0 z-40 bg-black/40 lg:hidden" onClick={() => setMenuOpen(false)}>
          <aside className="h-full w-64 bg-surface" onClick={e => e.stopPropagation()}>
            <button type="button" onClick={() => setMenuOpen(false)} className="absolute left-56 top-4 rounded-lg bg-surface p-1.5" aria-label="Close menu"><X size={18} /></button>
            {sidebar}
          </aside>
        </div>
      )}

      <main className="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
        <Outlet context={{ notify, refreshUnread }} />
        {confirmingSignOut && <ConfirmDialog tone="neutral" title="Sign out?" confirmLabel="Sign out" busyLabel="Signing out…"
          message="You’ll need your password and a new Google Authenticator code to sign back in to the moderation dashboard."
          onConfirm={logout} onClose={() => setConfirmingSignOut(false)} />}
      </main>
    </div>
  );
}

export function PageHeader({ title, subtitle, actions }) {
  return (
    <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 className="text-2xl font-semibold">{title}</h1>
        {subtitle && <p className="mt-0.5 text-sm text-muted">{subtitle}</p>}
      </div>
      {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
    </div>
  );
}
