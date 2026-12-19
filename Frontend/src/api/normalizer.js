/**
 * Shape API data for the React components. Only values the API actually returns are shown:
 * nothing here invents counts, titles, places or file details.
 */

const ROLE_LABELS = { admin: 'Admin', moderator: 'Moderator', user: 'Member' };

const roleLabel = role => ROLE_LABELS[role] || ROLE_LABELS.user;
const isStaff = role => role === 'admin' || role === 'moderator';
const fileName = url => decodeURIComponent((url || '').split('?')[0].split('/').pop() || '') || 'Attached document';

/**
 * Normalizes an author object nested in a post or comment.
 */
function normalizeAuthor(author = {}) {
  const role = author.role || 'user';
  return {
    id: author.id ?? null,
    name: author.name || 'Unknown member',
    username: author.username || '',
    handle: author.username ? `@${author.username}` : '',
    avatar: author.avatar || '',
    role,
    roleBadge: roleLabel(role),
    isVerified: isStaff(role),
    institution: author.institution || '',
  };
}

function normalizeMedia(post) {
  if (!Array.isArray(post.media)) return post.media || null;
  const images = post.media.filter(m => m.media_type === 'image');
  const videos = post.media.filter(m => m.media_type === 'video');
  const docs = post.media.filter(m => m.media_type === 'document');

  if (images.length) {
    return { type: 'image', items: images.map(img => ({ url: img.file_path, alt: post.title })) };
  }
  if (videos.length) {
    return { type: 'video', video: { title: post.title, url: videos[0].file_path } };
  }
  if (docs.length) {
    return { type: 'pdf', document: { title: fileName(docs[0].file_path), downloadUrl: docs[0].file_path } };
  }
  return null;
}

/** Every attachment of a post, with its id, so the author can remove single files when editing. */
function normalizeAttachments(post) {
  if (!Array.isArray(post.media)) return post.attachments || [];
  return post.media.map(item => ({ id: item.id, url: item.file_path, type: item.media_type, name: fileName(item.file_path) }));
}

/**
 * Normalizes a post from the Laravel API into the shape expected by React components.
 */
export function normalizePost(post) {
  if (!post) return null;

  const category = typeof post.category === 'object' && post.category !== null
    ? post.category.name || ''
    : post.category || '';
  const stats = post.stats || {};

  return {
    ...post,
    id: post.id,
    title: post.title || '',
    content: post.content || '',
    category,
    author: normalizeAuthor(post.author || {}),
    timestamp: post.created_at_human || '',
    tags: Array.isArray(post.tags) ? post.tags : [],
    religiousReference: post.religious_reference ? { scripture: post.religious_reference } : null,
    scientificReference: post.scientific_reference ? { citation: post.scientific_reference } : null,
    media: normalizeMedia(post),
    attachments: normalizeAttachments(post),
    stats: {
      likes: stats.likes_count ?? stats.likes ?? 0,
      insightfuls: stats.insightfuls_count ?? stats.insightfuls ?? 0,
      commentsCount: stats.comments_count ?? stats.commentsCount ?? 0,
    },
    user_reaction: post.user_reaction || null,
    comments: (post.comments || []).map(normalizeComment),
  };
}

/**
 * Normalizes comment objects recursively.
 */
export function normalizeComment(c) {
  if (!c) return null;
  return {
    id: c.id,
    author: normalizeAuthor(typeof c.author === 'object' && c.author ? c.author : {}),
    timestamp: c.created_at_human || '',
    text: c.content || c.text || '',
    likes: c.likes_count ?? 0,
    isLiked: Boolean(c.liked),
    replies: (c.replies || c.children || []).map(normalizeComment),
  };
}

/**
 * Normalizes user objects from Laravel API /auth/me, /auth/login, /users/{username}, etc.
 */
export function normalizeUser(rawUser) {
  if (!rawUser) return null;
  const username = rawUser.username || '';

  return {
    ...rawUser,
    id: rawUser.id,
    name: rawUser.name || 'Unknown member',
    username,
    handle: username ? `@${username}` : '',
    title: roleLabel(rawUser.role),
    roleBadge: roleLabel(rawUser.role),
    institution: rawUser.institution || '',
    email: rawUser.email || '',
    // Answers from the welcome slides; the raw values are kept so forms are not prefilled with display defaults.
    needsOnboarding: rawUser.needs_onboarding === true,
    institutionName: rawUser.institution || '',
    interests: Array.isArray(rawUser.interests) ? rawUser.interests : [],
    avatar: rawUser.avatar || '',
    bio: rawUser.bio || '',
    isVerified: isStaff(rawUser.role),
    role: roleLabel(rawUser.role),
    rawRole: rawUser.role || 'user',
    joinedDate: rawUser.created_at ? `Joined ${new Date(rawUser.created_at).toLocaleDateString('en-US', { month: 'long', year: 'numeric' })}` : '',
  };
}
