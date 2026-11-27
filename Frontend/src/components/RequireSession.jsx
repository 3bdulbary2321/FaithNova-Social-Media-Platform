import { Link, Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';

/**
 * Pages that only make sense with an account. Guests are sent to the login page and come back here afterwards.
 */
export default function RequireSession({ children, staff = false }) {
  const { isAuthenticated, isLoadingAuth, user } = useAuth();
  const location = useLocation();
  if (isLoadingAuth) return <p role="status">Restoring your session…</p>;
  if (!isAuthenticated) return <Navigate to="/login" state={{ from: location }} replace />;
  if (staff && !['admin', 'moderator'].includes(user.rawRole)) return <div className="empty-state"><h1>Staff access required</h1><Link to="/">Back to community</Link></div>;
  return children;
}
