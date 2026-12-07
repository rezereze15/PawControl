import { useEffect, useRef, useState } from "react";

/**
 * Shown once to the clerk after an emergency walk-in created a pet owner account: the
 * login details to give the owner. The default password is replaced at first login.
 */
export default function NewAccountCredentialsModal({ account, onClose }) {
    const [copied, setCopied] = useState(false);
    const doneButton = useRef(null);

    useEffect(() => {
        doneButton.current?.focus();
        const onKeyDown = (event) => event.key === "Escape" && onClose();
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [onClose]);

    async function copy() {
        const text = `PawControl login\nUsername: ${account.username}\nEmail: ${account.email}\nTemporary password: ${account.password}\nYou'll choose your own password the first time you log in.`;
        try {
            await navigator.clipboard.writeText(text);
            setCopied(true);
        } catch {
            setCopied(false);
        }
    }

    const rows = [["Owner", account.name], ["Username", account.username], ["Email", account.email], ["Temporary password", account.password]];

    return (<div className="paw-modal-backdrop" onMouseDown={(event) => event.target === event.currentTarget && onClose()}>
      <div role="dialog" aria-modal="true" aria-labelledby="new-account-title" aria-describedby="new-account-note" className="paw-pet-modal" style={{ width: "min(100%, 480px)" }}>
        <header className="paw-pet-modal-header">
          <div className="flex items-center gap-3">
            <span className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-xl bg-green-100 text-green-700" aria-hidden="true">
              <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2"><path d="m5 12 5 5 9-10" strokeLinecap="round" strokeLinejoin="round"/></svg>
            </span>
            <div>
              <h2 id="new-account-title" className="text-xl font-extrabold text-[#1a0a3c]">Pet owner account created</h2>
              <p className="text-xs text-gray-500">Give these login details to the owner now.</p>
            </div>
          </div>
        </header>

        <div className="paw-pet-modal-body flex flex-col gap-4">
          <dl className="divide-y divide-gray-100 rounded-xl border border-gray-200">
            {rows.map(([label, value]) => (<div key={label} className="flex items-center justify-between gap-4 px-4 py-2.5">
                <dt className="text-xs font-semibold text-gray-500">{label}</dt>
                <dd className={`min-w-0 break-all text-right text-sm text-[#1a0a3c] ${label === "Temporary password" || label === "Username" ? "font-mono font-bold" : "font-semibold"}`}>{value}</dd>
              </div>))}
          </dl>
          <p id="new-account-note" className="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-900">
            The owner will be asked to choose their own password the first time they log in. This temporary password won&apos;t be shown again.
          </p>
        </div>

        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={copy} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 sm:mr-auto">
            {copied ? "Copied" : "Copy details"}
          </button>
          <span className="sr-only" aria-live="polite">{copied ? "Login details copied." : ""}</span>
          <button ref={doneButton} type="button" onClick={onClose} className="rounded-lg bg-paw-blue px-6 py-2 text-sm font-bold text-white hover:bg-paw-blue-dark">Done</button>
        </footer>
      </div>
    </div>);
}
