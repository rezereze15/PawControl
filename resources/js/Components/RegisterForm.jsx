import { useForm } from "@inertiajs/react";
import { useState } from "react";
import AddressPicker from "@/Components/AddressPicker";
import GoogleButton from "@/Components/GoogleButton";
import LegalModal from "@/Components/LegalModal";
import PasswordRequirements, { PASSWORD_POPUP_GROUP, PASSWORD_WEAK_MESSAGE, passwordIsStrong } from "@/Components/PasswordRequirements";
import { Field, FloatingNote, PhonePrefix, SubmitButton, cleanPhoneDigits, phonePrefixPad, typingPhoneDigits, withPhonePrefix } from "@/Components/AuthUi";
import { inputClass, ui } from "@/Components/authStyles";

// Re-exported so existing imports (`import { Field } from '@/Components/RegisterForm'`) keep working.
export { Field };

/** `onSwitchToLogin` (optional): in the landing page modal, swap to the login card instead of navigating. */
export default function RegisterForm({ onSwitchToLogin }) {
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);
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
        // Same rule as the server (RegistrationRules::password): catch it here without a round trip.
        if (!passwordIsStrong(form.data.password)) {
            form.setError("password", PASSWORD_WEAK_MESSAGE);
            return;
        }
        // The box shows a fixed "+63", so send the full number, e.g. "+639123456789".
        form.transform((data) => ({ ...data, phone: withPhonePrefix(data.phone) }));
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
          {/* Fixed "+63" (Philippines) inside the box: the user types only the rest of the number. */}
          <PhonePrefix/>
          {/* Digits only while typing ("09…" allowed, 11 digits); when the user leaves the box, the 0 is removed (+63 replaces it). */}
          <input type="tel" autoComplete="tel-national" inputMode="numeric" placeholder="912 345 6789" required aria-label="Contact number, after +63" {...bind("phone", "contact-number", phonePrefixPad)} onChange={(event) => {
              form.setData("phone", typingPhoneDigits(event.target.value));
              if (form.errors.phone) form.clearErrors("phone");
          }} onBlur={() => form.setData("phone", cleanPhoneDigits(form.data.phone))}/>
        </Field>
      </div>

      <Field id="email" label="Email address" required error={form.errors.email}>
        <input type="email" autoComplete="email" autoCapitalize="none" spellCheck={false} placeholder="you@example.com" required {...bind("email", "email")}/>
      </Field>

      <AddressPicker idPrefix="register" value={form.data.address} error={form.errors.address} onChange={(address) => {
          form.setData("address", address);
          if (form.errors.address) form.clearErrors("address");
      }}/>

      <div className={ui.grid2}>
        <Field id="password" label="Password" required error={form.errors.password}>
          <div className={`${ui.passwordWrap} ${PASSWORD_POPUP_GROUP}`}>
            {/* Floating checklist above the box while typing (hidden while the field shows an error). */}
            {!form.errors.password && <PasswordRequirements id="password-hint" password={form.data.password}/>}
            <input type={showPassword ? "text" : "password"} autoComplete="new-password" placeholder="Enter password" required {...bind("password", "password", ui.passwordInputPad)} aria-describedby={form.errors.password ? "password-error" : form.data.password ? "password-hint" : undefined}/>
            <button type="button" className={ui.toggle} onClick={() => setShowPassword((shown) => !shown)} aria-pressed={showPassword} aria-controls="password">
              {showPassword ? "Hide" : "Show"}
            </button>
          </div>
        </Field>
        <Field id="password-confirmation" label="Confirm password" required error={form.errors.password_confirmation}>
          <div className={ui.passwordWrap}>
            <input type={showConfirm ? "text" : "password"} autoComplete="new-password" placeholder="Re-enter password" required {...bind("password_confirmation", "password-confirmation", ui.passwordInputPad)}/>
            <button type="button" className={ui.toggle} onClick={() => setShowConfirm((shown) => !shown)} aria-pressed={showConfirm} aria-controls="password-confirmation">
              {showConfirm ? "Hide" : "Show"}
            </button>
          </div>
        </Field>
      </div>

      <div className={`${ui.field} relative`}>
        {form.errors.terms && <FloatingNote id="terms-error">{form.errors.terms}</FloatingNote>}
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
