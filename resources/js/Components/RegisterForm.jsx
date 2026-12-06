import { useForm } from "@inertiajs/react";
import { useState } from "react";
import GoogleButton from "@/Components/GoogleButton";
import LegalModal from "@/Components/LegalModal";
import { Field, SubmitButton } from "@/Components/AuthUi";
import { inputClass, ui } from "@/Components/authStyles";

// Re-exported so existing imports (`import { Field } from '@/Components/RegisterForm'`) keep working.
export { Field };

/** `onSwitchToLogin` (optional): in the landing page modal, swap to the login card instead of navigating. */
export default function RegisterForm({ onSwitchToLogin }) {
    const [showPassword, setShowPassword] = useState(false);
    // Which legal document is open in the popup: "terms", "privacy" or null.
    const [legalDoc, setLegalDoc] = useState(null);
    const form = useForm({
        first_name: "",
        middle_name: "",
        last_name: "",
        username: "",
        address: "",
        email: "",
        phone: "",
        password: "",
        password_confirmation: "",
        terms: false, // unchecked by default; the server also requires it (step 3)
    });
    function submit(event) {
        event.preventDefault();
        form.post("/register", { onError: () => form.reset("password", "password_confirmation") });
    }
    // Shared props for each input: value binding, error state and a11y wiring.
    const bind = (field, id, extraClass = "") => ({
        id,
        className: inputClass(Boolean(form.errors[field]), extraClass),
        value: form.data[field],
        onChange: (event) => {
            form.setData(field, event.target.value);
            if (form.errors[field]) form.clearErrors(field);
        },
        "aria-invalid": Boolean(form.errors[field]),
        "aria-describedby": form.errors[field] ? `${id}-error` : undefined,
    });
    return (<form className={ui.formTight} onSubmit={submit}>
      <div className={ui.grid3}>
        <Field id="first-name" label="First name" required error={form.errors.first_name}>
          <input type="text" autoComplete="given-name" placeholder="First name" required {...bind("first_name", "first-name")}/>
        </Field>
        <Field id="middle-name" label="Middle name" optional error={form.errors.middle_name}>
          <input type="text" autoComplete="additional-name" placeholder="Middle name" {...bind("middle_name", "middle-name")}/>
        </Field>
        <Field id="last-name" label="Last name" required error={form.errors.last_name}>
          <input type="text" autoComplete="family-name" placeholder="Last name" required {...bind("last_name", "last-name")}/>
        </Field>
      </div>

      <div className={ui.grid2}>
        <Field id="username" label="Username" required error={form.errors.username}>
          <input type="text" autoComplete="username" autoCapitalize="none" spellCheck={false} placeholder="Choose a username" required {...bind("username", "username")}/>
        </Field>
        <Field id="contact-number" label="Contact number" required error={form.errors.phone}>
          <input type="tel" autoComplete="tel" inputMode="tel" placeholder="Your phone number" required {...bind("phone", "contact-number")}/>
        </Field>
      </div>

      <Field id="email" label="Email address" required error={form.errors.email}>
        <input type="email" autoComplete="email" autoCapitalize="none" spellCheck={false} placeholder="you@example.com" required {...bind("email", "email")}/>
      </Field>

      <Field id="address" label="Address" required error={form.errors.address}>
        <input type="text" autoComplete="street-address" placeholder="House no., street, city" required {...bind("address", "address")}/>
      </Field>

      <div className={ui.grid2}>
        <Field id="password" label="Password" required error={form.errors.password}>
          <div className={ui.passwordWrap}>
            <input type={showPassword ? "text" : "password"} autoComplete="new-password" placeholder="At least 8 characters" required {...bind("password", "password", ui.passwordInputPad)}/>
            <button type="button" className={ui.toggle} onClick={() => setShowPassword((shown) => !shown)} aria-pressed={showPassword} aria-controls="password password-confirmation">
              {showPassword ? "Hide" : "Show"}
            </button>
          </div>
        </Field>
        <Field id="password-confirmation" label="Confirm password" required error={form.errors.password_confirmation}>
          <input type={showPassword ? "text" : "password"} autoComplete="new-password" placeholder="Re-enter password" required {...bind("password_confirmation", "password-confirmation")}/>
        </Field>
      </div>

      <div className={ui.field}>
        <div className={ui.checkRow}>
          <input id="terms" type="checkbox" className={ui.checkbox} checked={form.data.terms} onChange={(event) => {
            form.setData("terms", event.target.checked);
            if (form.errors.terms) form.clearErrors("terms");
          }} aria-invalid={Boolean(form.errors.terms)} aria-describedby={form.errors.terms ? "terms-error" : undefined}/>
          <label htmlFor="terms" className="text-[15px] leading-normal text-[#5d6475]">
            I have read and agree to the{" "}
            <button type="button" className={ui.linkButton} onClick={(event) => { event.preventDefault(); setLegalDoc("terms"); }}>Terms and Conditions</button>
            {" "}and{" "}
            <button type="button" className={ui.linkButton} onClick={(event) => { event.preventDefault(); setLegalDoc("privacy"); }}>Privacy Policy</button>
          </label>
        </div>
        {form.errors.terms && <p id="terms-error" className={ui.fieldError} role="alert">{form.errors.terms}</p>}
      </div>

      <SubmitButton processing={form.processing} disabled={!form.data.terms} busyLabel="Sending code…">Create account</SubmitButton>

      <GoogleButton label="Sign up with Google"/>

      <p className={ui.footnote}>
        Already have an account? <a href="/login" className={ui.link} onClick={onSwitchToLogin ? (event) => {
            event.preventDefault();
            onSwitchToLogin();
        } : undefined}>Log in</a>
      </p>

      {legalDoc && <LegalModal doc={legalDoc} onClose={() => setLegalDoc(null)}/>}
    </form>);
}
