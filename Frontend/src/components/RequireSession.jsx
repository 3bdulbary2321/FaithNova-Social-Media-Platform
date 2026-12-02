import { Link, Navigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

/**
 * Pages that only make sense with an account. Guests are sent to the login page, which leads to the home feed.
 */
export default function RequireSession({ children, staff = false }) {
  const { isAuthenticated, isLoadingAuth, user } = useAuth();
  if (isLoadingAuth) return <p role="status">Restoring your session…</p>;
  if (!isAuthenticated) return <Navigate to="/login" replace />;
  if (staff && !['admin', 'moderator'].includes(user.rawRole)) return <div className="empty-state"><h1>Staff access required</h1><Link to="/">Back to community</Link></div>;
  return children;
}
