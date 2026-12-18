import { Navigate, Route, Routes } from 'react-router-dom';
import { useAuth } from './context/AuthContext';
import Layout from './components/Layout';
import { Loading } from './components/States';
import Login from './pages/Login';
import Overview from './pages/Overview';
import Reports from './pages/Reports';
import UsersPage from './pages/Users';
import Notifications from './pages/Notifications';
import Topics from './pages/Topics';
import AiModeration from './pages/AiModeration';

export default function App() {
  const { user, checking } = useAuth();

  if (checking) return <Loading label="Checking your session…" />;
  if (!user) return <Routes><Route path="*" element={<Login />} /></Routes>;

  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Overview />} />
        <Route path="reports" element={<Reports />} />
        <Route path="ai-moderation" element={<AiModeration />} />
        <Route path="users" element={<UsersPage />} />
        {user.is_admin && <Route path="topics" element={<Topics />} />}
        <Route path="notifications" element={<Notifications />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Route>
    </Routes>
  );
}
