import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AuthCard from '@/Components/AuthCard';
import { Field, FloatingNote, SubmitButton } from '@/Components/AuthUi';
import LegalModal from '@/Components/LegalModal';
import PawBackdrop from '@/Components/PawBackdrop';
import PasswordRequirements, { PASSWORD_POPUP_GROUP, PASSWORD_WEAK_MESSAGE, passwordIsStrong } from '@/Components/PasswordRequirements';
import { inputClass, ui } from '@/Components/authStyles';
import dogImage from '../imports/logindog.webp';

/**
 * "Set up your new password": the first screen of a pet owner account the clinic created
 * during an emergency walk-in. The server (EnsurePasswordIsChanged) keeps every other page
 * closed until the default password is replaced; on save it goes on to the dashboard.
 */
export default function SetupPassword({ name, username, email, needsTerms = false }) {
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);
    const [legalDoc, setLegalDoc] = useState(null);
    const form = useForm({ password: '', password_confirmation: '', terms: false });
    const firstName = String(name ?? '').trim().split(/\s+/)[0];

    function submit(event) {
        event.preventDefault();
        // Same rule as the server (RegistrationRules::password): catch it here without a round trip.
        if (!passwordIsStrong(form.data.password)) {
            form.setError('password', PASSWORD_WEAK_MESSAGE);
            return;
        }
        form.post('/password/setup', { onError: () => form.reset('password', 'password_confirmation') });
    }

    const bind = (field, id, extraClass = '') => ({
        id,
        className: inputClass(Boolean(form.errors[field]), extraClass),
        value: form.data[field],
        onChange: (event) => {
            form.setData(field, event.target.value);
            if (form.errors[field]) form.clearErrors(field);
        },
        'aria-invalid': Boolean(form.errors[field]),
        'aria-describedby': form.errors[field] ? `${id}-error` : undefined,
    });

    return (<main className="relative flex min-h-dvh items-center justify-center overflow-clip bg-[#f6f2ff] px-4 py-10">
      <Head title="Set up your new password"/>
      <PawBackdrop printCount={14}/>
      <AuthCard image={dogImage} imageAlt="Puppies at a veterinary clinic" caption="Your pet's records, now in your own account." kicker={firstName ? `Welcome, ${firstName}` : 'Welcome'} heading="Set up your new password" subtitle="The clinic created this account for you with a temporary password. Choose your own password to continue.">
        <form className={ui.form} onSubmit={submit} noValidate>
          <div className="rounded-xl border border-[#e6e0f5] bg-[#faf8ff] px-4 py-3 text-sm text-[#5d6475]">
            <p className="m-0">You can log in with your username <strong className="text-[#151b2a]">{username}</strong> or your email <strong className="break-all text-[#151b2a]">{email}</strong>.</p>
          </div>

          <Field id="password" label="New password" required error={form.errors.password}>
            <div className={`${ui.passwordWrap} ${PASSWORD_POPUP_GROUP}`}>
              {/* Floating checklist above the box while typing (hidden while the field shows an error). */}
              {!form.errors.password && <PasswordRequirements id="password-hint" password={form.data.password}/>}
              <input type={showPassword ? 'text' : 'password'} autoComplete="new-password" placeholder="Enter a new password" autoFocus required {...bind('password', 'password', ui.passwordInputPad)} aria-describedby={form.errors.password ? 'password-error' : form.data.password ? 'password-hint' : undefined}/>
              <button type="button" className={ui.toggle} onClick={() => setShowPassword((shown) => !shown)} aria-pressed={showPassword} aria-controls="password">
                {showPassword ? 'Hide' : 'Show'}
              </button>
            </div>
          </Field>

          <Field id="password-confirmation" label="Confirm new password" required error={form.errors.password_confirmation}>
            <div className={ui.passwordWrap}>
              <input type={showConfirm ? 'text' : 'password'} autoComplete="new-password" placeholder="Re-enter the new password" required {...bind('password_confirmation', 'password-confirmation', ui.passwordInputPad)}/>
              <button type="button" className={ui.toggle} onClick={() => setShowConfirm((shown) => !shown)} aria-pressed={showConfirm} aria-controls="password-confirmation">
                {showConfirm ? 'Hide' : 'Show'}
              </button>
            </div>
          </Field>

          {needsTerms && (<div className={`${ui.field} relative`}>
              {form.errors.terms && <FloatingNote id="terms-error">{form.errors.terms}</FloatingNote>}
              <div className={ui.checkRow}>
                <input id="terms" type="checkbox" className={ui.checkbox} checked={form.data.terms} onChange={(event) => {
                    form.setData('terms', event.target.checked);
                    if (form.errors.terms) form.clearErrors('terms');
                }} aria-invalid={Boolean(form.errors.terms)} aria-describedby={form.errors.terms ? 'terms-error' : undefined}/>
                <label htmlFor="terms" className="text-[15px] leading-normal text-[#5d6475]">
                  I have read and agree to the{' '}
                  <button type="button" className={ui.linkButton} onClick={(event) => { event.preventDefault(); setLegalDoc('terms'); }}>Terms and Conditions</button>
                  {' '}and{' '}
                  <button type="button" className={ui.linkButton} onClick={(event) => { event.preventDefault(); setLegalDoc('privacy'); }}>Privacy Policy</button>
                </label>
              </div>
            </div>)}

          <SubmitButton processing={form.processing} disabled={needsTerms && !form.data.terms} busyLabel="Saving…">Save password and continue</SubmitButton>

          <p className={ui.footnote}>
            Not you? <button type="button" className={ui.linkButton} onClick={() => router.post('/logout')}>Log out</button>
          </p>
        </form>
      </AuthCard>
      {legalDoc && <LegalModal doc={legalDoc} onClose={() => setLegalDoc(null)}/>}
    </main>);
}
