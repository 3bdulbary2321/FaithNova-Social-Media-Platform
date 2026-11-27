import { useEffect } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { LogIn, UserPlus } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import Dialog from './Dialog';

const AUTH_PATHS = new Set(['/auth', '/login', '/register']);

/**
 * Shown when a guest tries to do something that needs an account. It cannot be dismissed:
 * the guest has to choose between logging in and signing up, each of which opens its own page.
 */
export default function AuthDialog() {
  const { isAuthDialogOpen, closeAuthDialog } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();
  const onAuthPage = AUTH_PATHS.has(location.pathname);

  useEffect(() => { if (onAuthPage) closeAuthDialog(); }, [onAuthPage, closeAuthDialog]);

  // Remember where the guest was, so the auth page can send them back after they sign in.
  const goTo = path => { closeAuthDialog(); navigate(path, { state: { from: location } }); };

  return <Dialog open={isAuthDialogOpen && !onAuthPage} dismissible={false} title="Join the conversation" description="Log in or create an account to comment, react, save posts, and share your ideas.">
    <div className="auth-choice">
      <button type="button" className="button primary" onClick={() => goTo('/login')}><LogIn size={17} />Log in</button>
      <button type="button" className="button" onClick={() => goTo('/register')}><UserPlus size={17} />Sign up</button>
    </div>
  </Dialog>;
}
