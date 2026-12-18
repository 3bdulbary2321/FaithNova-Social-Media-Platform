import axios from 'axios';

export const TOKEN_KEY = 'faithnova_admin_token';

export const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api';

const api = axios.create({
  baseURL: API_BASE_URL,
  headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  timeout: 15000,
});

api.interceptors.request.use(config => {
  const token = localStorage.getItem(TOKEN_KEY);
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  response => response,
  error => {
    if (error.response?.status === 401 && localStorage.getItem(TOKEN_KEY)) {
      localStorage.removeItem(TOKEN_KEY);
      window.dispatchEvent(new Event('admin:signed-out'));
    }
    return Promise.reject(error);
  },
);

/** Pull a readable message out of a Laravel error response. */
export function errorMessage(error, fallback = 'Something went wrong. Please try again.') {
  const data = error?.response?.data;
  const firstFieldError = data?.errors && Object.values(data.errors)[0]?.[0];
  return firstFieldError || data?.message || fallback;
}

export const moderation = {
  overview: (days = 14) => api.get('/moderation/overview', { params: { days } }).then(r => r.data.data),
  reports: params => api.get('/moderation/reports', { params }).then(r => r.data.data),
  resolveReport: (id, body) => api.post(`/moderation/reports/${id}/resolve`, body).then(r => r.data),
  deletePost: (id, body) => api.delete(`/moderation/posts/${id}`, { data: body }).then(r => r.data),
  users: params => api.get('/moderation/users', { params }).then(r => r.data.data),
  blockUser: (id, reason) => api.post(`/moderation/users/${id}/block`, { reason }).then(r => r.data),
  unblockUser: id => api.post(`/moderation/users/${id}/unblock`).then(r => r.data),
  notifications: params => api.get('/moderation/notifications', { params }).then(r => r.data),
  markRead: ids => api.post('/moderation/notifications/read', ids ? { ids } : {}).then(r => r.data),
  sendNotification: body => api.post('/moderation/notifications/send', body).then(r => r.data),
};

/** Topics (categories) shown in the main platform's sidebar. Creating and editing is admin-only; moderators may also delete. */
export const topics = {
  list: () => api.get('/categories').then(r => r.data.data),
  create: body => api.post('/categories', body).then(r => r.data.data),
  update: (id, body) => api.put(`/categories/${id}`, body).then(r => r.data.data),
  remove: id => api.delete(`/categories/${id}`).then(r => r.data),
};

/** Gemini calls can take a few seconds, so these requests get a longer timeout. */
const AI_TIMEOUT = 45000;

export const ai = {
  settings: () => api.get('/moderation/ai/settings').then(r => r.data.data),
  saveSettings: body => api.put('/moderation/ai/settings', body).then(r => r.data),
  test: body => api.post('/moderation/ai/test', body, { timeout: AI_TIMEOUT }).then(r => r.data.data),
  posts: params => api.get('/moderation/ai/posts', { params }).then(r => r.data),
  decide: (id, body) => api.post(`/moderation/ai/posts/${id}/decision`, body).then(r => r.data),
  rescan: id => api.post(`/moderation/ai/posts/${id}/rescan`, null, { timeout: AI_TIMEOUT }).then(r => r.data),
};

export default api;
