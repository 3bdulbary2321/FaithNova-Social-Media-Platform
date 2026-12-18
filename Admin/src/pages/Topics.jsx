import { useCallback, useEffect, useState } from 'react';
import { useOutletContext } from 'react-router-dom';
import { BookOpen, Pencil, Plus, Trash2 } from 'lucide-react';
import { errorMessage, topics } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { PageHeader } from '../components/Layout';
import Modal from '../components/Modal';
import ConfirmDialog from '../components/ConfirmDialog';
import { Empty, ErrorState, Loading } from '../components/States';
import { useLiveRefresh } from '../hooks/useLiveRefresh';

/** Preview of the /topics/... address the server will create from the name. */
const slugPreview = name => name.normalize('NFKD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

function TopicForm({ topic, onClose, onSaved }) {
  const editing = Boolean(topic);
  const [name, setName] = useState(topic?.name ?? '');
  const [description, setDescription] = useState(topic?.description ?? '');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const submit = async event => {
    event.preventDefault();
    setBusy(true); setError('');
    try {
      const body = { name: name.trim(), description: description.trim() || null };
      const saved = editing ? await topics.update(topic.id, body) : await topics.create(body);
      onSaved(saved, editing);
    } catch (failure) {
      setError(errorMessage(failure, 'Could not save the topic.'));
      setBusy(false);
    }
  };

  const slug = editing ? topic.slug : slugPreview(name);

  return (
    <Modal title={editing ? 'Edit topic' : 'Add a topic'} onClose={onClose}
      footer={<>
        <button type="button" className="btn-ghost" onClick={onClose} disabled={busy}>Cancel</button>
        <button type="submit" form="topic-form" className="btn-primary" disabled={busy || !name.trim()}>{busy ? 'Saving…' : editing ? 'Save changes' : 'Add topic'}</button>
      </>}>
      <form id="topic-form" onSubmit={submit} className="space-y-4">
        <label className="block">
          <span className="mb-1.5 block text-xs font-medium text-muted">Name</span>
          <input className="input" value={name} onChange={e => setName(e.target.value)} maxLength={100} placeholder="e.g. Quantum Biology" required autoFocus />
          <span className="mt-1.5 block text-xs text-muted">
            {slug ? <>Page address: <code className="font-mono">/topics/{slug}</code>{editing && ' (stays the same when you rename, so links keep working)'}</> : 'Use letters or numbers in the name.'}
          </span>
        </label>
        <label className="block">
          <span className="mb-1.5 block text-xs font-medium text-muted">Description <span className="font-normal">(optional)</span></span>
          <textarea className="input min-h-24" value={description} onChange={e => setDescription(e.target.value)} maxLength={1000} placeholder="What kind of discussions belong in this topic?" />
        </label>
        {error && <p className="rounded-xl bg-danger-soft px-3 py-2 text-sm text-danger" role="alert">{error}</p>}
      </form>
    </Modal>
  );
}

export default function Topics() {
  const { notify } = useOutletContext();
  const { user } = useAuth();
  const canEdit = user.is_admin;
  const [list, setList] = useState(null);
  const [error, setError] = useState('');
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);

  const load = useCallback(() => {
    setError('');
    topics.list().then(setList).catch(failure => setError(errorMessage(failure, 'Could not load topics.')));
  }, []);

  useEffect(() => { load(); }, [load]);
  useLiveRefresh(load, ['categories.changed']);

  const saved = (topic, wasEditing) => {
    setEditing(null);
    notify(wasEditing ? `Saved “${topic.name}”.` : `Added “${topic.name}”. It’s now visible on the platform.`);
    load();
  };
  const deleted = (topic, removedPosts) => {
    setDeleting(null);
    notify(removedPosts ? `Deleted “${topic.name}” and its ${removedPosts} ${removedPosts === 1 ? 'post' : 'posts'}.` : `Deleted “${topic.name}”.`, { type: 'info' });
    load();
  };

  return (
    <>
      <PageHeader
        title="Topics"
        subtitle={canEdit ? 'The disciplines members can post in and follow. Changes appear on the platform straight away.' : 'The disciplines members can post in and follow. Only an administrator can add or edit topics.'}
        actions={canEdit && <button type="button" className="btn-primary" onClick={() => setEditing('new')}><Plus size={15} />Add topic</button>}
      />

      {error ? <ErrorState message={error} onRetry={load} />
        : !list ? <Loading />
        : list.length === 0 ? <div className="card"><Empty icon={BookOpen} title="No topics yet">{canEdit ? 'Add the first topic so members can start posting.' : 'An administrator needs to add the first topic.'}</Empty></div>
        : (
          <div className="card divide-y divide-line">
            {list.map(topic => (
              <div key={topic.id} className="flex flex-wrap items-start gap-3 px-5 py-4 sm:flex-nowrap">
                <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent"><BookOpen size={17} /></span>
                <div className="min-w-0 flex-1">
                  <p className="font-medium">{topic.name}</p>
                  <p className="font-mono text-xs text-muted">/topics/{topic.slug}</p>
                  {topic.description && <p className="mt-1 text-sm text-muted">{topic.description}</p>}
                </div>
                <span className="chip shrink-0 bg-soft text-muted">{topic.posts_count ?? 0} published {topic.posts_count === 1 ? 'post' : 'posts'}</span>
                <div className="flex shrink-0 gap-1">
                  {canEdit && <button type="button" className="grid size-8 place-items-center rounded-lg text-muted hover:bg-soft hover:text-ink" onClick={() => setEditing(topic)} aria-label={`Edit ${topic.name}`} title="Edit"><Pencil size={16} /></button>}
                  <button type="button" className="grid size-8 place-items-center rounded-lg text-muted hover:bg-danger-soft hover:text-danger" onClick={() => setDeleting(topic)} aria-label={`Delete ${topic.name}`} title="Delete"><Trash2 size={16} /></button>
                </div>
              </div>
            ))}
          </div>
        )}

      {editing && <TopicForm topic={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={saved} />}
      {deleting && <ConfirmDialog title="Delete topic?" confirmLabel="Delete topic" busyLabel="Deleting…"
        message={`“${deleting.name}” will disappear from the platform’s sidebar, and members who follow it will stop seeing it in their interests. Every post in this topic will be permanently deleted too${deleting.posts_count ? ` (${deleting.posts_count} published, plus any waiting for review)` : ', including any waiting for review'}, along with their comments and reactions. Each author is told their posts were removed. This can’t be undone.`}
        onConfirm={async () => {
          let result;
          try { result = await topics.remove(deleting.id); } catch (failure) { throw new Error(errorMessage(failure, 'Could not delete the topic.')); }
          deleted(deleting, result.deleted_posts_count);
        }}
        onClose={() => setDeleting(null)} />}
    </>
  );
}
