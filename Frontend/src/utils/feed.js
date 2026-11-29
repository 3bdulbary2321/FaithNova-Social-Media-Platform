function postTime(post) {
  const absolute = Date.parse(post.created_at || '');
  if (Number.isFinite(absolute)) return absolute;
  const relative = (post.timestamp || '').toLowerCase();
  if (/just now|recently/.test(relative)) return Date.now();
  const match = relative.match(/(\d+)\s*(minute|min|hour|hr|day|week|month|year|m\b|h\b|d\b)/);
  if (!match) return 0;
  const unit = match[2];
  const multiplier = unit.startsWith('year') ? 525600 : unit.startsWith('month') ? 43200 : unit.startsWith('week') ? 10080 : unit.startsWith('d') ? 1440 : unit.startsWith('h') ? 60 : 1;
  return Date.now() - Number(match[1]) * multiplier * 60000;
}

/**
 * Filter and order the feed. The 'for-you' sort lists posts from the member's chosen disciplines first, newest first within each group.
 */
export function filterFeed(posts, { category = 'All', query = '', sort = 'latest', topic, interests = [], matchedIds = [] } = {}) {
  const q = query.trim().toLowerCase();
  const interesting = new Set(interests.map(name => name.toLowerCase()));
  // Posts the server search matched, e.g. ones not loaded in the feed yet.
  const serverMatches = new Set(matchedIds);
  const interestRank = post => (interesting.has(post.category.toLowerCase()) ? 0 : 1);
  const compare = (a, b) => {
    if (sort === 'insightful') return b.stats.insightfuls - a.stats.insightfuls;
    if (sort === 'popular') return b.stats.likes - a.stats.likes;
    if (sort === 'for-you' && interestRank(a) !== interestRank(b)) return interestRank(a) - interestRank(b);
    return postTime(b) - postTime(a);
  };
  return posts.filter(post => {
    const name = post.category.toLowerCase();
    if (category !== 'All' && name !== category.toLowerCase()) return false;
    if (topic && name !== topic.toLowerCase()) return false;
    const text = [post.title, post.content, post.author.name, ...post.tags, post.religiousReference?.scripture, post.scientificReference?.citation].filter(Boolean).join(' ').toLowerCase();
    return !q || text.includes(q) || serverMatches.has(post.id);
  }).sort(compare);
}
