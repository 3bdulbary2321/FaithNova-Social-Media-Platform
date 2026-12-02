import Avatar from './Avatar';
import { NavLink } from 'react-router-dom';
import { House, Bookmark, ScrollText, Compass, Atom, Dna, HeartPulse, BookOpen, Scroll, ArrowUpRight, Settings } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

// Icons for the seeded disciplines; any other category gets a book.
const icons = { astronomy: Compass, physics: Atom, biology: Dna, medicine: HeartPulse, history: Scroll };

export default function LeftSidebar({ onItemClick }) {
  const { user, bookmarkedIds, isAuthenticated, categories } = useAuth();
  const linkClass = ({ isActive }) => `nav-item${isActive ? ' active' : ''}`;
  return (
    <aside className="sidebar-content">
      <nav aria-label="Main navigation" className="nav-section">
        <p className="eyebrow">Your workspace</p>
        <NavLink to="/" end onClick={onItemClick} className={linkClass}><House size={19} /><span>Home feed</span></NavLink>
        <NavLink to="/saved" onClick={onItemClick} className={linkClass}><Bookmark size={19} /><span>Saved posts</span><span className="nav-count">{bookmarkedIds.length}</span></NavLink>
        <NavLink to="/principles" onClick={onItemClick} className={linkClass}><ScrollText size={19} /><span>Community principles</span></NavLink>
        {isAuthenticated && <NavLink to="/settings" onClick={onItemClick} className={linkClass}><Settings size={19} /><span>Settings</span></NavLink>}
      </nav>
      <nav aria-label="Explore topics" className="nav-section topics-nav">
        <p className="eyebrow">Explore disciplines</p>
        {categories.map(category => {
          const Icon = icons[category.slug] || BookOpen;
          return <NavLink key={category.id} to={`/topics/${category.slug}`} onClick={onItemClick} className={linkClass}><Icon size={18} /><span>{category.name}</span>{category.posts_count > 0 && <span className="nav-count">{category.posts_count}</span>}</NavLink>;
        })}
      </nav>
      <NavLink to={isAuthenticated ? '/profile' : '/login'} onClick={() => onItemClick?.()} className="sidebar-profile">
        {isAuthenticated ? <Avatar src={user.avatar} name={user.name} /> : <span className="guest-avatar"><BookOpen size={19} /></span>}
        <div><strong>{isAuthenticated ? user.name : 'Find your community'}</strong><span>{isAuthenticated ? 'View your profile' : 'Sign in or join FaithNova'}</span></div><ArrowUpRight size={16} />
      </NavLink>
    </aside>
  );
}
