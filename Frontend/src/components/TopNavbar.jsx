import Avatar from './Avatar';
import { useState, useRef, useEffect } from 'react';
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom';
import { Orbit, Search, Bell, Sun, Moon, Menu, X, Plus, User, Bookmark, LogOut, LogIn, Settings } from 'lucide-react';
import { useTheme } from '../context/ThemeContext';
import { useAuth } from '../context/AuthContext';
import ConfirmDialog from './ConfirmDialog';

export default function TopNavbar({ onToggleMobileNav, isMobileNavOpen }) {
  const { isDark, toggleTheme } = useTheme();
  const { user, notifications, unreadCount, markAllNotificationsAsRead, openCreateModal, logout, isAuthenticated, requireAuth } = useAuth();
  const [confirmingLogout, setConfirmingLogout] = useState(false);
  const navigate = useNavigate();
  const location = useLocation();
  const [params] = useSearchParams();
  const [query, setQuery] = useState(params.get('q') || '');
  const [popover, setPopover] = useState(null);
  const searchRef = useRef(null);
  const actionsRef = useRef(null);
  // Follow the address bar (back/forward, tag links) without undoing what is being typed, e.g. a trailing space.
  useEffect(() => {
    const fromUrl = params.get('q') || '';
    setQuery(current => (current.trim() === fromUrl.trim() ? current : fromUrl));
  }, [params]);
  // Live search: results update as you type, after a short pause.
  useEffect(() => {
    const term = query.trim();
    const onHome = location.pathname === '/';
    if (term === (params.get('q') || '').trim() && (onHome || !term)) return undefined;
    const timer = setTimeout(() => {
      if (!term) {
        if (onHome) { const next = new URLSearchParams(params); next.delete('q'); navigate({ pathname: '/', search: next.toString() }, { replace: true }); }
        return;
      }
      const next = onHome ? new URLSearchParams(params) : new URLSearchParams();
      next.set('q', term);
      navigate({ pathname: '/', search: next.toString() }, { replace: onHome });
    }, 250);
    return () => clearTimeout(timer);
  }, [query]); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    const handleKey = event => {
      if ((event.metaKey || event.ctrlKey) && event.key === 'k') { event.preventDefault(); searchRef.current?.focus(); }
      if (event.key === 'Escape') setPopover(null);
    };
    const handleOutside = event => { if (!actionsRef.current?.contains(event.target)) setPopover(null); };
    document.addEventListener('keydown', handleKey);
    document.addEventListener('pointerdown', handleOutside);
    return () => { document.removeEventListener('keydown', handleKey); document.removeEventListener('pointerdown', handleOutside); };
  }, []);
  const search = event => {
    event.preventDefault();
    navigate(query.trim() ? `/?q=${encodeURIComponent(query.trim())}` : '/');
    setPopover(null);
  };
  return (
    <header className="topbar">
      <div className="topbar-inner">
        <div className="brand-group"><button className="icon-button mobile-menu" onClick={onToggleMobileNav} aria-label="Open navigation" aria-expanded={isMobileNavOpen}>{isMobileNavOpen ? <X /> : <Menu />}</button><Link to="/" className="brand" aria-label="FaithNova home"><span className="brand-mark"><Orbit size={25} /></span><span>Faith<span className="brand-accent">Nova</span><small>A meeting of curious minds</small></span></Link></div>
        <form className="global-search" role="search" onSubmit={search}><Search size={18} /><input ref={searchRef} type="search" aria-label="Search discussions" placeholder="Search ideas, topics, or people…" value={query} onChange={e => setQuery(e.target.value)} /><button type="submit" aria-label="Submit search"><span className="search-hint">Search</span><Search size={16} className="mobile-search-icon" /></button></form>
        <div className="topbar-actions" ref={actionsRef}>
          <button className="button primary topbar-create" onClick={openCreateModal}><Plus size={17} />Create post</button>
          <button className="icon-button" onClick={toggleTheme} aria-label={isDark ? 'Switch to light mode' : 'Switch to dark mode'} title={isDark ? 'Light mode' : 'Dark mode'}>{isDark ? <Sun size={19} /> : <Moon size={19} />}</button>
          <div className="popover-anchor"><button className="icon-button notification-button" onClick={() => { if (requireAuth()) setPopover(popover === 'notifications' ? null : 'notifications'); }} aria-label={`Notifications, ${unreadCount} unread`} aria-expanded={popover === 'notifications'}><Bell size={19} />{unreadCount > 0 && <span className="notification-dot" />}</button>
            {popover === 'notifications' && <section className="popover notifications-panel" aria-label="Notifications"><div className="popover-heading"><h2>Notifications</h2><button className="text-button" onClick={markAllNotificationsAsRead}>Mark all read</button></div><div className="notification-list">{notifications.length ? notifications.map(item => {
              const content = <><Avatar src={item.sender?.avatar} name={item.sender?.name || 'FaithNova team'} /><div><p><strong>{item.title}</strong></p>{item.body && <p dir="auto">{item.body}</p>}<small>{item.sender?.name ? `${item.sender.name} · ` : ''}{item.time}</small></div></>;
              const className = `notification-item ${item.isUnread ? 'unread' : ''}`;
              return item.link
                ? <Link key={item.id} to={item.link} className={className} onClick={() => setPopover(null)}>{content}</Link>
                : <div key={item.id} className={className}>{content}</div>;
            }) : null}</div></section>}
          </div>
          {isAuthenticated
            ? <div className="popover-anchor"><button className="icon-button account-button" aria-label="Account menu" aria-expanded={popover === 'profile'} onClick={() => setPopover(popover === 'profile' ? null : 'profile')}><Avatar src={user.avatar} name={user.name} /></button>
              {popover === 'profile' && <div className="popover account-panel"><p className="eyebrow">{user.name}</p><Link to="/profile" onClick={() => setPopover(null)}><User size={17} />Your profile</Link><Link to="/saved" onClick={() => setPopover(null)}><Bookmark size={17} />Saved posts</Link><Link to="/settings" onClick={() => setPopover(null)}><Settings size={17} />Settings</Link><button onClick={() => { setConfirmingLogout(true); setPopover(null); }}><LogOut size={17} />Sign out</button></div>}
            </div>
            : <Link to="/login" className="button primary topbar-login"><LogIn size={17} />Log in</Link>}
        </div>
      </div>
      <ConfirmDialog open={confirmingLogout} onClose={() => setConfirmingLogout(false)} onConfirm={async () => { await logout(); navigate('/', { replace: true }); }} tone="neutral"
        title="Sign out?" message="You’ll need to sign in again to post, comment, or see your notifications." confirmLabel="Sign out" busyLabel="Signing out…" />
    </header>
  );
}
