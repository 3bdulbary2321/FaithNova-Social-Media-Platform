import { useEffect, useMemo, useRef, useState } from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { ArrowLeft, ArrowRight, Camera, Check, Orbit } from 'lucide-react';
import Avatar from '../components/Avatar';
import ConfirmDialog from '../components/ConfirmDialog';
import { useAuth } from '../context/AuthContext';

// Values must match User::REFERRAL_SOURCES on the backend.
const REFERRALS = [
  { value: 'friend', label: 'A friend or colleague' },
  { value: 'search', label: 'Searching online' },
  { value: 'social_media', label: 'Social media' },
  { value: 'university', label: 'My university or school' },
  { value: 'religious_community', label: 'My religious community' },
  { value: 'event', label: 'An event or conference' },
  { value: 'other', label: 'Somewhere else' },
];

const STEPS = [
  { id: 'profile', title: 'Welcome! Let’s set up your profile', lead: 'This is how other members will see you.' },
  { id: 'interests', title: 'What would you like to see in your feed?', lead: 'Pick the disciplines you’re curious about. You can choose more than one.' },
  { id: 'institution', title: 'Where do you study or work?', lead: 'Your university, school, or organization.', optional: true },
  { id: 'referral', title: 'How did you hear about FaithNova?', lead: 'It helps us reach more curious minds like you.', optional: true },
  { id: 'photo', title: 'Add a photo and a short bio', lead: 'Help members recognize you. You can always change this later.', optional: true },
];

// Which slide shows the server's validation error for each field.
const STEP_FOR_FIELD = { name: 'profile', username: 'profile', interests: 'interests', institution: 'institution', referral_source: 'referral', bio: 'photo', avatar: 'photo' };
const USERNAME_PATTERN = /^[a-zA-Z0-9_]{3,30}$/;

/** Google accounts start with a generated `member_…` username, so suggest one from the member's name instead. */
function suggestUsername(user) {
  if (user.username && !user.username.startsWith('member_')) return user.username;
  return (user.name || '').normalize('NFKD').replace(/[^a-zA-Z0-9\s_]/g, '').trim().toLowerCase().replace(/\s+/g, '_').slice(0, 30);
}

/**
 * Only ask what the member hasn't already told us. Email sign-up collects name, username and (optionally) institution,
 * so those slides are left out; Google sign-ups still choose a username because theirs is generated.
 * The skipped answers are still sent, pre-filled from the account, so nothing already saved is lost.
 */
function stepsFor(user) {
  const hasProfile = Boolean(user.name?.trim()) && USERNAME_PATTERN.test(user.username || '') && !user.username.startsWith('member_');
  const hasInstitution = Boolean(user.institutionName?.trim());
  return STEPS.filter(item => !(item.id === 'profile' && hasProfile) && !(item.id === 'institution' && hasInstitution));
}

function initialAnswers(user) {
  return {
    name: user.id ? user.name : '',
    username: user.id ? suggestUsername(user) : '',
    interests: (user.interests || []).map(category => category.id),
    institution: user.institutionName || '',
    referral: '',
    bio: '',
    avatarFile: null,
  };
}

function validate(stepId, answers) {
  if (stepId === 'profile') {
    return {
      ...(!answers.name.trim() && { name: 'Please enter your name.' }),
      ...(!USERNAME_PATTERN.test(answers.username.trim()) && { username: 'Use 3–30 letters, numbers, or underscores.' }),
    };
  }
  if (stepId === 'interests' && !answers.interests.length) return { interests: 'Choose at least one discipline.' };
  return {};
}

/**
 * The welcome slides a new member answers once after joining, one question per slide.
 */
export default function Onboarding() {
  const { user, isAuthenticated, categories, completeOnboarding, logout } = useAuth();
  const { state } = useLocation();
  const [step, setStep] = useState(0);
  const [direction, setDirection] = useState('forward');
  const [answers, setAnswers] = useState(() => initialAnswers(user));
  // Decided once, so editing an answer never makes a slide appear or disappear mid-way.
  const [steps] = useState(() => stepsFor(user));
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [busy, setBusy] = useState(false);
  const [confirmingLogout, setConfirmingLogout] = useState(false);
  const headingRef = useRef(null);
  const preview = useMemo(() => (answers.avatarFile ? URL.createObjectURL(answers.avatarFile) : null), [answers.avatarFile]);

  useEffect(() => { headingRef.current?.focus({ preventScroll: true }); }, [step]);
  useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

  const from = state?.from;
  const returnTo = from && from.pathname !== '/welcome' ? `${from.pathname}${from.search ?? ''}${from.hash ?? ''}` : '/';
  if (!isAuthenticated) return <Navigate to="/login" replace />;
  if (!user.needsOnboarding) return <Navigate to={returnTo} replace />;

  const current = steps[step];
  const isLast = step === steps.length - 1;
  const set = (key, value) => { setAnswers(previous => ({ ...previous, [key]: value })); setErrors({}); setFormError(''); };
  const goTo = (index, way) => { setDirection(way); setStep(index); setErrors({}); setFormError(''); };

  const submit = async final => {
    const data = new FormData();
    data.append('name', final.name.trim());
    data.append('username', final.username.trim());
    final.interests.forEach(id => data.append('interests[]', id));
    if (final.institution.trim()) data.append('institution', final.institution.trim());
    if (final.referral) data.append('referral_source', final.referral);
    if (final.bio.trim()) data.append('bio', final.bio.trim());
    if (final.avatarFile) data.append('avatar', final.avatarFile);

    setBusy(true); setErrors({}); setFormError('');
    const result = await completeOnboarding(data);
    setBusy(false);
    if (result.success) return; // The guard above sends the member on once `needsOnboarding` turns false.

    const fieldErrors = Object.fromEntries(Object.entries(result.validationErrors).map(([key, messages]) => [key.split('.')[0], messages[0]]));
    const errorStep = steps.findIndex(item => Object.keys(fieldErrors).some(key => STEP_FOR_FIELD[key] === item.id));
    if (errorStep >= 0) { goTo(errorStep, 'back'); setErrors(fieldErrors); }
    else setFormError(result.error);
  };

  const next = event => {
    event.preventDefault();
    if (busy) return;
    const stepErrors = validate(current.id, answers);
    if (Object.keys(stepErrors).length) { setErrors(stepErrors); return; }
    if (isLast) void submit(answers);
    else goTo(step + 1, 'forward');
  };

  const skip = () => {
    if (busy) return;
    const cleared = { institution: { institution: '' }, referral: { referral: '' }, photo: { bio: '', avatarFile: null } }[current.id];
    const nextAnswers = { ...answers, ...cleared };
    setAnswers(nextAnswers);
    if (isLast) void submit(nextAnswers);
    else goTo(step + 1, 'forward');
  };

  const toggleInterest = id => set('interests', answers.interests.includes(id) ? answers.interests.filter(item => item !== id) : [...answers.interests, id]);
  const fieldError = key => errors[key] && <p className="field-error" role="alert">{errors[key]}</p>;

  const bodies = {
    profile: <>
      <label>Full name<input value={answers.name} onChange={event => set('name', event.target.value)} autoComplete="name" maxLength={100} aria-invalid={Boolean(errors.name)} /></label>
      {fieldError('name')}
      <label>Username<div className="username-field"><span aria-hidden="true">@</span><input value={answers.username} onChange={event => set('username', event.target.value)} autoComplete="username" maxLength={30} aria-invalid={Boolean(errors.username)} /></div><small>Letters, numbers, and underscores. Members can find you by it.</small></label>
      {fieldError('username')}
    </>,
    interests: <>
      {categories.length
        ? <fieldset className="choice-grid interest-grid">
          <legend className="sr-only">Disciplines</legend>
          {categories.map(category => <label key={category.id} className="choice-card"><input type="checkbox" checked={answers.interests.includes(category.id)} onChange={() => toggleInterest(category.id)} /><span>{category.name}</span><Check size={17} className="choice-check" /></label>)}
        </fieldset>
        : <p className="form-error" role="alert">We couldn’t load the disciplines. Please refresh the page.</p>}
      <p className="choice-count">{answers.interests.length ? `${answers.interests.length} selected` : 'Nothing selected yet'}</p>
      {fieldError('interests')}
    </>,
    institution: <>
      <label>University, school, or organization<input value={answers.institution} onChange={event => set('institution', event.target.value)} autoComplete="organization" placeholder="e.g. University of Baghdad" maxLength={150} /></label>
      {fieldError('institution')}
    </>,
    referral: <>
      <fieldset className="choice-list">
        <legend className="sr-only">How you found us</legend>
        {REFERRALS.map(option => <label key={option.value} className="choice-card"><input type="radio" name="referral" value={option.value} checked={answers.referral === option.value} onChange={() => set('referral', option.value)} /><span>{option.label}</span><Check size={17} className="choice-check" /></label>)}
      </fieldset>
      {fieldError('referral_source')}
    </>,
    photo: <>
      <div className="photo-picker">
        <Avatar src={preview || user.avatar} name={answers.name} className="avatar onboarding-avatar" />
        <label className="button"><Camera size={16} />{answers.avatarFile || user.avatar ? 'Change photo' : 'Upload a photo'}<input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={event => set('avatarFile', event.target.files?.[0] || null)} /></label>
      </div>
      {fieldError('avatar')}
      <label>Short bio <span className="optional">Optional</span><textarea value={answers.bio} onChange={event => set('bio', event.target.value)} rows={3} maxLength={1000} placeholder="What questions are you exploring?" /></label>
      {fieldError('bio')}
    </>,
  };

  return <div className="onboarding-page">
    <header className="onboarding-top">
      <span className="brand"><span className="brand-mark"><Orbit size={22} /></span><span>Faith<span className="brand-accent">Nova</span></span></span>
      <button type="button" className="text-button" onClick={() => setConfirmingLogout(true)}>Sign out</button>
    </header>
    <main className="onboarding-card">
      <div className="onboarding-progress" role="progressbar" aria-label="Setup progress" aria-valuemin={1} aria-valuemax={steps.length} aria-valuenow={step + 1}>{steps.map((item, index) => <span key={item.id} className={index <= step ? 'is-done' : ''} />)}</div>
      <p className="eyebrow">Step {step + 1} of {steps.length}</p>
      <form key={current.id} className={`editor-form onboarding-slide slide-${direction}`} onSubmit={next} noValidate>
        <div>
          <h1 ref={headingRef} tabIndex={-1}>{current.title}</h1>
          <p className="onboarding-lead">{current.lead}</p>
        </div>
        {bodies[current.id]}
        {formError && <p className="form-error" role="alert">{formError}</p>}
        <div className="onboarding-actions">
          {step > 0 ? <button type="button" className="button" onClick={() => goTo(step - 1, 'back')} disabled={busy}><ArrowLeft size={16} />Back</button> : <span />}
          <div>
            {current.optional && <button type="button" className="text-button" onClick={skip} disabled={busy}>Skip</button>}
            <button type="submit" className="button primary" disabled={busy}>{isLast ? (busy ? 'Saving…' : 'Finish') : 'Continue'}{!busy && (isLast ? <Check size={16} /> : <ArrowRight size={16} />)}</button>
          </div>
        </div>
      </form>
    </main>
    <ConfirmDialog open={confirmingLogout} onClose={() => setConfirmingLogout(false)} onConfirm={logout} tone="neutral"
      title="Sign out?" message="Your answers on these welcome slides won’t be saved. You’ll see them again next time you sign in." confirmLabel="Sign out" busyLabel="Signing out…" />
  </div>;
}
