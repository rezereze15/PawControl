import { Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Field, SubmitButton } from '@/Components/AuthUi';
import { inputClass, ui } from '@/Components/authStyles';
import PasswordRequirements, { PASSWORD_POPUP_GROUP, PASSWORD_WEAK_MESSAGE, passwordIsStrong } from '@/Components/PasswordRequirements';

/**
 * Forgot password, last step: choose a new password (the server only allows this
 * after a correct code). Moved unchanged from the old pages/ResetPassword.jsx.
 * On success the server redirects to /login with "Password updated…".
 */
export default function ResetPasswordForm({ onBackToLogin }) {
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);
    const form = useForm({ password: '', password_confirmation: '' });

    function submit(event) {
        event.preventDefault();
        // Same rule as the server (RegistrationRules::password): catch it here without a round trip.
        if (!passwordIsStrong(form.data.password)) {
            form.setError('password', PASSWORD_WEAK_MESSAGE);
            return;
        }
        form.post('/reset-password', { onError: () => form.reset('password', 'password_confirmation') });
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

    return (<form className={ui.form} onSubmit={submit}>
      <Field id="password" label="New password" required error={form.errors.password}>
        <div className={`${ui.passwordWrap} ${PASSWORD_POPUP_GROUP}`}>
          {/* Floating checklist above the box while typing (hidden while the field shows an error). */}
          {!form.errors.password && <PasswordRequirements id="password-hint" password={form.data.password}/>}
          <input type={showPassword ? 'text' : 'password'} autoComplete="new-password" placeholder="Enter password" autoFocus required {...bind('password', 'password', ui.passwordInputPad)} aria-describedby={form.errors.password ? 'password-error' : form.data.password ? 'password-hint' : undefined}/>
          <button type="button" className={ui.toggle} onClick={() => setShowPassword((shown) => !shown)} aria-pressed={showPassword} aria-controls="password">
            {showPassword ? 'Hide' : 'Show'}
          </button>
        </div>
      </Field>

      <Field id="password-confirmation" label="Confirm password" required error={form.errors.password_confirmation}>
        <div className={ui.passwordWrap}>
          <input type={showConfirm ? 'text' : 'password'} autoComplete="new-password" placeholder="Re-enter password" required {...bind('password_confirmation', 'password-confirmation', ui.passwordInputPad)}/>
          <button type="button" className={ui.toggle} onClick={() => setShowConfirm((shown) => !shown)} aria-pressed={showConfirm} aria-controls="password-confirmation">
            {showConfirm ? 'Hide' : 'Show'}
          </button>
        </div>
      </Field>

      <SubmitButton processing={form.processing} busyLabel="Updating…">Update password</SubmitButton>

      <p className={ui.footnote}>
        <Link href="/login" className={ui.link} onClick={onBackToLogin ? (event) => {
            event.preventDefault();
            onBackToLogin();
        } : undefined}>Back to login</Link>
      </p>
    </form>);
}
