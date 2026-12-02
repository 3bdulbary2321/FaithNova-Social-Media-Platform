import React, { createContext, useContext, useEffect, useState } from 'react';

const ThemeContext = createContext();
const PREFERENCES = ['light', 'dark', 'system'];
const systemQuery = () => window.matchMedia('(prefers-color-scheme: dark)');

/**
 * Light or dark appearance. The member can pick one, or follow their device setting ("system").
 */
export function ThemeProvider({ children }) {
  const [preference, setPreference] = useState(() => {
    const saved = localStorage.getItem('faithnova_theme');
    return PREFERENCES.includes(saved) ? saved : 'system';
  });
  const [systemIsDark, setSystemIsDark] = useState(() => systemQuery().matches);

  useEffect(() => {
    const query = systemQuery();
    const update = event => setSystemIsDark(event.matches);
    query.addEventListener('change', update);
    return () => query.removeEventListener('change', update);
  }, []);

  const theme = preference === 'system' ? (systemIsDark ? 'dark' : 'light') : preference;

  useEffect(() => {
    const root = document.documentElement;
    root.classList.toggle('dark', theme === 'dark');
    root.classList.toggle('light', theme === 'light');
  }, [theme]);

  useEffect(() => { localStorage.setItem('faithnova_theme', preference); }, [preference]);

  const toggleTheme = () => setPreference(theme === 'dark' ? 'light' : 'dark');
  const isDark = theme === 'dark';

  return (
    <ThemeContext.Provider value={{ theme, preference, setPreference, toggleTheme, isDark }}>
      {children}
    </ThemeContext.Provider>
  );
}

export function useTheme() {
  const context = useContext(ThemeContext);
  if (!context) {
    throw new Error('useTheme must be used within a ThemeProvider');
  }
  return context;
}
