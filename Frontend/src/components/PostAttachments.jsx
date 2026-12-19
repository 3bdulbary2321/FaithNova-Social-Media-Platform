import { useEffect, useRef, useState } from 'react';
import { ArrowUpRight, ChevronLeft, ChevronRight, FileText, Play, X } from 'lucide-react';

const GRID_LIMIT = 4;

/** Full-screen viewer for a post's photos and videos, with previous/next and arrow-key navigation. */
function Lightbox({ items, index, onIndex, onClose }) {
  const ref = useRef(null);
  const item = items[index];
  const many = items.length > 1;
  const go = step => onIndex((index + step + items.length) % items.length);

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog.open) dialog.showModal();
    return () => { if (dialog.open) dialog.close(); };
  }, []);

  const onKeyDown = event => {
    if (!many) return;
    if (event.key === 'ArrowRight') go(1);
    else if (event.key === 'ArrowLeft') go(-1);
  };
  const closeOnBackground = event => { if (event.target === ref.current || event.target.classList.contains('lightbox-stage')) onClose(); };

  return <dialog ref={ref} className="lightbox" aria-label="Attachment viewer" onCancel={event => { event.preventDefault(); onClose(); }} onClick={closeOnBackground} onKeyDown={onKeyDown}>
    <div className="lightbox-stage">
      {item.type === 'video'
        ? <video key={item.url} src={item.url} controls autoPlay playsInline />
        : <img key={item.url} src={item.url} alt={item.alt} />}
    </div>
    {many && <p className="lightbox-counter" aria-live="polite">{index + 1} / {items.length}</p>}
    <button type="button" className="lightbox-button lightbox-close" onClick={onClose} aria-label="Close viewer"><X size={22} /></button>
    {many && <>
      <button type="button" className="lightbox-button lightbox-prev" onClick={() => go(-1)} aria-label="Previous attachment"><ChevronLeft size={24} /></button>
      <button type="button" className="lightbox-button lightbox-next" onClick={() => go(1)} aria-label="Next attachment"><ChevronRight size={24} /></button>
    </>}
  </dialog>;
}

/**
 * Every attachment of a post. Photos and videos form a gallery: a single one is shown whole at its own
 * proportions, several are laid out in a grid and open full screen. PDFs are listed below as links.
 */
export default function PostAttachments({ attachments = [], title, expanded = false }) {
  const [viewing, setViewing] = useState(null);
  const visual = attachments.filter(item => item.type === 'image' || item.type === 'video').map((item, index) => ({ ...item, alt: `${title} – attachment ${index + 1}` }));
  const documents = attachments.filter(item => item.type === 'document');
  if (!visual.length && !documents.length) return null;

  const single = visual.length === 1 ? visual[0] : null;
  const shown = visual.slice(0, GRID_LIMIT);
  const hiddenCount = visual.length - shown.length;
  const size = expanded ? ' is-expanded' : '';

  return <div className="post-attachments">
    {single?.type === 'video' && <video className={`post-single-video${size}`} src={single.url} controls preload="metadata" playsInline />}
    {single?.type === 'image' && <button type="button" className={`post-single-image${size}`} onClick={() => setViewing(0)} aria-label={`View image from ${title}`}>
      <img className="single-backdrop" src={single.url} alt="" aria-hidden="true" />
      <img className="single-photo" src={single.url} alt={single.alt} loading="lazy" />
    </button>}
    {visual.length > 1 && <div className={`post-gallery count-${shown.length}${size}`}>
      {shown.map((item, index) => <button key={item.id ?? item.url} type="button" className="gallery-item" onClick={() => setViewing(index)}
        aria-label={`${item.type === 'video' ? 'Play video' : 'View image'} ${index + 1} of ${visual.length}`}>
        {item.type === 'video'
          ? <><video src={`${item.url}#t=0.1`} muted playsInline preload="metadata" /><span className="gallery-play"><Play size={20} fill="currentColor" /></span></>
          : <img src={item.url} alt={item.alt} loading="lazy" />}
        {hiddenCount > 0 && index === shown.length - 1 && <span className="gallery-more">+{hiddenCount}</span>}
      </button>)}
    </div>}
    {documents.map(item => <a key={item.id ?? item.url} href={item.url} className="attachment-link" target="_blank" rel="noreferrer">
      <FileText size={20} /><span dir="auto">{item.name}<small>PDF document · Open in a new tab</small></span><ArrowUpRight size={16} />
    </a>)}
    {viewing !== null && <Lightbox items={visual} index={viewing} onIndex={setViewing} onClose={() => setViewing(null)} />}
  </div>;
}
