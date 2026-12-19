import React, { createContext, useContext, useState, useEffect, useCallback, useRef } from 'react';
import api from '../api/axios';
import { normalizePost, normalizeUser } from '../api/normalizer';
import { createEcho, emitRealtime } from '../api/realtime';

const AuthContext = createContext();
const guestUser = { name: 'Guest', handle: '', avatar: '', id: null };
const FEED_PAGE_SIZE = 50;

/** Shape a Laravel database notification for the notification panel. */
const normalizeNotification = item => ({
  id: item.id,
  kind: item.kind,
  title: item.title,
  body: item.body,
  sender: item.data?.sender || null,
  // Where the notification leads: the post it is about, or the follower's profile.
  link: item.data?.post_id ? `/post/${item.data.post_id}${item.data.comment_id ? '#discussion' : ''}` : item.data?.username ? `/profile/${item.data.username}` : null,
  isUnread: !item.read,
  time: item.created_at_human || '',
});

export function AuthProvider({ children }) {
  // Load stored token and user from localStorage
  const [token, setToken] = useState(() => localStorage.getItem('faithnova_token') || null);
  const [user, setUser] = useState(() => {
    try {
      const saved = localStorage.getItem('faithnova_token') && localStorage.getItem('faithnova_user');
      const cached = saved ? JSON.parse(saved) : null;
      return cached?.id ? cached : guestUser;
    } catch {
      return guestUser;
    }
  });

  const [isLoadingAuth, setIsLoadingAuth] = useState(true);
  const [notifications, setNotifications] = useState([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [savedPosts, setSavedPosts] = useState([]);
  const bookmarkedIds = savedPosts.map(post => post.id);

  // Feed state, loaded from the API only
  const [posts, setPosts] = useState([]);
  const [isLoadingPosts, setIsLoadingPosts] = useState(true);
  const [postsError, setPostsError] = useState('');
  const [feedPage, setFeedPage] = useState({ current: 0, last: 0 });
  const [categories, setCategories] = useState([]);

  // Global Create Post Modal State
  const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
  const [toasts, setToasts] = useState([]);
  const toastSequence = useRef(0);

  const [isAuthDialogOpen, setIsAuthDialogOpen] = useState(false);
  const openAuthDialog = useCallback(() => setIsAuthDialogOpen(true), []);
  const closeAuthDialog = useCallback(() => setIsAuthDialogOpen(false), []);

  const isAuthenticated = Boolean(token && user?.id);
  const requireAuth = () => {
    if (isAuthenticated && localStorage.getItem('faithnova_token') === token) return true;
    openAuthDialog();
    return false;
  };

  useEffect(() => {
    const resetSession = () => {
      setToken(null); setUser(guestUser); setSavedPosts([]); setNotifications([]); setUnreadCount(0);
      setIsCreateModalOpen(false);
    };
    const sync = event => {
      if (event.key === 'faithnova_token' || event.key === null) {
        const stored = localStorage.getItem('faithnova_token');
        if (!stored) resetSession();
        else setToken(stored);
      }
    };
    // A stored token the server no longer accepts: quietly continue as a guest. The sign-in prompt only
    // appears when the guest actually tries to do something that needs an account.
    window.addEventListener('faithnova_auth_expired', resetSession);
    window.addEventListener('storage', sync);
    return () => {
      window.removeEventListener('faithnova_auth_expired', resetSession);
      window.removeEventListener('storage', sync);
    };
  }, []);

  /**
   * Show a toast in the bottom-left corner. Options: type ('success' | 'error' | 'info') and
   * action ({ label, to } to open a page, or { label, onClick } e.g. "Undo"). At most three show at once.
   */
  const showToast = useCallback((message, { type = 'success', action } = {}) => {
    toastSequence.current += 1;
    const id = toastSequence.current;
    setToasts(current => [...current.filter(toast => toast.message !== message), { id, message, type, action }].slice(-3));
    return id;
  }, []);
  const dismissToast = useCallback(id => setToasts(current => current.filter(toast => toast.id !== id)), []);

  // Fetch current user from /auth/me on mount if token exists
  useEffect(() => {
    let active = true;
    const checkAuth = async () => {
      const storedToken = localStorage.getItem('faithnova_token');
      if (!storedToken) {
        setIsLoadingAuth(false);
        return;
      }

      try {
        const response = await api.get('/auth/me');
        if (active && localStorage.getItem('faithnova_token') === storedToken && response.data?.user) {
          const authUser = normalizeUser(response.data.user);
          setUser(authUser);
          localStorage.setItem('faithnova_user', JSON.stringify(authUser));
        }
      } catch (err) {
        console.warn('Authentication token expired or unreachable, continuing with guest/cached session.');
      } finally {
        if (active) setIsLoadingAuth(false);
      }
    };

    checkAuth();
    return () => { active = false; };
  }, [token]);

  // Notifications from moderators (content removed, report outcomes, announcements).
  const fetchNotifications = useCallback(async () => {
    try {
      const { data } = await api.get('/notifications', { params: { per_page: 30 } });
      setNotifications((data.data?.data || []).map(normalizeNotification));
      setUnreadCount(data.unread_count ?? 0);
    } catch {
      // Keep what is already shown; the next refresh tries again.
    }
  }, []);

  // The member's saved posts, kept on the server so they survive reloads and other devices.
  const fetchSavedPosts = useCallback(async () => {
    try {
      const { data } = await api.get('/bookmarks');
      setSavedPosts((data.data || []).map(normalizePost));
    } catch {
      // Keep the current list; saving and removing still go straight to the server.
    }
  }, []);

  // While a signed-in member has the platform open and in view, refresh notifications every minute.
  // Each refresh is an authenticated request, which is also what keeps them listed as active on the
  // moderation dashboard.
  useEffect(() => {
    if (!token) return undefined;
    fetchNotifications();
    fetchSavedPosts();
    const refresh = () => {
      if (document.visibilityState === 'visible' && localStorage.getItem('faithnova_token') === token) fetchNotifications();
    };
    const interval = setInterval(refresh, 60000);
    document.addEventListener('visibilitychange', refresh);
    return () => {
      clearInterval(interval);
      document.removeEventListener('visibilitychange', refresh);
    };
  }, [token, fetchNotifications, fetchSavedPosts]);

  // Fetch categories from Laravel API
  const fetchCategories = useCallback(async () => {
    try {
      const res = await api.get('/categories');
      if (res.data && res.data.data) {
        setCategories(res.data.data);
      }
    } catch (err) {
      console.warn('Could not load categories from the API.');
    }
  }, []);

  // Fetch published posts from the API. Page 1 replaces the feed; later pages are appended.
  const fetchPosts = useCallback(async (page = 1) => {
    setIsLoadingPosts(true);
    setPostsError('');
    try {
      const { data } = await api.get('/posts', { params: { page, per_page: FEED_PAGE_SIZE } });
      const pageData = data.data || {};
      const loaded = (pageData.data || []).map(normalizePost);
      setPosts(prev => (page === 1 ? loaded : [...prev, ...loaded.filter(post => !prev.some(p => p.id === post.id))]));
      setFeedPage({ current: pageData.meta?.current_page ?? page, last: pageData.meta?.last_page ?? page });
    } catch {
      setPostsError('We couldn’t load discussions. Check your connection and try again.');
    } finally {
      setIsLoadingPosts(false);
    }
  }, []);

  const hasMorePosts = feedPage.current < feedPage.last;
  const loadMorePosts = () => { if (!isLoadingPosts && hasMorePosts) fetchPosts(feedPage.current + 1); };

  // Initial load of categories and posts
  useEffect(() => {
    fetchCategories();
    fetchPosts();
  }, [fetchCategories, fetchPosts]);

  // Live updates from Reverb. Everyone follows the public feed; signed-in members also get their
  // private channel (notifications, saved posts, account changes). Each update is applied to the
  // shared state here and re-dispatched as a window event for pages that show their own data.
  const latest = useRef({ posts, savedPosts, showToast });
  useEffect(() => { latest.current = { posts, savedPosts, showToast }; });
  const loadedPosts = () => [...latest.current.posts, ...latest.current.savedPosts];

  useEffect(() => {
    const echo = createEcho(token);
    if (!echo) return undefined;

    const replacePost = fresh => list => list.map(p => (p.id === fresh.id ? { ...fresh, user_reaction: fresh.user_reaction ?? p.user_reaction } : p));
    const refreshPost = async (postId, { addToFeed = false } = {}) => {
      try {
        const { data } = await api.get(`/posts/${postId}`);
        const fresh = normalizePost(data.data);
        setPosts(prev => (prev.some(p => p.id === fresh.id) ? replacePost(fresh)(prev) : addToFeed ? [fresh, ...prev] : prev));
        setSavedPosts(replacePost(fresh));
      } catch {
        // The post is no longer visible (removed or held for review).
        setPosts(prev => prev.filter(p => p.id !== postId));
        setSavedPosts(prev => prev.filter(p => p.id !== postId));
      }
    };
    const patchPost = (postId, patch) => {
      const apply = list => list.map(p => (p.id === postId ? patch(p) : p));
      setPosts(apply);
      setSavedPosts(apply);
    };

    const onFeed = message => {
      const { type, payload = {} } = message;
      emitRealtime('feed', message);
      if (type === 'post.published') refreshPost(payload.post_id, { addToFeed: true });
      else if (type === 'post.updated' && loadedPosts().some(p => p.id === payload.post_id)) refreshPost(payload.post_id);
      else if (type === 'post.removed') {
        setPosts(prev => prev.filter(p => p.id !== payload.post_id));
        setSavedPosts(prev => prev.filter(p => p.id !== payload.post_id));
      } else if (type === 'post.reacted') {
        patchPost(payload.post_id, p => ({ ...p, stats: { ...p.stats, likes: payload.likes_count, insightfuls: payload.insightfuls_count } }));
      } else if (type === 'comment.changed') {
        patchPost(payload.post_id, p => ({ ...p, stats: { ...p.stats, commentsCount: payload.comments_count } }));
      } else if (type === 'categories.changed') {
        // An admin added, renamed or removed a topic: refresh the sidebar's topic list.
        fetchCategories();
      } else if (type === 'user.updated') {
        new Set(loadedPosts().filter(p => p.author.id === payload.user_id).map(p => p.id)).forEach(id => refreshPost(id));
      }
    };

    echo.channel('feed').listen('.update', onFeed);

    const userId = user?.id;
    if (token && userId) {
      echo.private(`App.Models.User.${userId}`).listen('.update', message => {
        emitRealtime('user', message);
        if (message.type === 'notification.created' || message.type === 'notifications.read') fetchNotifications();
        else if (message.type === 'bookmarks.changed') fetchSavedPosts();
        else if (message.type === 'account.blocked') {
          const reason = message.payload?.reason;
          localStorage.removeItem('faithnova_token');
          localStorage.removeItem('faithnova_user');
          window.dispatchEvent(new Event('faithnova_auth_expired'));
          latest.current.showToast(`Your account has been blocked by the moderation team${reason ? `: ${reason}` : '.'}`, { type: 'error' });
        }
      });
    }

    return () => echo.disconnect();
  }, [token, user?.id, fetchNotifications, fetchSavedPosts, fetchCategories]);

  // Login handler
  const login = async (credentials) => {
    try {
      const response = await api.post('/auth/login', credentials);
      const { token: newToken, user: rawUser } = response.data;
      const newUser = normalizeUser(rawUser);

      localStorage.setItem('faithnova_token', newToken);
      localStorage.setItem('faithnova_user', JSON.stringify(newUser));
      setToken(newToken);
      setUser(newUser);
      closeAuthDialog();

      showToast(`Welcome back, ${newUser.name}!`);
      return { success: true, user: newUser };
    } catch (error) {
      const msg = error.response?.data?.message || 'Login failed. Please check your credentials.';
      return { success: false, error: msg, validationErrors: error.response?.data?.errors };
    }
  };

  // Sign-up step 1: send the details; the server emails a 6-digit code instead of creating the account.
  const register = async (userData) => {
    try {
      const { data } = await api.post('/auth/register', userData);
      return { success: true, verificationRequired: true, email: data.email, message: data.message, resendIn: data.resend_available_in };
    } catch (error) {
      const msg = error.response?.status === 429 ? 'Too many attempts. Please wait a minute and try again.' : error.response?.data?.message || 'Registration failed. Please check your inputs.';
      return { success: false, error: msg, validationErrors: error.response?.data?.errors };
    }
  };

  // Sign-up step 2: the emailed code confirms the address, creates the account and signs the member in.
  const verifyRegistration = async ({ email, code }) => {
    try {
      const { data } = await api.post('/auth/register/verify', { email, code });
      const newUser = normalizeUser(data.user);

      localStorage.setItem('faithnova_token', data.token);
      localStorage.setItem('faithnova_user', JSON.stringify(newUser));
      setToken(data.token);
      setUser(newUser);
      closeAuthDialog();

      showToast(`Welcome to FaithNova, ${newUser.name}!`);
      return { success: true, user: newUser };
    } catch (error) {
      const msg = error.response?.status === 429 ? 'Too many attempts. Please wait a minute and try again.' : error.response?.data?.message || 'We couldn’t verify that code. Please try again.';
      return { success: false, error: msg };
    }
  };

  const resendRegistrationCode = async email => {
    try {
      const { data } = await api.post('/auth/register/resend', { email });
      return { success: true, message: data.message, resendIn: data.resend_available_in };
    } catch (error) {
      const msg = error.response?.status === 429 ? 'Too many attempts. Please wait a minute and try again.' : error.response?.data?.message || 'We couldn’t send a new code. Please try again.';
      return { success: false, error: msg };
    }
  };

  const loginWithGoogle = async credential => {
    try {
      const { data } = await api.post('/auth/google', { credential });
      const newUser = normalizeUser(data.user);
      localStorage.setItem('faithnova_token', data.token);
      localStorage.setItem('faithnova_user', JSON.stringify(newUser));
      setToken(data.token); setUser(newUser); closeAuthDialog();
      showToast(`Welcome, ${newUser.name}!`);
      return { success: true, user: newUser };
    } catch (error) {
      return { success: false, error: error.response?.data?.message || 'Google sign-in failed. Please try again.' };
    }
  };

  // Logout handler
  const logout = async () => {
    try {
      await api.post('/auth/logout');
    } catch {
      // Continue cleanup regardless
    } finally {
      localStorage.removeItem('faithnova_token');
      localStorage.removeItem('faithnova_user');
      setToken(null);
      setUser(guestUser);
      setSavedPosts([]); setNotifications([]); setUnreadCount(0); setIsCreateModalOpen(false);
      showToast('You’ve been logged out.', { type: 'info' });
    }
  };

  // Delete one of the member's own posts. Throws so a confirmation dialog can show the error.
  const deletePost = async postId => {
    try {
      await api.delete(`/posts/${postId}`);
    } catch (error) {
      throw new Error(error.response?.data?.message || 'Could not delete the post. Please try again.');
    }
    setPosts(prev => prev.filter(p => p.id !== postId));
    setSavedPosts(prev => prev.filter(p => p.id !== postId));
    showToast('Your post was deleted.', { type: 'info' });
  };

  // Edit one of the member's own posts, given as FormData so new attachments can be uploaded
  // (sent as POST: PHP does not read uploaded files from a PUT). The server re-runs the AI policy
  // check on changed text, so an edited post can be held for review and leave the public feed.
  const updatePost = async (postId, formData) => {
    if (!requireAuth()) return { success: false, error: 'Please sign in to continue.' };
    let response;
    try {
      response = await api.post(`/posts/${postId}`, formData, { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 120000 });
    } catch (error) {
      const errors = error.response?.data?.errors;
      const firstError = errors && Object.values(errors).flat()[0];
      return { success: false, error: firstError || error.response?.data?.message || 'Could not save your changes. Please try again.' };
    }

    const updated = normalizePost(response.data.data);
    const outcome = response.data.moderation?.outcome;
    const hidden = outcome === 'remove' || outcome === 'review' || outcome === 'checking' || updated.status !== 'published';
    const apply = list => (hidden
      ? list.filter(p => p.id !== postId)
      : list.map(p => (p.id === postId ? { ...updated, user_reaction: updated.user_reaction ?? p.user_reaction } : p)));
    setPosts(apply);
    setSavedPosts(apply);
    // Let open pages that keep their own copy (profile, discussion) reload the post.
    emitRealtime('feed', { type: 'post.updated', payload: { post_id: postId, author_id: updated.author.id } });

    if (outcome === 'remove') showToast(response.data.message, { type: 'error' });
    else if (hidden) showToast(response.data.message, { type: 'info' });
    else showToast('Your changes were saved.');
    return { success: true, post: updated, hidden };
  };

  // Update profile handler (supports avatar file upload)
  const updateProfile = async (formData) => {
    if (!requireAuth()) return { success: false, error: 'Please sign in to continue.' };
    try {
      const response = await api.post('/user/profile', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      const updatedUser = normalizeUser(response.data.user);
      setUser(updatedUser);
      localStorage.setItem('faithnova_user', JSON.stringify(updatedUser));
      showToast('Your profile has been updated.');
      return { success: true, user: updatedUser };
    } catch (error) {
      const msg = error.response?.data?.message || 'Failed to update profile.';
      showToast(msg, { type: 'error' });
      return { success: false, error: msg };
    }
  };

  // Save the welcome-slide answers (name, username, field, interests, institution, referral, photo, bio)
  const completeOnboarding = async (formData) => {
    try {
      const response = await api.post('/user/onboarding', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      const updatedUser = normalizeUser(response.data.user);
      setUser(updatedUser);
      localStorage.setItem('faithnova_user', JSON.stringify(updatedUser));
      showToast(`Welcome to FaithNova, ${updatedUser.name}!`);
      return { success: true, user: updatedUser };
    } catch (error) {
      return {
        success: false,
        error: error.response?.data?.message || 'We couldn’t save your answers. Please try again.',
        validationErrors: error.response?.data?.errors || {},
      };
    }
  };

  // Add new post (supports multipart file uploads)
  const addPost = async (postData) => {
    if (!requireAuth()) return { success: false, error: 'Please sign in to continue.' };
    try {
      let createdPost = null;
      let response = null;
      // The server runs an AI policy check before answering, so allow longer than the default timeout.
      const postConfig = { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 45000 };

      if (postData instanceof FormData) {
        response = await api.post('/posts', postData, postConfig);
        createdPost = normalizePost(response.data.data);
      } else {
        // Build FormData from object
        const formData = new FormData();
        formData.append('title', postData.title);
        formData.append('content', postData.content);
        
        // Find category_id
        const matchedCategory = categories.find(c => c.name.toLowerCase() === (postData.category || '').toLowerCase());
        if (!matchedCategory) return { success: false, error: 'Please choose a category for your post.' };
        formData.append('category_id', matchedCategory.id);

        if (postData.religiousReference) {
          const rel = typeof postData.religiousReference === 'string'
            ? postData.religiousReference
            : `${postData.religiousReference.source || ''}\n${postData.religiousReference.scripture || ''}\n${postData.religiousReference.exegesis || ''}`.trim();
          formData.append('religious_reference', rel);
        }

        if (postData.scientificReference) {
          const sci = typeof postData.scientificReference === 'string'
            ? postData.scientificReference
            : `${postData.scientificReference.citation || ''}\n${postData.scientificReference.paperTitle || ''}\n${postData.scientificReference.explanation || ''}`.trim();
          formData.append('scientific_reference', sci);
        }

        (postData.tags || []).slice(0, 5).forEach(tag => formData.append('tags[]', tag));

        if (postData.mediaFiles && Array.isArray(postData.mediaFiles)) {
          postData.mediaFiles.forEach((file) => {
            formData.append('media[]', file);
          });
        }

        response = await api.post('/posts', formData, postConfig);
        createdPost = normalizePost(response.data.data);
      }

      // The AI check removed the post or held it for a moderator: keep it out of the feed and tell the author.
      const outcome = response?.data?.moderation?.outcome;
      if (outcome === 'remove') {
        return { success: false, error: response.data.message };
      }
      if (outcome === 'review' || outcome === 'checking') {
        showToast(response.data.message, { type: 'info' });
        return { success: true, post: createdPost, pendingReview: true };
      }

      if (createdPost) {
        setPosts((prev) => [createdPost, ...prev]);
        showToast('Your post is now live.', { action: { label: 'View', to: `/post/${createdPost.id}` } });
        return { success: true, post: createdPost };
      }
    } catch (error) {
      return { success: false, error: error.response?.data?.message || 'Could not publish your post. Please try again.' };
    }
  };

  // Toggle reaction on a post
  const toggleReaction = async (postId, type = 'like') => {
    if (!requireAuth()) return null;
    try {
      const response = await api.post(`/posts/${postId}/reactions`, { type });
      const { user_reaction, stats } = response.data;

      // Update the post wherever it is shown: the feed and the saved list.
      const applyReaction = list => list.map(p => (p.id === postId
        ? { ...p, user_reaction, stats: { ...p.stats, likes: stats.likes_count, insightfuls: stats.insightfuls_count } }
        : p));
      setPosts(applyReaction);
      setSavedPosts(applyReaction);

      return response.data;
    } catch (error) {
      console.warn('Could not save reaction via API.');
      return null;
    }
  };

  const markAllNotificationsAsRead = async () => {
    if (!requireAuth()) return;
    const previous = { notifications, unreadCount };
    setNotifications(prev => prev.map(n => ({ ...n, isUnread: false })));
    setUnreadCount(0);
    try {
      const { data } = await api.post('/notifications/read');
      setUnreadCount(data.unread_count ?? 0);
      showToast('All notifications marked as read.');
    } catch {
      setNotifications(previous.notifications);
      setUnreadCount(previous.unreadCount);
      showToast('Could not mark notifications as read. Please try again.', { type: 'error' });
    }
  };

  // Save or unsave a post. The list updates right away and rolls back if the server refuses.
  const toggleBookmark = async (postId) => {
    if (!requireAuth()) return;
    const wasSaved = savedPosts.some(post => post.id === postId);
    const post = posts.find(p => p.id === postId) || savedPosts.find(p => p.id === postId);
    setSavedPosts(prev => (wasSaved ? prev.filter(p => p.id !== postId) : post ? [post, ...prev] : prev));
    try {
      if (wasSaved) await api.delete(`/posts/${postId}/bookmark`);
      else await api.post(`/posts/${postId}/bookmark`);
      if (!post && !wasSaved) fetchSavedPosts();
      if (wasSaved) showToast('Removed from your saved posts.', { type: 'info', action: { label: 'Undo', onClick: () => toggleBookmarkRef.current(postId) } });
      else showToast('Post saved.', { action: { label: 'View saved', to: '/saved' } });
    } catch {
      fetchSavedPosts();
      showToast(wasSaved ? 'Could not remove this post from your saved list.' : 'Could not save this post. Please try again.', { type: 'error' });
    }
  };

  const toggleBookmarkRef = useRef(toggleBookmark);
  toggleBookmarkRef.current = toggleBookmark;

  const openCreateModal = () => { if (requireAuth()) setIsCreateModalOpen(true); };
  const closeCreateModal = () => setIsCreateModalOpen(false);

  return (
    <AuthContext.Provider
      value={{
        token,
        user,
        setUser,
        isAuthenticated,
        isLoadingAuth,
        isAuthDialogOpen, openAuthDialog, closeAuthDialog, requireAuth, loginWithGoogle,
        login,
        register,
        verifyRegistration,
        resendRegistrationCode,
        logout,
        deletePost,
        updatePost,
        updateProfile,
        completeOnboarding,
        notifications,
        unreadCount,
        markAllNotificationsAsRead,
        bookmarkedIds,
        savedPosts,
        toggleBookmark,
        posts,
        setPosts,
        categories,
        isLoadingPosts,
        postsError,
        fetchPosts,
        hasMorePosts,
        loadMorePosts,
        addPost,
        toggleReaction,
        isCreateModalOpen,
        openCreateModal,
        closeCreateModal,
        toasts,
        showToast,
        dismissToast,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) {
    throw new Error('useAuth must be used within an AuthProvider');
  }
  return context;
}
