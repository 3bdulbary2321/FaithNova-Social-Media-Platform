import api from '../api/axios';
import React, { useEffect, useState } from 'react';
import { 
  ShieldCheck, 
  MessageSquare, 
  ThumbsUp, 
  Reply, 
  Flag, 
  Send, 
  ChevronDown, 
  ChevronUp, 
  CornerDownRight, 
  AlertCircle, 
  BookOpen, 
  Atom, 
  Info,
  Clock,
  Trash2
} from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import ReportModal from './ReportModal';
import ConfirmDialog from './ConfirmDialog';
import Avatar from './Avatar';

// Recursive / Nested Single Comment Item Component
function CommentItem({ 
  comment, 
  depth = 0, 
  onAddReply, 
  onReport,
  onDelete
}) {
  const { user, requireAuth, isAuthenticated } = useAuth();
  const [isReplying, setIsReplying] = useState(false);
  const [replyText, setReplyText] = useState('');
  const [showReplies, setShowReplies] = useState(true);
  const [likes, setLikes] = useState(comment.likes || 0);
  const [isLiked, setIsLiked] = useState(Boolean(comment.isLiked));
  const [liking, setLiking] = useState(false);
  // Counts from the server win, including live updates when other members like this comment.
  useEffect(() => { setLikes(comment.likes || 0); setIsLiked(Boolean(comment.isLiked)); }, [comment.likes, comment.isLiked]);
  // Comments added in this session get their real id once the discussion reloads from the server.
  const isSaved = typeof comment.id === 'number';
  const isOwnComment = isSaved && Boolean(user?.id) && comment.author.id === user.id;

  const handleLike = async () => {
    if (liking || !requireAuth()) return;
    const previous = { likes, isLiked };
    setLiking(true);
    setIsLiked(!isLiked);
    setLikes(count => Math.max(0, count + (isLiked ? -1 : 1)));
    try {
      const { data } = await api.post(`/comments/${comment.id}/like`);
      setIsLiked(data.liked);
      setLikes(data.likes_count);
    } catch {
      setIsLiked(previous.isLiked);
      setLikes(previous.likes);
    } finally {
      setLiking(false);
    }
  };

  const handleReplySubmit = (e) => {
    e.preventDefault();
    if (!requireAuth()) return;
    if (!replyText.trim()) return;

    onAddReply(comment.id, {
      id: `comm-${Date.now()}-${Math.random().toString(36).substring(2, 5)}`,
      author: {
        name: user.name,
        handle: user.handle,
        username: user.username,
        roleBadge: user.roleBadge,
        institution: user.institution,
        avatar: user.avatar,
        isVerified: user.isVerified,
      },
      timestamp: 'Just now',
      text: replyText.trim(),
      replies: [],
    });

    setReplyText('');
    setIsReplying(false);
    setShowReplies(true);
  };

  const hasReplies = comment.replies && comment.replies.length > 0;

  return (
    <div className={`group/item ${depth > 0 ? 'mt-3 pl-3 sm:pl-5 border-l-2 border-indigo-200/60 dark:border-indigo-900/50' : 'pt-4'}`}>
      
      {/* Comment Card */}
      <div className="p-3 sm:p-4 rounded-2xl bg-[var(--surface)] border border-slate-200/80 dark:border-slate-800/80 shadow-sm transition-colors hover:border-slate-300 dark:hover:border-slate-700">
        
        {/* Comment Header */}
        <div className="flex items-center justify-between gap-2 mb-2">
          <div className="flex items-center gap-2.5 min-w-0">
            <Avatar
              src={comment.author.avatar}
              name={comment.author.name}
              className="w-7 h-7 sm:w-8 sm:h-8 rounded-full object-cover ring-1 ring-amber-400/50 flex-shrink-0"
            />
            <div className="min-w-0">
              <div className="flex items-center gap-1.5 flex-wrap">
                <span className="text-xs font-bold text-slate-900 dark:text-white truncate">
                  {comment.author.name}
                </span>
                {comment.author.roleBadge && (
                  <span className="px-1.5 py-0.2 text-xs font-semibold rounded bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200/50 dark:border-indigo-800/50 font-sans">
                    {comment.author.roleBadge}
                  </span>
                )}
              </div>
              <p className="text-xs text-slate-500 dark:text-slate-400 truncate">
                {comment.author.institution}
              </p>
            </div>
          </div>

          <div className="flex items-center gap-1 text-xs text-slate-400 flex-shrink-0">
            <Clock className="w-3 h-3" />
            <span>{comment.timestamp}</span>
          </div>
        </div>

        {/* Comment Body */}
        <p dir="auto" className="text-xs sm:text-[13px] text-slate-700 dark:text-slate-300 leading-relaxed pl-9 sm:pl-10">
          {comment.text}
        </p>

        {/* Action Bar: Like, Reply, Report */}
        <div className="flex items-center justify-between pt-2.5 mt-2 border-t border-slate-100 dark:border-slate-800/60 pl-9 sm:pl-10 text-xs">
          <div className="flex items-center gap-3">
            
            {/* Like */}
            <button
              type="button"
              onClick={handleLike}
              disabled={liking || !isSaved}
              aria-pressed={isLiked}
              aria-label={`${isLiked ? 'Unlike' : 'Like'} comment, ${likes} ${likes === 1 ? 'like' : 'likes'}`}
              className={`flex items-center gap-1.5 transition-colors disabled:opacity-60 ${
                isLiked
                  ? 'text-rose-600 dark:text-rose-400 font-semibold'
                  : 'text-slate-500 hover:text-rose-600 dark:text-slate-400 dark:hover:text-rose-400'
              }`}
            >
              <ThumbsUp className={`w-3.5 h-3.5 ${isLiked ? 'fill-current' : ''}`} />
              <span className="text-xs font-sans">{likes}</span>
            </button>

            {/* Reply Toggle */}
            <button
              onClick={() => { if (requireAuth()) setIsReplying(!isReplying); }}
              className={`flex items-center gap-1 transition-colors ${
                isReplying
                  ? 'text-indigo-600 dark:text-indigo-400 font-semibold'
                  : 'text-slate-500 hover:text-indigo-600 dark:text-slate-400 dark:hover:text-indigo-400'
              }`}
            >
              <Reply className="w-3.5 h-3.5" />
              <span className="text-xs">Reply</span>
            </button>

          </div>

          <div className="flex items-center gap-2">
            {/* Delete (own comments) or Report (everyone else's) */}
            {isOwnComment ? (
              <button
                onClick={() => onDelete(comment)}
                title="Delete comment"
                aria-label="Delete comment"
                className="text-slate-400 hover:text-rose-500 p-1 rounded transition-colors"
              >
                <Trash2 className="w-3 h-3" />
              </button>
            ) : (
              <button
                onClick={() => onReport(comment)}
                title="Report comment for charter breach"
                aria-label="Report comment"
                className="text-slate-400 hover:text-rose-500 p-1 rounded transition-colors"
              >
                <Flag className="w-3 h-3" />
              </button>
            )}

            {/* Collapse/Expand Replies Toggle */}
            {hasReplies && (
              <button
                onClick={() => setShowReplies(!showReplies)}
                className="text-xs text-indigo-600 dark:text-indigo-400 font-semibold flex items-center gap-1 hover:underline ml-1"
              >
                <span>{comment.replies.length} {comment.replies.length === 1 ? 'reply' : 'replies'}</span>
                {showReplies ? <ChevronUp className="w-3 h-3" /> : <ChevronDown className="w-3 h-3" />}
              </button>
            )}
          </div>
        </div>

        {/* Inline Reply Input Form */}
        {isReplying && isAuthenticated && (
          <form onSubmit={handleReplySubmit} className="mt-3 pt-3 border-t border-slate-100 dark:border-slate-800/80 animate-in fade-in">
            <div className="flex items-start gap-2.5">
              <Avatar
                src={user.avatar}
                name={user.name}
                className="w-7 h-7 rounded-full object-cover ring-1 ring-amber-400 flex-shrink-0 mt-0.5"
              />
              <div className="flex-1 min-w-0 space-y-2">
                <textarea
                  dir="auto"
                  rows={2}
                  autoFocus
                  value={replyText}
                  onChange={(e) => setReplyText(e.target.value)}
                  placeholder={`Replying to ${comment.author.name.split(' ')[0]} with respectful peer reasoning...`}
                  className="w-full p-2.5 rounded-xl text-xs bg-slate-50 dark:bg-slate-950/70 border border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white outline-none focus:border-indigo-500 resize-none"
                />
                <div className="flex items-center justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      setIsReplying(false);
                      setReplyText('');
                    }}
                    className="px-2.5 py-1 text-xs text-slate-500 hover:text-slate-800 dark:hover:text-slate-200"
                  >
                    Cancel
                  </button>
                  <button
                    type="submit"
                    disabled={!replyText.trim()}
                    className="flex items-center gap-1 px-3 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 text-white text-xs font-semibold shadow-sm transition-all"
                  >
                    <Send className="w-3 h-3" />
                    <span>Post Reply</span>
                  </button>
                </div>
              </div>
            </div>
          </form>
        )}

      </div>

      {/* Recursive Nested Replies Rendering (Level 1 & Level 2) */}
      {hasReplies && showReplies && (
        <div className="space-y-1">
          {comment.replies.map((reply) => (
            <CommentItem
              key={reply.id}
              comment={reply}
              depth={depth + 1}
              onAddReply={onAddReply}
              onReport={onReport}
              onDelete={onDelete}
            />
          ))}
        </div>
      )}

    </div>
  );
}

export default function CommentSection({ comments = [], onAddComment }) {
  const { user, showToast, requireAuth, isAuthenticated } = useAuth();
  const [commentList, setCommentList] = useState(comments);
  // Take the server's list whenever it changes (new comments from others arrive live).
  useEffect(() => { setCommentList(comments); }, [comments]);
  const [newComment, setNewComment] = useState('');
  const [reportTarget, setReportTarget] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);

  // Remove a comment (and, like the server, its replies) from the list once the server has deleted it.
  const deleteComment = async () => {
    try {
      await api.delete(`/comments/${deleteTarget.id}`);
    } catch (error) {
      throw new Error(error.response?.data?.message || 'Could not delete the comment. Please try again.');
    }
    const without = list => list.filter(item => item.id !== deleteTarget.id).map(item => ({ ...item, replies: without(item.replies || []) }));
    setCommentList(without);
    showToast('Your comment was deleted.', { type: 'info' });
  };
  const [isReportOpen, setIsReportOpen] = useState(false);

  // Add top-level comment
  const handleTopLevelSubmit = (e) => {
    e.preventDefault();
    if (!requireAuth()) return;
    if (!newComment.trim()) return;

    const created = {
      id: `comm-${Date.now()}`,
      author: {
        name: user.name,
        handle: user.handle,
        username: user.username,
        roleBadge: user.roleBadge,
        institution: user.institution,
        avatar: user.avatar,
        isVerified: user.isVerified,
      },
      timestamp: 'Just now',
      text: newComment.trim(),
      replies: [],
    };

    setCommentList([created, ...commentList]);
    setNewComment('');
    if (onAddComment) onAddComment(created);
  };

  // Add nested reply to any comment at any depth
  const handleAddReply = (targetCommentId, newReply) => {
    if (!requireAuth()) return;
    const insertReplyRecursively = (items) => {
      return items.map((item) => {
        if (item.id === targetCommentId) {
          return {
            ...item,
            replies: [...(item.replies || []), newReply],
          };
        }
        if (item.replies && item.replies.length > 0) {
          return {
            ...item,
            replies: insertReplyRecursively(item.replies),
          };
        }
        return item;
      });
    };

    setCommentList(prev => insertReplyRecursively(prev));
    onAddComment?.({ ...newReply, parentId: targetCommentId });
  };

  // Trigger Report Modal for a comment
  const handleOpenReport = (comment) => {
    if (!requireAuth()) return;
    setReportTarget(comment);
    setIsReportOpen(true);
  };

  return (
    <div className="space-y-5">
      
      <div className="discussion-intro"><h2>Join the conversation</h2><p>Be curious, be respectful, and support your perspective with sources.</p></div>

      {/* 2. Top-Level Comment Submission Form */}
      <div className="p-4 rounded-2xl border border-slate-200/90 dark:border-slate-800/80 bg-[var(--surface)] shadow-sm space-y-3">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <MessageSquare className="w-4 h-4 text-indigo-500" />
            <h3 className="text-xs font-bold uppercase tracking-wider text-slate-900 dark:text-white">
              Discussion ({commentList.length})
            </h3>
          </div>
          <span className="text-xs text-slate-400 font-sans">
            All perspectives welcome
          </span>
        </div>

        <form onSubmit={handleTopLevelSubmit} className="space-y-3">
          <div className="flex items-start gap-3">
            <Avatar
              src={user.avatar}
              name={user.name}
              className="w-9 h-9 rounded-full object-cover ring-2 ring-amber-400 flex-shrink-0"
            />
            <textarea
              dir="auto"
              rows={3}
              aria-label="Your comment"
              readOnly={!isAuthenticated}
              onFocus={event => { if (!isAuthenticated) { event.target.blur(); requireAuth(); } }}
              onClick={() => { if (!isAuthenticated) requireAuth(); }}
              value={newComment}
              onChange={(e) => setNewComment(e.target.value)}
              placeholder="Share your perspective or ask a thoughtful question…"
              className="w-full p-3 rounded-xl text-xs sm:text-sm bg-slate-50 dark:bg-slate-950/70 border border-slate-200 dark:border-slate-800 text-slate-900 dark:text-white outline-none focus:border-indigo-500 resize-none placeholder:text-slate-400"
            />
          </div>

          <div className="flex items-center justify-between pt-1">
            <span className="text-xs text-slate-400">Include sources when you can.</span>

            <button
              type="submit"
              disabled={isAuthenticated && !newComment.trim()}
              className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 text-white font-bold text-xs shadow-none active:scale-95 transition-all"
            >
              <Send className="w-3.5 h-3.5" />
              <span>Post comment</span>
            </button>
          </div>
        </form>
      </div>

      {/* 3. Nested Comments List */}
      <div className="space-y-3">
        {commentList.length > 0 ? (
          commentList.map((comm) => (
            <CommentItem
              key={comm.id}
              comment={comm}
              depth={0}
              onAddReply={handleAddReply}
              onReport={handleOpenReport}
              onDelete={setDeleteTarget}
            />
          ))
        ) : (
          <div className="text-center py-8 rounded-2xl border border-dashed border-slate-200 dark:border-slate-800 text-slate-400 text-xs">
            No scholarly inquiries yet. Be the first fellow to contribute to this synthesis!
          </div>
        )}
      </div>

      {/* 4. Report Modal for Comments */}
      <ConfirmDialog open={Boolean(deleteTarget)} onClose={() => setDeleteTarget(null)} onConfirm={deleteComment}
        title="Delete this comment?"
        message={deleteTarget?.replies?.length
          ? `Your comment and its ${deleteTarget.replies.length} ${deleteTarget.replies.length === 1 ? 'reply' : 'replies'} will be permanently removed. This can’t be undone.`
          : 'Your comment will be permanently removed. This can’t be undone.'}
        confirmLabel="Delete comment" busyLabel="Deleting…" />

      {reportTarget && (
        <ReportModal
          isOpen={isReportOpen}
          onClose={() => {
            setIsReportOpen(false);
            setReportTarget(null);
          }}
          targetType="comment"
          targetTitle={reportTarget.text}
          onSubmitReport={async (data) => {
            if (!requireAuth()) throw new Error('Please sign in to report a comment.');
            await api.post('/reports', { reportable_type: 'comment', reportable_id: reportTarget.id, reason: data.reason, notes: data.notes || null });
            showToast('Thanks for letting us know. Our moderation team will review this comment.');
          }}
        />
      )}

    </div>
  );
}
