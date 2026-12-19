import { useEffect, useState } from 'react';
import { FileText, Undo2, X } from 'lucide-react';

const kindOf = file => (file.type.startsWith('image/') ? 'image' : file.type.startsWith('video/') ? 'video' : 'document');

const formatSize = bytes => (bytes >= 1024 * 1024 ? `${(bytes / (1024 * 1024)).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

/** One preview tile: a picture, the first frame of a video, or a document icon. Clicking the preview opens the file. */
function Tile({ kind, url, name, meta, removed = false, actionLabel, onAction, undo = false }) {
  const preview = kind === 'image' && url
    ? <img src={url} alt="" />
    : kind === 'video' && url
      ? <video src={`${url}#t=0.1`} muted playsInline preload="metadata" />
      : <span className="attachment-doc"><FileText size={28} /><small>{kind === 'document' ? 'PDF' : kind}</small></span>;
  return <li className={`attachment-tile${removed ? ' is-removed' : ''}`}>
    {url ? <a className="attachment-preview" href={url} target="_blank" rel="noreferrer" aria-label={`Open ${name}`}>{preview}</a> : <span className="attachment-preview">{preview}</span>}
    <div className="attachment-info"><span dir="auto" title={name}>{name}</span><small>{meta}</small></div>
    <button type="button" className="attachment-action" onClick={onAction} aria-label={actionLabel} title={actionLabel}>{undo ? <Undo2 size={15} /> : <X size={15} />}</button>
  </li>;
}

/** A file picked on this device, previewed through a temporary object URL that is released when the tile goes away. */
function NewFileTile({ file, onRemove }) {
  const [url, setUrl] = useState('');
  useEffect(() => {
    const objectUrl = URL.createObjectURL(file);
    setUrl(objectUrl);
    return () => URL.revokeObjectURL(objectUrl);
  }, [file]);
  return <Tile kind={kindOf(file)} url={url} name={file.name} meta={`New · ${formatSize(file.size)}`} actionLabel={`Remove ${file.name}`} onAction={onRemove} />;
}

/**
 * Previews of a post's attachments: files already saved on the post (which can be marked for removal and kept again)
 * and files just picked for upload (which can be taken out before saving).
 */
export default function AttachmentPreviews({ attachments = [], removedIds = [], onToggleAttachment, files = [], onRemoveFile }) {
  if (!attachments.length && !files.length) return null;
  return <ul className="attachment-grid" aria-label="Attachments">
    {attachments.map(item => {
      const removed = removedIds.includes(item.id);
      return <Tile key={`saved-${item.id}`} kind={item.type} url={item.url} name={item.name} meta={removed ? 'Will be removed' : 'Attached'}
        removed={removed} undo={removed} actionLabel={removed ? `Keep ${item.name}` : `Remove ${item.name}`} onAction={() => onToggleAttachment(item.id)} />;
    })}
    {files.map((file, index) => <NewFileTile key={`new-${file.name}-${file.size}-${file.lastModified}-${index}`} file={file} onRemove={() => onRemoveFile(index)} />)}
  </ul>;
}
