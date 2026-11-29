import { useCallback, useEffect, useState } from 'react';
import { useParams, Link, useLocation } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import PostCard from '../components/PostCard';
import CommentSection from '../components/CommentSection';
import api from '../api/axios';
import { normalizePost } from '../api/normalizer';
import { useRealtime } from '../hooks/useRealtime';

function PostReader({ postId }) {
  const { posts, showToast } = useAuth();
  const { hash } = useLocation();
  const cached = posts.find(post => String(post.id) === String(postId));
  const [remote, setRemote] = useState(null);
  const [loading, setLoading] = useState(true);
  const [removed, setRemoved] = useState(false);
  const post = removed ? null : remote || cached;
  const load = useCallback(() => api.get(`/posts/${postId}`)
    .then(response => { if (response.data?.data) setRemote(normalizePost(response.data.data)); })
    .catch(error => { if (error.response?.status === 404) setRemoved(true); })
    .finally(() => setLoading(false)), [postId]);
  useEffect(() => { load(); }, [load]);
  // Keep the open discussion current: new comments and comment likes, reaction counts, edits, or removal by a moderator.
  useRealtime(({ type, payload }) => {
    if (String(payload.post_id) !== String(postId)) return;
    if (['comment.changed', 'comment.liked', 'post.updated', 'post.published'].includes(type)) load();
    else if (type === 'post.removed') setRemoved(true);
    else if (type === 'post.reacted') setRemote(prev => prev && { ...prev, stats: { ...prev.stats, likes: payload.likes_count, insightfuls: payload.insightfuls_count } });
  });
  useEffect(() => {
    if (post && hash === '#discussion') document.getElementById('discussion')?.scrollIntoView({ block: 'start' });
  }, [post?.id, hash]);
  if (!post) return <div className="empty-state"><h1>{removed ? 'This discussion was removed' : loading ? 'Loading discussion…' : 'Discussion not found'}</h1><p>{loading ? 'Getting the latest conversation.' : 'This post may have been removed or is currently unavailable.'}</p><Link to="/" className="button primary">Back to community</Link></div>;
  return <div className="detail-page"><Link className="back-link" to="/"><ArrowLeft size={16} />Back to discussions</Link><PostCard key={`${post.id}-${remote ? 'loaded' : 'cached'}`} post={post} expanded /><div id="discussion" className="discussion-section"><CommentSection key={post.id} comments={post.comments} onAddComment={async comment => {
    try {
      await api.post(`/posts/${post.id}/comments`, { content: comment.text, parent_id: comment.parentId || null });
      showToast(comment.parentId ? 'Your reply was posted.' : 'Your comment was posted.');
    } catch { showToast('Your comment could not be saved. Please try again.', { type: 'error' }); }
  }} /></div></div>;
}

export default function PostDetail() {
  const { postId } = useParams();
  return <PostReader key={postId} postId={postId} />;
}
