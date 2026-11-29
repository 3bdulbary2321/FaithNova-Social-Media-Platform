import { useCallback, useEffect, useState } from 'react';
import { useOutletContext } from 'react-router-dom';
import { AlertTriangle, Ban, CheckCircle2, RefreshCw, Save, Sparkles, Trash2 } from 'lucide-react';
import { ai, errorMessage, moderation } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { useToast } from '../context/ToastContext';
import { PageHeader } from '../components/Layout';
import Avatar from '../components/Avatar';
import Modal from '../components/Modal';
import Pagination from '../components/Pagination';
import { Empty, ErrorState, Loading, timeAgo } from '../components/States';
import { useLiveRefresh } from '../hooks/useLiveRefresh';

const TABS = [
  { key: 'review', label: 'Needs review' },
  { key: 'passed', label: 'Passed AI' },
  { key: 'removed', label: 'Removed by AI' },
  { key: 'failed', label: 'Check failed' },
  { key: 'all', label: 'All checked' },
];

const STATUS = {
  pending: { label: 'Held for review', className: 'bg-warn-soft text-warn' },
  rejected: { label: 'Removed by AI', className: 'bg-danger-soft text-danger' },
  published: { label: 'Published', className: 'bg-success-soft text-success' },
};

function outcomeFor(score, settings) {
  if (score == null) return 'review';
  if (score >= settings.delete_threshold) return 'remove';
  if (score >= settings.review_threshold) return 'review';
  return 'allow';
}

const OUTCOME = {
  remove: { label: 'Delete immediately', className: 'bg-danger-soft text-danger' },
  review: { label: 'Admin must decide', className: 'bg-warn-soft text-warn' },
  allow: { label: 'Fine — publish', className: 'bg-success-soft text-success' },
};

function ScoreBadge({ score, settings }) {
  const outcome = OUTCOME[outcomeFor(score, settings)];
  return (
    <span className={`grid size-12 shrink-0 place-items-center rounded-xl text-lg font-bold tabular-nums ${outcome.className}`} title="AI violation score (1–100)">
      {score ?? '–'}
    </span>
  );
}

/** Visual 1–100 scale showing which scores publish, wait for a moderator, or get removed. */
function ThresholdScale({ review, remove }) {
  const allowWidth = Math.max(review - 1, 0);
  const reviewWidth = Math.max(remove - review, 0);
  return (
    <div>
      <div className="flex h-3 overflow-hidden rounded-full" aria-hidden="true">
        <div className="bg-success" style={{ width: `${allowWidth}%` }} />
        <div className="bg-warn" style={{ width: `${reviewWidth}%` }} />
        <div className="flex-1 bg-danger" />
      </div>
      <ul className="mt-2 space-y-1 text-xs">
        <li className="flex justify-between gap-2"><span className="font-medium text-success">1 – {review - 1}</span><span className="text-muted">Fine, stays published</span></li>
        <li className="flex justify-between gap-2"><span className="font-medium text-warn">{review} – {remove - 1}</span><span className="text-muted">Hidden, admin makes the final decision</span></li>
        <li className="flex justify-between gap-2"><span className="font-medium text-danger">{remove} – 100</span><span className="text-muted">Removed immediately</span></li>
      </ul>
    </div>
  );
}

function SettingsCard({ settings, canEdit, onSaved, notify }) {
  const [form, setForm] = useState(settings);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => { setForm(settings); }, [settings]);

  const review = Number(form.review_threshold) || 1;
  const remove = Number(form.delete_threshold) || 100;
  const invalid = review < 1 || remove > 100 || review >= remove;
  const changed = ['ai_enabled', 'policy', 'review_threshold', 'delete_threshold'].some(key => String(form[key] ?? '') !== String(settings[key] ?? ''));

  const save = async () => {
    setBusy(true); setError('');
    try {
      const result = await ai.saveSettings({
        ai_enabled: form.ai_enabled,
        policy: form.policy?.trim() ? form.policy : null,
        review_threshold: review,
        delete_threshold: remove,
      });
      notify(result.message);
      onSaved(result.data);
    } catch (failure) {
      setError(errorMessage(failure));
      notify('Could not save the AI settings.', { type: 'error' });
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="card p-5">
      <div className="flex items-center justify-between gap-3">
        <h2 className="font-semibold">Policy & thresholds</h2>
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" className="accent-[var(--accent)]" checked={form.ai_enabled} disabled={!canEdit}
            onChange={e => setForm({ ...form, ai_enabled: e.target.checked })} />
          AI checks on
        </label>
      </div>

      <div className="mt-4 grid grid-cols-2 gap-3">
        <label className="block">
          <span className="mb-1.5 block text-xs font-medium text-muted">Admin review from</span>
          <input type="number" min={1} max={99} className="input" value={form.review_threshold} disabled={!canEdit}
            onChange={e => setForm({ ...form, review_threshold: e.target.value })} />
        </label>
        <label className="block">
          <span className="mb-1.5 block text-xs font-medium text-muted">Delete from</span>
          <input type="number" min={2} max={100} className="input" value={form.delete_threshold} disabled={!canEdit}
            onChange={e => setForm({ ...form, delete_threshold: e.target.value })} />
        </label>
      </div>
      <div className="mt-4">
        {invalid
          ? <p className="text-xs text-danger">Use numbers from 1 to 100, with the review number lower than the delete number.</p>
          : <ThresholdScale review={review} remove={remove} />}
      </div>

      <label className="mt-5 block">
        <span className="mb-1.5 flex items-center justify-between text-xs font-medium text-muted">
          Community policy the AI checks against
          {canEdit && form.policy && <button type="button" className="font-semibold text-accent" onClick={() => setForm({ ...form, policy: '' })}>Use default</button>}
        </span>
        <textarea className="input min-h-56 font-mono text-xs leading-relaxed" maxLength={5000} disabled={!canEdit}
          value={form.policy ?? ''} placeholder={settings.default_policy}
          onChange={e => setForm({ ...form, policy: e.target.value })} />
        {!form.policy && <span className="mt-1 block text-xs text-muted">Empty means the default policy shown above is used.</span>}
      </label>

      {error && <p className="mt-3 text-sm text-danger" role="alert">{error}</p>}
      {canEdit
        ? <button type="button" className="btn-primary mt-4 w-full" disabled={busy || invalid || !changed} onClick={save}><Save size={15} />{busy ? 'Saving…' : 'Save settings'}</button>
        : <p className="mt-4 text-xs text-muted">Only administrators can change these settings.</p>}
    </section>
  );
}

function TestCard({ settings }) {
  const notify = useToast();
  const [title, setTitle] = useState('');
  const [content, setContent] = useState('');
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');

  const run = async event => {
    event.preventDefault();
    setBusy(true); setError(''); setResult(null);
    try {
      setResult(await ai.test({ title: title || undefined, content }));
      notify('Policy test finished. See the result below.', { type: 'info' });
    } catch (failure) {
      setError(errorMessage(failure, 'Gemini could not be reached.'));
      notify('The policy test failed. Gemini could not be reached.', { type: 'error' });
    } finally {
      setBusy(false);
    }
  };

  const outcome = result && OUTCOME[result.outcome];

  return (
    <form className="card p-5" onSubmit={run}>
      <h2 className="font-semibold">Try a post</h2>
      <p className="mt-0.5 text-xs text-muted">Scores sample text with the saved policy. Nothing is published.</p>
      <input className="input mt-4" placeholder="Title (optional)" value={title} maxLength={255} onChange={e => setTitle(e.target.value)} />
      <textarea className="input mt-2 min-h-24" placeholder="Post text" required value={content} maxLength={20000} onChange={e => setContent(e.target.value)} />
      <button type="submit" className="btn-ghost mt-3 w-full" disabled={busy || !content.trim()}><Sparkles size={15} />{busy ? 'Asking Gemini…' : 'Check with Gemini'}</button>
      {error && <p className="mt-3 text-sm text-danger" role="alert">{error}</p>}
      {result && (
        <div className="mt-4 flex gap-3 rounded-xl border border-line bg-soft p-3">
          <ScoreBadge score={result.score} settings={settings} />
          <div className="min-w-0 text-sm">
            <span className={`chip ${outcome.className}`}>{outcome.label}</span>
            <p className="mt-1.5">{result.reason}</p>
          </div>
        </div>
      )}
    </form>
  );
}

function DecisionModal({ post, action, onClose, onDone }) {
  const author = post.author;
  const [note, setNote] = useState('');
  const [notifyAuthor, setNotifyAuthor] = useState(true);
  const [alsoBlock, setAlsoBlock] = useState(action === 'block');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const titles = { approve: 'Approve and publish this post?', delete: 'Delete this post permanently?', block: `Block @${author?.username}?` };
  const blockable = author && !author.is_blocked && !author.is_moderator;

  const submit = async () => {
    setBusy(true); setError('');
    const messages = [];
    try {
      if (action !== 'block') {
        const result = await ai.decide(post.id, { action, reason: note || undefined, notify_author: notifyAuthor });
        messages.push(result.message);
      }
      if (alsoBlock && blockable) {
        const result = await moderation.blockUser(author.id, note || `Post "${post.title}" broke the community policy.`);
        messages.push(result.message);
      }
      onDone(messages.join(' '));
    } catch (failure) {
      setError([...messages, errorMessage(failure)].join(' '));
      setBusy(false);
    }
  };

  const confirmLabel = { approve: 'Approve & publish', delete: alsoBlock ? 'Delete & block author' : 'Delete post', block: 'Block account' }[action];

  return (
    <Modal title={titles[action]} onClose={onClose} footer={<>
      <button type="button" className="btn-ghost" onClick={onClose}>Cancel</button>
      <button type="button" className={action === 'approve' ? 'btn-primary' : 'btn-danger'} disabled={busy} onClick={submit}>{busy ? 'Working…' : confirmLabel}</button>
    </>}>
      <p className="text-sm text-muted">
        {action === 'approve' && 'The post becomes visible to everyone.'}
        {action === 'delete' && 'The post and its attachments are deleted for good.'}
        {action === 'block' && `${author?.name} is signed out everywhere and cannot sign in again until unblocked.`}
      </p>
      <label className="block">
        <span className="mb-1.5 block text-xs font-medium text-muted">{action === 'block' ? 'Reason (shown to the member)' : 'Note to the author (optional)'}</span>
        <textarea className="input min-h-20" value={note} maxLength={500} onChange={e => setNote(e.target.value)} />
      </label>
      <div className="space-y-2 text-sm">
        {action !== 'block' && (
          <label className="flex items-center gap-2"><input type="checkbox" className="accent-[var(--accent)]" checked={notifyAuthor} onChange={e => setNotifyAuthor(e.target.checked)} />Notify the author</label>
        )}
        {action === 'delete' && blockable && (
          <label className="flex items-center gap-2"><input type="checkbox" className="accent-[var(--accent)]" checked={alsoBlock} onChange={e => setAlsoBlock(e.target.checked)} />Also block the author's account</label>
        )}
      </div>
      {error && <p className="text-sm text-danger" role="alert">{error}</p>}
    </Modal>
  );
}

function FlaggedPostCard({ post, settings, onDecide, onRescan, rescanning }) {
  const status = STATUS[post.status] ?? STATUS.published;
  const author = post.author;
  const notScored = post.ai_score == null;

  return (
    <article className="card p-5">
      <div className="flex gap-4">
        <ScoreBadge score={post.ai_score} settings={settings} />
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2 text-xs text-muted">
            <span className={`chip ${status.className}`}>{status.label}</span>
            {post.category?.name && <span className="chip bg-soft text-ink">{post.category.name}</span>}
            <span>#{post.id} · checked {timeAgo(post.ai_checked_at)}</span>
          </div>
          <div className="mt-2 flex items-center gap-2 text-xs text-muted">
            <Avatar user={author} size={22} />
            <span className="font-medium text-ink">{author?.name ?? 'Unknown'}</span>
            {author?.username && <span>@{author.username}</span>}
            {author?.is_blocked && <span className="chip bg-danger-soft text-danger">Blocked</span>}
          </div>
        </div>
      </div>

      <div className="mt-4 rounded-xl border border-line bg-soft p-4">
        <h3 className="mb-1 font-semibold">{post.title}</h3>
        <p className="line-clamp-6 whitespace-pre-line text-sm">{post.content}</p>
      </div>

      <p className={`mt-3 flex gap-2 text-sm ${notScored ? 'text-danger' : ''}`}>
        {notScored ? <AlertTriangle size={16} className="mt-0.5 shrink-0" /> : <Sparkles size={16} className="mt-0.5 shrink-0 text-accent" />}
        <span>{post.ai_reason}</span>
      </p>

      <div className="mt-4 flex flex-wrap gap-2">
        {post.status !== 'published' && (
          <button type="button" className="btn-primary" onClick={() => onDecide(post, 'approve')}><CheckCircle2 size={15} />{post.status === 'rejected' ? 'Restore & publish' : 'Approve & publish'}</button>
        )}
        <button type="button" className="btn-danger" onClick={() => onDecide(post, 'delete')}><Trash2 size={15} />Delete post</button>
        {author && !author.is_blocked && !author.is_moderator && (
          <button type="button" className="btn-ghost" onClick={() => onDecide(post, 'block')}><Ban size={15} />Block author</button>
        )}
        <button type="button" className="btn-ghost" disabled={rescanning} onClick={() => onRescan(post)}><RefreshCw size={15} className={rescanning ? 'animate-spin' : ''} />Check again</button>
      </div>
    </article>
  );
}

export default function AiModeration() {
  const { notify } = useOutletContext();
  const { user } = useAuth();
  const [settings, setSettings] = useState(null);
  const [settingsError, setSettingsError] = useState('');
  const [filter, setFilter] = useState('review');
  const [page, setPage] = useState(1);
  const [result, setResult] = useState(null);
  const [error, setError] = useState('');
  const [deciding, setDeciding] = useState(null);
  const [rescanning, setRescanning] = useState(null);

  const loadSettings = useCallback(() => {
    setSettingsError('');
    ai.settings().then(setSettings).catch(failure => setSettingsError(errorMessage(failure, 'Could not load AI settings.')));
  }, []);

  const loadPosts = useCallback(() => {
    setError('');
    ai.posts({ filter, page, per_page: 10 })
      .then(setResult)
      .catch(failure => setError(errorMessage(failure, 'Could not load checked posts.')));
  }, [filter, page]);

  useEffect(() => { loadSettings(); }, [loadSettings]);
  useEffect(() => { loadPosts(); }, [loadPosts]);
  useLiveRefresh(loadPosts, ['posts.changed']);

  const switchTab = key => { setFilter(key); setPage(1); setResult(null); };

  const rescan = async post => {
    setRescanning(post.id);
    try {
      notify((await ai.rescan(post.id)).message);
      loadPosts();
    } catch (failure) {
      notify(errorMessage(failure), { type: 'error' });
    } finally {
      setRescanning(null);
    }
  };

  if (settingsError) return <ErrorState message={settingsError} onRetry={loadSettings} />;
  if (!settings) return <Loading />;

  return (
    <>
      <PageHeader title="AI Moderation"
        subtitle={`Gemini scores every new or edited post from 1 to 100. Scores of ${settings.delete_threshold}+ are removed at once; ${settings.review_threshold}–${settings.delete_threshold - 1} wait for your decision.`}
        actions={settings.gemini_configured
          ? <span className={`chip ${settings.ai_enabled ? 'bg-success-soft text-success' : 'bg-soft text-muted'}`}><Sparkles size={13} />{settings.ai_enabled ? 'Active' : 'Paused'} · {settings.model}</span>
          : <span className="chip bg-danger-soft text-danger"><AlertTriangle size={13} />GEMINI_API_KEY missing</span>} />

      <div className="grid gap-6 xl:grid-cols-[1fr_380px]">
        <div className="min-w-0">
          <div className="mb-4 flex flex-wrap gap-1 border-b border-line">
            {TABS.map(tab => (
              <button key={tab.key} type="button" onClick={() => switchTab(tab.key)}
                className={`-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium ${filter === tab.key ? 'border-accent text-accent' : 'border-transparent text-muted hover:text-ink'}`}>
                {tab.label}
                {result?.counts?.[tab.key] > 0 && <span className={`chip ${tab.key === 'review' ? 'bg-warn text-on-accent' : 'bg-soft text-ink'}`}>{result.counts[tab.key]}</span>}
              </button>
            ))}
          </div>

          {error ? <ErrorState message={error} onRetry={loadPosts} />
            : !result ? <Loading />
            : result.data.data.length === 0
              ? <div className="card"><Empty icon={Sparkles} title={filter === 'review' ? 'Nothing waiting for review' : 'No posts here'}>{filter === 'review' ? 'Posts the AI is unsure about will show up here.' : null}</Empty></div>
              : (
                <div className="space-y-3">
                  {result.data.data.map(post => (
                    <FlaggedPostCard key={post.id} post={post} settings={settings} rescanning={rescanning === post.id}
                      onDecide={(p, action) => setDeciding({ post: p, action })} onRescan={rescan} />
                  ))}
                  <Pagination meta={result.data.meta} onPage={setPage} />
                </div>
              )}
        </div>

        <aside className="space-y-4">
          <SettingsCard settings={settings} canEdit={user.role === 'admin'} onSaved={setSettings} notify={notify} />
          <TestCard settings={settings} />
        </aside>
      </div>

      {deciding && (
        <DecisionModal {...deciding} onClose={() => setDeciding(null)}
          onDone={message => { setDeciding(null); notify(message); loadPosts(); }} />
      )}
    </>
  );
}
