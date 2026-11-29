import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import api, { TOKEN_KEY, errorMessage } from '../api/client';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [checking, setChecking] = useState(() => Boolean(localStorage.getItem(TOKEN_KEY)));

  const signOutLocally = useCallback(() => {
    localStorage.removeItem(TOKEN_KEY);
    setUser(null);
  }, []);

  useEffect(() => {
    if (!localStorage.getItem(TOKEN_KEY)) return;
    api.get('/auth/me')
      .then(({ data }) => (data.user.is_moderator ? setUser(data.user) : signOutLocally()))
      .catch(signOutLocally)
      .finally(() => setChecking(false));
  }, [signOutLocally]);

  useEffect(() => {
    window.addEventListener('admin:signed-out', signOutLocally);
    return () => window.removeEventListener('admin:signed-out', signOutLocally);
  }, [signOutLocally]);

  // Step 1: email + password. The server answers with a short-lived challenge and, on first sign-in, the authenticator secret.
  const login = async (email, password) => {
    try {
      const { data } = await api.post('/auth/staff/login', { email, password });
      return { success: true, step: data.status === 'two_factor_setup' ? 'setup' : 'code', challenge: data.challenge, secret: data.secret, otpauthUrl: data.otpauth_url };
    } catch (error) {
      return { success: false, error: errorMessage(error, 'Could not sign in.') };
    }
  };

  // Step 2: the 6-digit Google Authenticator code. Only now is a dashboard token issued.
  const verifyCode = async (challenge, code) => {
    try {
      const { data } = await api.post('/auth/staff/two-factor', { challenge, code });
      localStorage.setItem(TOKEN_KEY, data.token);
      setUser(data.user);
      return { success: true };
    } catch (error) {
      const expired = Boolean(error?.response?.data?.errors?.challenge);
      return { success: false, expired, error: errorMessage(error, 'Could not verify the code.') };
    }
  };

  const logout = async () => {
    await api.post('/auth/logout').catch(() => {});
    signOutLocally();
  };

  return <AuthContext.Provider value={{ user, checking, login, verifyCode, logout }}>{children}</AuthContext.Provider>;
}

// eslint-disable-next-line react-refresh/only-export-components
export const useAuth = () => useContext(AuthContext);
