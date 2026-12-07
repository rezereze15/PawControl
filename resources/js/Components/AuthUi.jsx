import { cx, ui } from '@/Components/authStyles';

/** Green notice (e.g. "Password updated. You can now log in."). */
export function SuccessMessage({ children }) {
    return <p className={ui.success} role="status">{children}</p>;
}

/** Navy primary button with a spinner while `processing`. */
export function SubmitButton({ processing = false, disabled = false, busyLabel, children }) {
    return (<button type="submit" className={ui.submit} disabled={processing || disabled} aria-busy={processing}>
      {processing && <span className={ui.spinner} aria-hidden="true"/>}
      <span>{processing ? busyLabel : children}</span>
    </button>);
}

/**
 * Small popup that floats ABOVE an input, with an arrow pointing at it. Because it is
 * absolutely positioned it never changes the size of the form or modal.
 * The parent must be `relative`. `tone`: "error" (red, with icon) or "plain" (the
 * password checklist colours its own lines). `className` adds e.g. visibility rules.
 */
export function FloatingNote({ id, tone = 'error', role, className = '', children }) {
    const error = tone === 'error';
    return (<div id={id} role={role ?? (error ? 'alert' : 'status')} className={cx('pointer-events-none absolute bottom-full left-0 z-30 mb-2 w-max max-w-full rounded-xl border bg-white px-3.5 py-2.5 text-left text-[13px] leading-[1.5] shadow-[0_8px_24px_-6px_rgb(25_4_63/0.25)] transition-[opacity,translate] duration-150 ease-out starting:translate-y-1 starting:opacity-0 motion-reduce:transition-none', error ? 'border-[rgb(197_48_48/0.3)] text-[#9b2c2c]' : 'border-gray-200', className)}>
      {error ? (<span className="flex items-start gap-2">
          <svg viewBox="0 0 20 20" aria-hidden="true" className="mt-px size-4 flex-none">
            <path fill="currentColor" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm0 4a1 1 0 0 1 1 1v3.5a1 1 0 1 1-2 0V7a1 1 0 0 1 1-1Zm0 8.75a1.1 1.1 0 1 1 0-2.2 1.1 1.1 0 0 1 0 2.2Z"/>
          </svg>
          <span>{children}</span>
        </span>) : children}
      {/* Arrow pointing down at the input. */}
      <span aria-hidden="true" className={cx('absolute top-full left-5 -mt-px h-0 w-0 border-x-[7px] border-t-[7px] border-x-transparent border-t-white', error ? 'drop-shadow-[0_1px_0_rgb(197_48_48/0.3)]' : 'drop-shadow-[0_1px_0_rgb(229_231_235)]')}/>
    </div>);
}

/** Labelled form field with optional "*" / "Optional" marker; an error floats above the input. */
export function Field({ id, label, required = false, optional = false, error, className = '', children }) {
    return (<div className={cx(ui.field, className)}>
      <label htmlFor={id} className={ui.label}>
        {label}
        {required && <span className={ui.required} aria-hidden="true">*</span>}
        {optional && <span className={ui.optional}>Optional</span>}
      </label>
      <div className="relative">
        {error && <FloatingNote id={`${id}-error`}>{error}</FloatingNote>}
        {children}
      </div>
    </div>);
}

/** Philippine country code shown in front of every contact number box. */
export const PHONE_PREFIX = '+63';

/** Extra left padding so typing starts after the "+63 |" badge. */
export const phonePrefixPad = 'pl-[4.5rem]';

/** How many digits come after "+63" in a PH mobile number (9XX XXX XXXX). */
export const PHONE_DIGITS = 10;

/**
 * WHILE TYPING: digits only, so letters, spaces, dashes and "+" are ignored.
 * The familiar "09…" is allowed (up to 11 digits), and so is a pasted "63…" (up to 12);
 * otherwise it stops at 10. cleanPhoneDigits() tidies it when the user leaves the box.
 */
export function typingPhoneDigits(value) {
    const digits = String(value ?? '').replace(/\D/g, '');
    const max = digits.startsWith('0') ? PHONE_DIGITS + 1 : digits.startsWith('63') ? PHONE_DIGITS + 2 : PHONE_DIGITS;
    return digits.slice(0, max);
}

/**
 * WHEN DONE (leaving the box, or submitting): just the digits after "+63".
 *  - "0912…" → "912…" (the 0 is replaced by the +63 shown in front)
 *  - a pasted "+63 912 345 6789" → "9123456789"
 *  - never more than 10 digits
 */
export function cleanPhoneDigits(value) {
    let digits = String(value ?? '').replace(/\D/g, '');
    if (digits.startsWith('63') && digits.length > PHONE_DIGITS) digits = digits.slice(2);
    return digits.replace(/^0+/, '').slice(0, PHONE_DIGITS);
}

/** "09123456789" or "9123456789" → "+639123456789" (empty stays empty, so "required" still works). */
export function withPhonePrefix(phone) {
    const rest = cleanPhoneDigits(phone);
    return rest ? `${PHONE_PREFIX}${rest}` : '';
}

/**
 * Fixed "+63" badge inside a contact number box (put it right before the input in a <Field>).
 * Clicks pass through to the input, and it can't be deleted.
 */
export function PhonePrefix() {
    return (<span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-0 z-10 flex items-center gap-2.5 pl-4">
      <span className="text-[15px] font-semibold tracking-[0.02em]">{PHONE_PREFIX}</span>
      <span className="h-5 w-px bg-[#dcd8e8]"/>
    </span>);
}
