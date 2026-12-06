import { FloatingNote } from '@/Components/AuthUi';

// Must match the server: RegistrationRules::passwordStrength()
// (Password::min(8)->numbers()->symbols() plus a capital-letter regex).
export const PASSWORD_RULES = [
    { id: 'length', label: 'At least 8 characters', test: (p) => [...p].length >= 8 },
    { id: 'upper', label: 'A capital letter', test: (p) => /\p{Lu}/u.test(p) },
    { id: 'number', label: 'A number', test: (p) => /\p{N}/u.test(p) },
    { id: 'special', label: 'A special character (e.g. ! @ # ?)', test: (p) => /[\p{Z}\p{S}\p{P}]/u.test(p) },
];

export const passwordIsStrong = (password) => PASSWORD_RULES.every((rule) => rule.test(password));

export const PASSWORD_WEAK_MESSAGE = "Your password doesn't meet all the requirements yet.";

/** Put this on the element that wraps the password input (it must also be `relative`). */
export const PASSWORD_POPUP_GROUP = 'group/pw';

/**
 * Live checklist that floats ABOVE a new-password input, like a small notification,
 * so it never pushes the rest of the form around. It shows only while the user is
 * typing: the box (or its Show/Hide button) has focus and is not empty.
 * Each rule shows a red ✗ (missing) or a green ✓ (met) on every keystroke.
 */
export default function PasswordRequirements({ id, password }) {
    if (!password) return null;
    return (<FloatingNote id={id} tone="plain" className="hidden group-focus-within/pw:block">
      <ul className="m-0 list-none p-0">
        {PASSWORD_RULES.map((rule) => {
            const ok = rule.test(password);
            return (<li key={rule.id} className={ok ? 'text-[#1f6b3a]' : 'text-[#c53030]'}>
              <span aria-hidden="true">{ok ? '✓' : '✗'}</span> {rule.label}
              <span className="sr-only">{ok ? ' (done)' : ' (missing)'}</span>
            </li>);
        })}
      </ul>
    </FloatingNote>);
}
