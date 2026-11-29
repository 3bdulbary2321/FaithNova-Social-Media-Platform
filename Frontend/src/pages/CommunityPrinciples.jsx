import { Link } from 'react-router-dom';
import { ArrowUpRight } from 'lucide-react';
import { communityGuidelines } from '../content/communityPrinciples';

export default function CommunityPrinciples() {
  return (
    <div className="principles-page">
      <div className="page-heading"><div>
        <p className="eyebrow">How we talk to each other</p>
        <h1>Community principles</h1>
        <p>Different perspectives, shared respect. Bring your curiosity, cite your sources, and make room for another point of view.</p>
      </div></div>
      <ol className="principles-list">
        {communityGuidelines.map(guide => (
          <li key={guide.id} className="principle-card">
            <span className="principle-number" aria-hidden="true">{guide.number}</span>
            <div>
              <h2>{guide.title}</h2>
              <p>{guide.description}</p>
            </div>
          </li>
        ))}
      </ol>
      <p className="principles-note">Content that breaks these principles can be reported from any post or comment. Our moderators review every report.</p>
      <Link to="/" className="button primary">Back to discussions <ArrowUpRight size={16} /></Link>
    </div>
  );
}
