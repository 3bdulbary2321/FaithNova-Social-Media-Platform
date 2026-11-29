import { useEffect, useState } from 'react';
import { Search, Send, X } from 'lucide-react';
import Modal from './Modal';
import Avatar from './Avatar';
import { errorMessage, moderation } from '../api/client';
import { useAuth } from '../context/AuthContext';

/** The backend accepts up to this many members in one message. */
const MAX_RECIPIENTS = 100;

/**
 * Search the platform's members as you type and pick who to message.
 * Results come from the same member search as the Users page (name, username or email).
 */
function RecipientPicker({ selected, onChange }) {
  const { user: me } = useAuth();
  const [query, setQuery] = useState('');
  const [results, setResults] = useState([]);
  const [searching, setSearching] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const term = query.trim();
    if (!term) { setResults([]); setError(''); return undefined; }
    let active = true;
    const timer = setTimeout(() => {
      setSearching(true);
      moderation.users({ search: term, per_page: 8 })
        .then(page => { if (active) { setResults(page.data.filter(member => member.id !== me.id)); setError(''); } })
        .catch(failure => { if (active) setError(errorMessage(failure, 'Could not search members.')); })
        .finally(() => { if (active) setSearching(false); });
    }, 250);
    return () => { active = false; clearTimeout(timer); };
  }, [query, me.id]);

  const isSelected = member => selected.some(chosen => chosen.id === member.id);
  const toggle = member => onChange(isSelected(member) ? selected.filter(chosen => chosen.id !== member.id) : [...selected, member]);
  const full = selected.length >= MAX_RECIPIENTS;

  return (
    <div className="space-y-2">
      {selected.length > 0 && (
        <ul className="flex flex-wrap gap-1.5" aria-label="Selected members">
          {selected.map(member => (
            <li key={member.id} className="chip gap-1.5 bg-accent-soft py-1 pl-1 pr-1.5 text-accent">
              <Avatar user={member} size={20} />
              <span className="max-w-40 truncate">{member.name}</span>
              <button type="button" onClick={() => toggle(member)} className="rounded-full p-0.5 hover:bg-surface" aria-label={`Remove ${member.name}`}><X size={13} /></button>
            </li>
          ))}
        </ul>
      )}
      <label className="relative block">
        <span className="sr-only">Search members</span>
        <Search size={16} className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
        <input
          className="input pl-9!"
          type="search"
          placeholder={full ? `You can message up to ${MAX_RECIPIENTS} members at once` : 'Search by name, username or email'}
          value={query}
          disabled={full}
          autoFocus={!selected.length}
          onChange={event => setQuery(event.target.value)}
          onKeyDown={event => {
            // Enter adds the first match instead of submitting the form.
            if (event.key === 'Enter') {
              event.preventDefault();
              const first = results.find(member => !isSelected(member));
              if (first) { toggle(first); setQuery(''); }
            }
          }}
        />
      </label>
      {query.trim() && (
        <div className="max-h-56 overflow-y-auto rounded-xl border border-line" role="listbox" aria-label="Matching members" aria-multiselectable="true">
          {error ? <p className="px-3 py-2.5 text-sm text-danger" role="alert">{error}</p>
            : searching && !results.length ? <p className="px-3 py-2.5 text-sm text-muted" role="status">Searching…</p>
            : !results.length ? <p className="px-3 py-2.5 text-sm text-muted">No members match “{query.trim()}”.</p>
            : results.map(member => {
              const chosen = isSelected(member);
              return (
                <button key={member.id} type="button" role="option" aria-selected={chosen} disabled={!chosen && full}
                  onClick={() => toggle(member)}
                  className={`flex w-full items-center gap-3 border-b border-line px-3 py-2 text-left last:border-b-0 hover:bg-soft disabled:opacity-50 ${chosen ? 'bg-accent-soft' : ''}`}>
                  <Avatar user={member} size={30} />
                  <span className="min-w-0 flex-1">
                    <span className="block truncate text-sm font-medium">{member.name}</span>
                    <span className="block truncate text-xs text-muted">@{member.username}{member.is_moderator ? ` · ${member.role}` : ''}{member.is_blocked ? ' · blocked' : ''}</span>
                  </span>
                  <span className={`text-xs font-medium ${chosen ? 'text-accent' : 'text-muted'}`}>{chosen ? 'Added' : 'Add'}</span>
                </button>
              );
            })}
        </div>
      )}
    </div>
  );
}

/** Compose a message to members picked by search (pre-filled with `recipients`) or to everyone. */
export default function SendNotificationModal({ recipients = [], defaultTitle = '', defaultBody = '', onClose, onSent }) {
  const [audience, setAudience] = useState('users');
  const [selected, setSelected] = useState(recipients);
  const [title, setTitle] = useState(defaultTitle);
  const [body, setBody] = useState(defaultBody);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const missingRecipients = audience === 'users' && selected.length === 0;

  const submit = async event => {
    event.preventDefault();
    if (missingRecipients) { setError('Choose at least one member to message.'); return; }
    setBusy(true); setError('');
    try {
      const result = await moderation.sendNotification({
        audience,
        user_ids: audience === 'users' ? selected.map(member => member.id) : undefined,
        title, body,
      });
      onSent?.(result.message);
      onClose();
    } catch (failure) {
      setError(errorMessage(failure));
      setBusy(false);
    }
  };

  const option = (value, label) => (
    <label className={`btn-ghost cursor-pointer ${audience === value ? 'border-accent text-accent' : ''}`}>
      <input type="radio" name="audience" className="sr-only" checked={audience === value} onChange={() => setAudience(value)} />
      {label}
    </label>
  );

  return (
    <Modal title="Send notification" onClose={onClose} footer={<>
      <button type="button" className="btn-ghost" onClick={onClose}>Cancel</button>
      <button type="submit" form="send-notification" className="btn-primary" disabled={busy || missingRecipients || !title.trim() || !body.trim()}>
        <Send size={15} />{busy ? 'Sending…' : audience === 'users' && selected.length > 1 ? `Send to ${selected.length}` : 'Send'}
      </button>
    </>}>
      <form id="send-notification" onSubmit={submit} className="space-y-4">
        <fieldset className="space-y-2">
          <legend className="mb-1.5 text-xs font-medium text-muted">Send to</legend>
          <div className="flex flex-wrap gap-2">
            {option('users', selected.length === 1 ? selected[0].name : selected.length > 1 ? `${selected.length} members` : 'Specific members')}
            {option('all', 'All members')}
          </div>
          {audience === 'users' && <RecipientPicker selected={selected} onChange={setSelected} />}
        </fieldset>
        <label className="block">
          <span className="mb-1.5 block text-xs font-medium text-muted">Title</span>
          <input className="input" value={title} maxLength={120} onChange={e => setTitle(e.target.value)} required />
        </label>
        <label className="block">
          <span className="mb-1.5 block text-xs font-medium text-muted">Message</span>
          <textarea className="input min-h-28" value={body} maxLength={2000} onChange={e => setBody(e.target.value)} required />
        </label>
        {audience === 'all' && <p className="rounded-xl bg-warn-soft px-3 py-2 text-xs text-warn">This goes to every active member of the platform.</p>}
        {error && <p className="text-sm text-danger" role="alert">{error}</p>}
      </form>
    </Modal>
  );
}
