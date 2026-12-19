import { useState } from 'react';
import { BookOpen, Check, FileText, Film, Paperclip, Undo2, X } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import Dialog from './Dialog';

const MAX_ATTACHMENTS = 10;
const MAX_FILE_SIZE = 20 * 1024 * 1024;

const AttachmentIcon = ({ type }) => (type === 'video' ? <Film size={16} /> : <FileText size={16} />);

/**
 * Edit one of the member's own posts: title, discipline, content, tags, sources and attachments.
 * The form is mounted only while open, so it always starts from the current post.
 */
export default function EditPostModal({ post, onClose }) {
  const { updatePost, categories } = useAuth();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [removedIds, setRemovedIds] = useState([]);
  const [newFiles, setNewFiles] = useState([]);
  const options = categories.map(category => category.name);
  if (post.category && !options.includes(post.category)) options.unshift(post.category);
  const attachments = post.attachments || [];
  const attachmentCount = attachments.length - removedIds.length + newFiles.length;

  const toggleRemoved = id => setRemovedIds(previous => (previous.includes(id) ? previous.filter(other => other !== id) : [...previous, id]));

  const selectFiles = event => {
    const selected = Array.from(event.target.files);
    event.target.value = '';
    if (selected.some(file => file.size > MAX_FILE_SIZE)) { setError('Each attachment must be smaller than 20 MB.'); return; }
    if (attachmentCount + selected.length > MAX_ATTACHMENTS) { setError(`A post can have at most ${MAX_ATTACHMENTS} attachments. Remove one before adding more.`); return; }
    setNewFiles(previous => [...previous, ...selected]);
    setError('');
  };

  const submit = async event => {
    event.preventDefault();
    const values = new FormData(event.currentTarget);
    const title = values.get('title').trim();
    const content = values.get('content').trim();
    if (title.length < 5 || content.length < 20) { setError('Add a title of at least 5 characters and a discussion of at least 20 characters.'); return; }

    const formData = new FormData();
    formData.append('title', title);
    formData.append('content', content);
    const category = categories.find(c => c.name === values.get('category'));
    if (category) formData.append('category_id', category.id);
    // Empty fields clear the value on the server (an empty multipart field arrives as null).
    formData.append('religious_reference', values.get('religiousReference').trim());
    formData.append('scientific_reference', values.get('scientificReference').trim());
    const tags = values.get('tags').split(',').map(tag => tag.trim().replace(/^#/, '')).filter(Boolean).slice(0, 5);
    if (tags.length) tags.forEach(tag => formData.append('tags[]', tag));
    else formData.append('tags', '');
    removedIds.forEach(id => formData.append('remove_media[]', id));
    newFiles.forEach(file => formData.append('media[]', file));

    setBusy(true);
    setError('');
    try {
      const result = await updatePost(post.id, formData);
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

      {(attachments.length > 0 || newFiles.length > 0) && <ul className="attachment-list" aria-label="Attachments">
        {attachments.map(item => {
          const removed = removedIds.includes(item.id);
          return <li key={item.id} className={removed ? 'is-removed' : undefined}>
            <span className="attachment-name">{item.type === 'image' ? <img className="attachment-thumb" src={item.url} alt="" /> : <AttachmentIcon type={item.type} />}<span>{item.name}{removed && <small> · will be removed</small>}</span></span>
            <button type="button" className="icon-button" onClick={() => toggleRemoved(item.id)} aria-label={removed ? `Keep ${item.name}` : `Remove ${item.name}`} title={removed ? 'Keep' : 'Remove'}>{removed ? <Undo2 size={16} /> : <X size={16} />}</button>
          </li>;
        })}
        {newFiles.map((file, index) => <li key={`${file.name}-${index}`}>
          <span className="attachment-name"><Paperclip size={16} /><span>{file.name}<small> · new</small></span></span>
          <button type="button" className="icon-button" aria-label={`Remove ${file.name}`} onClick={() => setNewFiles(previous => previous.filter((_, i) => i !== index))}><X size={16} /></button>
        </li>)}
      </ul>}
      {attachmentCount < MAX_ATTACHMENTS && <label className="upload-field"><Paperclip size={18} /><span>Add images, video, or a PDF<small>Up to 20 MB per file · {attachmentCount} of {MAX_ATTACHMENTS} attached</small></span><input type="file" accept="image/*,video/*,application/pdf" multiple onChange={selectFiles} /></label>}

      {error && <p className="form-error" role="alert">{error}</p>}
      <footer className="dialog-actions"><button className="button" type="button" onClick={onClose} disabled={busy}>Cancel</button><button type="submit" className="button primary" disabled={busy}>{busy ? 'Saving…' : 'Save changes'}<Check size={16} /></button></footer>
    </form>
  </Dialog>;
}
