import Avatar from '../components/Avatar';
import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Building2, Calendar, Edit3, Share2, FileText, Users, UserPlus, UserCheck, Settings } from 'lucide-react';
import api from '../api/axios';
import { normalizePost, normalizeUser } from '../api/normalizer';
import { useAuth } from '../context/AuthContext';
import { useRealtime } from '../hooks/useRealtime';
import PostCard from '../components/PostCard';
import Dialog from '../components/Dialog';

const plural = (count, word) => `${count} ${count === 1 ? word : `${word}s`}`;

export default function UserProfile() {
  const { handle } = useParams();
  const { user: currentUser, updateProfile, showToast, isAuthenticated, requireAuth } = useAuth();
  const username = (handle || currentUser.username || '').toLowerCase();
  const ownProfile = Boolean(currentUser.username) && username === currentUser.username.toLowerCase();
  const [profile, setProfile] = useState(null);
  const [status, setStatus] = useState('loading');
  const [following, setFollowing] = useState(false);
  const [followBusy, setFollowBusy] = useState(false);
  const [editing, setEditing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [tab, setTab] = useState('posts');

  const load = useCallback(async () => {
    if (!username) { setStatus('missing'); return; }
    setStatus('loading');
    try {
      const { data } = await api.get(`/users/${encodeURIComponent(username)}`);
      setProfile({ user: normalizeUser(data.user), stats: data.stats || {}, posts: (data.posts || []).map(normalizePost) });
      setFollowing(Boolean(data.is_following));
      setStatus('ready');
    } catch (failure) {
      setStatus(failure.response?.status === 404 ? 'missing' : 'error');
    }
  }, [username]);

  useEffect(() => { load(); }, [load, isAuthenticated]);

  // Keep counts and posts current while the profile is open.
  useRealtime(({ type, payload }) => {
    const profileId = profile?.user.id;
    if (!profileId) return;
    const patchPost = patch => setProfile(prev => ({ ...prev, posts: prev.posts.map(post => (post.id === payload.post_id ? patch(post) : post)) }));
    if (type === 'user.follows') {
      if (payload.user_id === profileId && payload.follower_id === currentUser.id) load();
      else if (payload.user_id === profileId) setProfile(prev => ({ ...prev, stats: { ...prev.stats, followers_count: payload.followers_count } }));
      else if (payload.follower_id === profileId) setProfile(prev => ({ ...prev, stats: { ...prev.stats, following_count: payload.following_count } }));
    } else if (type.startsWith('post.') && type !== 'post.reacted' && payload.author_id === profileId) load();
    else if (type === 'user.updated' && payload.user_id === profileId) load();
    else if (type === 'post.reacted') patchPost(post => ({ ...post, stats: { ...post.stats, likes: payload.likes_count, insightfuls: payload.insightfuls_count } }));
    else if (type === 'comment.changed') patchPost(post => ({ ...post, stats: { ...post.stats, commentsCount: payload.comments_count } }));
  });

  if (status === 'loading' && !profile) return <div className="empty-state" role="status"><p>Loading profile…</p></div>;
  if (status === 'missing') return <div className="empty-state"><h1>Profile not found</h1><p>This person’s profile is not available.</p><Link to="/" className="button primary">Back to community</Link></div>;
  if (status === 'error') return <div className="empty-state" role="alert"><h1>Profile didn’t load</h1><p>Check your connection and try again.</p><button className="button primary" onClick={load}>Try again</button></div>;

  const user = ownProfile ? { ...profile.user, ...currentUser } : profile.user;
  const { stats } = profile;
  const visible = tab === 'media' ? profile.posts.filter(post => post.media) : profile.posts;

  const share = async () => {
    if (!requireAuth()) return;
    try { await navigator.clipboard.writeText(`${window.location.origin}/profile/${user.username}`); showToast('Profile link copied to your clipboard.'); }
    catch { showToast('Could not copy the link. Please copy the page address.', { type: 'error' }); }
  };
  const toggleFollow = async () => {
    if (!requireAuth()) return;
    setFollowBusy(true);
    try {
      const { data } = await api.post(`/users/${user.id}/follow`);
      setFollowing(data.following);
      showToast(data.following ? `You’re now following ${user.name}.` : `You unfollowed ${user.name}.`, data.following ? {} : { type: 'info' });
      setProfile(prev => ({ ...prev, stats: { ...prev.stats, followers_count: data.followers_count } }));
    } catch (failure) {
      showToast(failure.response?.data?.message || 'Could not update follow. Please try again.', { type: 'error' });
    } finally { setFollowBusy(false); }
  };
  const save = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    const data = new FormData(event.currentTarget);
    const avatar = data.get('avatar');
    if (!avatar?.size) data.delete('avatar');
    try {
      const result = await updateProfile(data);
      if (result.success) { setEditing(false); load(); }
      else setError(result.error);
    } catch { setError('Could not save your profile. Please try again.'); }
    finally { setBusy(false); }
  };

  return <div className="profile-page">
    <div className="page-heading"><div><p className="eyebrow">The people behind the ideas</p><h1>{ownProfile ? 'Your profile' : 'Community profile'}</h1></div></div>
    <section className="profile-card"><div className="profile-cover" /><div className="profile-info">
      <div className="profile-top"><Avatar src={user.avatar} name={user.name} /><div>
        <button className="button" onClick={share} aria-label="Share profile"><Share2 size={16} /></button>
        {ownProfile
          ? <><Link to="/settings" className="button" aria-label="Settings"><Settings size={16} /></Link><button className="button primary" onClick={() => setEditing(true)}><Edit3 size={15} />Edit profile</button></>
          : <button className={`button ${following ? '' : 'primary'}`} disabled={followBusy} aria-pressed={following} onClick={toggleFollow}>{following ? <><UserCheck size={15} />Following</> : <><UserPlus size={15} />Follow</>}</button>}
      </div></div>
      <h1>{user.name}</h1>
      <p className="profile-handle">{user.handle} · {user.roleBadge}</p>
      {user.bio && <p className="profile-bio">{user.bio}</p>}
      <div className="profile-meta">
        {user.institution && <span><Building2 size={15} />{user.institution}</span>}
        {user.joinedDate && <span><Calendar size={15} />{user.joinedDate}</span>}
        <span><FileText size={15} />{plural(stats.published_posts_count ?? profile.posts.length, 'post')}</span>
        <span><Users size={15} />{plural(stats.followers_count ?? 0, 'follower')} · {stats.following_count ?? 0} following</span>
      </div>
    </div></section>
    <section className="profile-feed">
      <div className="category-pills" role="group" aria-label="Profile content"><button className={tab === 'posts' ? 'selected' : ''} aria-pressed={tab === 'posts'} onClick={() => setTab('posts')}>Published posts</button><button className={tab === 'media' ? 'selected' : ''} aria-pressed={tab === 'media'} onClick={() => setTab('media')}>Posts with media</button></div>
      {visible.length
        ? <div className="post-list">{visible.map(post => <PostCard key={post.id} post={post} />)}</div>
        : <div className="empty-state"><FileText size={30} /><h3>{tab === 'media' ? 'No media shared yet' : 'No posts just yet'}</h3><p>{ownProfile ? 'Your contributions will appear here when you publish.' : 'Check back for new ideas from this member.'}</p></div>}
    </section>
    <Dialog open={editing && ownProfile} onClose={() => setEditing(false)} title="Edit your profile" description="Let the community get to know you." busy={busy}><form key={currentUser.id || currentUser.handle} className="editor-form" onSubmit={save}><label>Full name<input name="name" defaultValue={currentUser.name} required maxLength={100} /></label><label>About you<textarea name="bio" defaultValue={currentUser.bio} rows={4} /></label><label>Profile photo<input name="avatar" type="file" accept="image/*" /></label>{error && <p className="form-error" role="alert">{error}</p>}<div className="dialog-actions"><button type="button" className="button" disabled={busy} onClick={() => setEditing(false)}>Cancel</button><button className="button primary" disabled={busy}>{busy ? 'Saving…' : 'Save changes'}</button></div></form></Dialog>
  </div>;
}
