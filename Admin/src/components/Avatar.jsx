import { useState } from 'react';

export default function Avatar({ user, size = 36 }) {
  const [failedSource, setFailedSource] = useState(null);
  const name = user?.name || '';
  const src = user?.avatar;
  const style = { width: size, height: size, fontSize: size * 0.38 };
  const initials = name.split(/\s+/).filter(Boolean).slice(-2).map(part => part[0]).join('').toUpperCase() || 'FN';

  if (!src || failedSource === src) {
    return <span style={style} role="img" aria-label={name || 'Community member'} className="grid shrink-0 place-items-center rounded-full bg-accent-soft font-semibold text-accent">{initials}</span>;
  }
  return <img src={src} alt={name} style={style} loading="lazy" onError={() => setFailedSource(src)} className="shrink-0 rounded-full object-cover" />;
}
