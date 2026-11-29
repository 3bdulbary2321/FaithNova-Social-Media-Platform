import { useEffect, useMemo, useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { ArrowUpRight, BookOpen, SearchX, X } from 'lucide-react';
import CategoryPills from '../components/CategoryPills';
import PostCard from '../components/PostCard';
import CreatePostTrigger from '../components/CreatePostTrigger';
import { useAuth } from '../context/AuthContext';
import { filterFeed } from '../utils/feed';
import api from '../api/axios';
import { normalizePost } from '../api/normalizer';

export default function Home() {
  const { posts, savedPosts, categories, isLoadingPosts, postsError, fetchPosts, hasMorePosts, loadMorePosts, user } = useAuth();
  const { slug } = useParams();
  const { pathname } = useLocation();
  const [params, setParams] = useSearchParams();
  const interestNames = useMemo(() => (user.interests || []).map(category => category.name), [user.interests]);
  const hasInterests = interestNames.length > 0;
  const selectedCategory = params.get('category') || 'All';
  const searchQuery = params.get('q') || '';
  const sortBy = params.get('sort') || (hasInterests ? 'for-you' : 'latest');
  const saved = pathname === '/saved';
  const topic = slug ? categories.find(item => item.slug === slug) : null;
  // An unknown topic slug matches nothing rather than silently showing every post.
  const topicName = slug ? topic?.name ?? '\u0000' : undefined;
  // Search the server as well, so results include posts that are not loaded in the feed yet.
  const [serverResults, setServerResults] = useState({ query: '', posts: [], searching: false });
  useEffect(() => {
    const term = searchQuery.trim();
    if (!term || saved) return undefined;
    let active = true;
    setServerResults(prev => ({ ...prev, searching: true }));
    api.get('/posts/search', { params: { q: term, per_page: 50 } })
      .then(({ data }) => { if (active) setServerResults({ query: term, posts: (data.data?.data || []).map(normalizePost), searching: false }); })
      .catch(() => { if (active) setServerResults({ query: term, posts: [], searching: false }); });
    return () => { active = false; };
  }, [searchQuery, saved]);
  const serverMatches = useMemo(() => (!saved && searchQuery.trim() && serverResults.query === searchQuery.trim() ? serverResults.posts : []), [saved, searchQuery, serverResults]);
  const filteredPosts = useMemo(() => {
    const source = saved ? savedPosts : [...posts, ...serverMatches.filter(match => !posts.some(post => post.id === match.id))];
    return filterFeed(source, { category: selectedCategory, query: searchQuery, sort: sortBy, topic: topicName, interests: interestNames, matchedIds: serverMatches.map(post => post.id) });
  }, [posts, savedPosts, serverMatches, selectedCategory, searchQuery, sortBy, topicName, saved, interestNames]);
  const topicDescription = topic?.description || `Discussions in ${topic?.name}.`;
  const updateFilter = (key, value) => {
    const next = new URLSearchParams(params);
    if (!value || value === 'All') next.delete(key); else next.set(key, value);
    setParams(next, { replace: true });
  };
  const hasFilters = selectedCategory !== 'All' || Boolean(searchQuery);
  const resetFilters = () => { const next = new URLSearchParams(params); next.delete('q'); next.delete('category'); setParams(next); };
  return (
    <div className="feed-page">
      <div className="page-heading"><div><p className="eyebrow">{saved ? 'Your reading collection' : slug ? 'Explore a discipline' : 'The community journal'}</p><h1>{saved ? 'Saved for later' : slug ? topic?.name ?? (categories.length ? 'Discipline not found' : 'Loading…') : searchQuery ? 'Search results' : 'A little curiosity. A new perspective.'}</h1><p>{saved ? 'Good ideas are worth coming back to.' : slug ? (topic ? topicDescription : categories.length ? 'This discipline doesn’t exist or has been removed.' : '') : searchQuery ? `Conversations matching “${searchQuery}”` : 'Explore the conversations connecting science, faith, and the world around us.'}</p></div></div>
      {!saved && !slug && !searchQuery && <section className="welcome-banner"><div><span className="eyebrow">Where ideas come together</span><h2>Big questions.<br /><em>Thoughtful conversations.</em></h2><p>Discover new connections between what we know and what we believe.</p>{categories[0] && <Link to={`/topics/${categories[0].slug}`}>Explore a discipline <ArrowUpRight size={16} /></Link>}</div><div className="orbital-art" aria-hidden="true"><span className="orbit orbit-one" /><span className="orbit orbit-two" /><span className="orbit orbit-three" /><span className="orbit-core"><BookOpen size={28} strokeWidth={1.3} /></span><span className="orbital-star">✦</span></div></section>}
      {!saved && !searchQuery && <CreatePostTrigger />}
      <section aria-label="Discussions" className="feed-section">
        <div className="feed-toolbar"><h2>{saved ? 'Your collection' : 'Discover discussions'}<span>{filteredPosts.length}</span></h2><label className="sort-control"><span>Sort by</span><select aria-label="Sort discussions" value={sortBy} onChange={event => updateFilter('sort', event.target.value)}>{hasInterests && <option value="for-you">For you</option>}<option value="latest">Latest</option><option value="insightful">Most insightful</option><option value="popular">Most liked</option></select></label></div>
        {!slug && <CategoryPills selectedCategory={selectedCategory} onSelectCategory={category => updateFilter('category', category)} />}
        {hasFilters && <div className="active-filters"><span>{filteredPosts.length} {filteredPosts.length === 1 ? 'result' : 'results'}{searchQuery ? ` for “${searchQuery}”` : ''}{selectedCategory !== 'All' ? ` in ${selectedCategory}` : ''}</span><button onClick={resetFilters}>Clear filters <X size={14} /></button></div>}
        {isLoadingPosts && <p className="loading-label" role="status">Loading discussions…</p>}
        {!isLoadingPosts && serverResults.searching && searchQuery && <p className="loading-label" role="status">Searching all discussions…</p>}
        {postsError && !saved && <div className="empty-state" role="alert"><SearchX size={32} /><h3>Discussions didn’t load</h3><p>{postsError}</p><button className="button primary" onClick={() => fetchPosts()}>Try again</button></div>}
        {postsError && !saved ? null : isLoadingPosts && !filteredPosts.length ? null : filteredPosts.length ? <div className="post-list">{filteredPosts.map(post => <PostCard key={post.id} post={post} />)}</div> : <div className="empty-state"><SearchX size={32} /><h3>{saved && !hasFilters ? 'Your reading list starts here' : 'No discussions found'}</h3><p>{saved && !hasFilters ? 'Save a post using the bookmark button and find it here whenever you need it.' : 'Try another topic or a broader search to find a conversation.'}</p>{hasFilters ? <button className="button primary" onClick={resetFilters}>Clear filters</button> : <Link className="button primary" to="/">Explore discussions</Link>}</div>}
        {!saved && hasMorePosts && <div className="feed-end"><button className="button" disabled={isLoadingPosts} onClick={loadMorePosts}>{isLoadingPosts ? 'Loading…' : 'Load more discussions'}</button></div>}
        {filteredPosts.length > 0 && (saved || !hasMorePosts) && <p className="feed-end">You’re all caught up. There’s always another question to ask.</p>}
      </section>
    </div>
  );
}
