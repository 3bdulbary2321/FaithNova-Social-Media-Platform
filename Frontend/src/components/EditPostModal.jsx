import { useState } from 'react';
import { BookOpen, Check } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import Dialog from './Dialog';

/**
 * Edit the text of one of the member's own posts: title, discipline, content, tags and sources.
 * Attachments stay as they are. The form is mounted only while open, so it always starts from the current post.
 */
export default function EditPostModal({ post, onClose }) {
  const { updatePost, categories } = useAuth();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const options = categories.map(category => category.name);
  if (post.category && !options.includes(post.category)) options.unshift(post.category);

  const submit = async event => {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    const title = values.get('title').trim();
    const content = values.get('content').trim();
    if (title.length < 5 || content.length < 20) { setError('Add a title of at least 5 characters and a discussion of at least 20 characters.'); return; }

    const fields = {
      title,
      content,
      tags: values.get('tags').split(',').map(tag => tag.trim().replace(/^#/, '')).filter(Boolean).slice(0, 5),
      religious_reference: values.get('religiousReference').trim() || null,
      scientific_reference: values.get('scientificReference').trim() || null,
    };
    const category = categories.find(c => c.name === values.get('category'));
    if (category) fields.category_id = category.id;

    setBusy(true);
    setError('');
    try {
      const result = await updatePost(post.id, fields);
      if (result?.success) onClose();
      else setError(result?.error || 'We couldn’t save your changes. Please try again.');
    } finally { setBusy(false); }
  };

  const hasReferences = Boolean(post.religious_reference || post.scientific_reference);
  return <Dialog open onClose={onClose} title="Edit post" description="Update your post. Changed text is checked against the community principles again." busy={busy}>
    <form className="editor-form" onSubmit={submit}>
      <label>Title <input name="title" dir="auto" defaultValue={post.title} minLength={5} maxLength={200} required /></label>
      <label>Discipline <select name="category" defaultValue={post.category} required disabled={!options.length}>{options.map(option => <option key={option}>{option}</option>)}</select></label>
      <label>Your perspective <textarea name="content" dir="auto" rows={7} defaultValue={post.content} minLength={20} required /></label>
      <label>Tags <span className="optional">Optional</span><input name="tags" dir="auto" defaultValue={post.tags.join(', ')} placeholder="e.g. Cosmology, Origins, Time" maxLength={220} /><small>Up to 5 tags, separated by commas.</small></label>
      <details className="editor-references" open={hasReferences || undefined}><summary><BookOpen size={17} />Sources & context <span>Optional</span></summary><div className="editor-reference-fields">
        <label>Faith or historical source<textarea name="religiousReference" dir="auto" rows={3} defaultValue={post.religious_reference || ''} placeholder="Text, author, reference or passage" /></label>
        <label>Scientific source<textarea name="scientificReference" dir="auto" rows={3} defaultValue={post.scientific_reference || ''} placeholder="Paper title, journal, DOI and what it contributes" /></label>
      </div></details>
      {error && <p className="form-error" role="alert">{error}</p>}
      <footer className="dialog-actions"><button className="button" type="button" onClick={onClose} disabled={busy}>Cancel</button><button type="submit" className="button primary" disabled={busy}>{busy ? 'Saving…' : 'Save changes'}<Check size={16} /></button></footer>
    </form>
  </Dialog>;
}
