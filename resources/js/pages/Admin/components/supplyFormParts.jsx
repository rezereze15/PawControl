import { useEffect } from "react";

/** Shared pieces of the Manage Medical Supplies windows (supply, batch, adjust, dispose). */

export const inputClass = "w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-[#3b0f8c] focus:outline-none focus:ring-1 focus:ring-[#3b0f8c] disabled:bg-gray-100 disabled:text-gray-500";

// Same sanity limit as the server (ManagedSupplyRequest, SupplyBatchRequest).
export const MAX_COUNT = 1000000;

export function Field({ id, label, required, error, hint, children }) {
    return (<div>
      <label htmlFor={id} className="mb-1 block text-xs font-bold text-[#1a0a3c]">
        {label} {required && <span className="text-red-500">*</span>}
      </label>
      {children}
      {hint && !error && <p className="mt-1 text-[11px] text-gray-500">{hint}</p>}
      {error && <p className="mt-1 text-xs text-red-600" role="alert">{error}</p>}
    </div>);
}

/** Close the window with Escape, except while it is saving. */
export function useCloseOnEscape(onClose, busy) {
    useEffect(() => {
        const onKeyDown = (event) => event.key === "Escape" && !busy && onClose();
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [busy, onClose]);
}

/** The dimmed backdrop: a click outside the window closes it (unless saving). */
export function ModalBackdrop({ onClose, busy, children }) {
    return (<div className="paw-modal-backdrop" onMouseDown={(event) => {
            if (event.target === event.currentTarget && !busy) onClose();
        }}>
      {children}
    </div>);
}

export function ModalHeader({ id, title, subtitle, onClose, busy, children }) {
    return (<header className="paw-pet-modal-header">
      <div className="min-w-0">
        <h2 id={id} className="text-xl font-extrabold text-[#1a0a3c]">{title}</h2>
        {subtitle && <p className="text-xs text-gray-500">{subtitle}</p>}
      </div>
      <div className="flex items-center gap-2">
        {children}
        <button type="button" onClick={onClose} disabled={busy} aria-label="Close" className="rounded-xl p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
          <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" strokeLinecap="round"/></svg>
        </button>
      </div>
    </header>);
}

export const isWholeNumber = (value) => /^\d+$/.test(String(value).trim());

/** Does a batch of this category need an expiration date? (Same list as the server.) */
export const needsExpiry = (category, options) => (options.expiryRequiredCategories ?? []).includes(category);

/** "in 12 days", "today", "expired 3 days ago" for a number of days until the expiration date. */
export function expiryDistance(days) {
    if (days === null || days === undefined) return null;
    if (days === 0) return "expires today";
    if (days === 1) return "in 1 day";
    if (days > 0) return `in ${days} days`;
    return days === -1 ? "expired yesterday" : `expired ${-days} days ago`;
}
