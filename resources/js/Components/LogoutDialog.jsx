import { useEffect, useRef } from "react";

/**
 * "Log out?" prompt for the sidebar's LOGOUT button (every dashboard).
 * Escape / backdrop click / Cancel close it; "Yes, log out" logs out.
 * Styled on its own so the shared ConfirmDialog (vet, clerk prompts) stays as is.
 */
export default function LogoutDialog({ busy = false, onConfirm, onCancel }) {
    const confirmRef = useRef(null);

    useEffect(() => {
        confirmRef.current?.focus();
        const onKeyDown = (event) => {
            if (event.key === "Escape" && !busy) onCancel();
        };
        document.addEventListener("keydown", onKeyDown);
        return () => document.removeEventListener("keydown", onKeyDown);
    }, [busy, onCancel]);

    return (<div className="paw-modal-backdrop" style={{ zIndex: 60 }} onMouseDown={(event) => {
            if (event.target === event.currentTarget && !busy) onCancel();
        }}>
      <section role="alertdialog" aria-modal="true" aria-labelledby="logout-dialog-title" aria-describedby="logout-dialog-body" className="paw-pet-modal" style={{ width: "min(100%, 400px)" }}>
        <div className="flex flex-col items-center px-7 pt-8 pb-6 text-center">
          {/* Soft red ring around the icon. */}
          <span className="flex h-16 w-16 items-center justify-center rounded-full bg-red-50 ring-8 ring-red-50/50" aria-hidden="true">
            <svg className="h-7 w-7 text-red-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
              <path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/>
              <path d="M10 17l-5-5 5-5M5 12h11"/>
            </svg>
          </span>
          <h2 id="logout-dialog-title" className="mt-5 text-xl font-extrabold tracking-tight text-[#1a0a3c]">Log out?</h2>
          <p id="logout-dialog-body" className="mt-2 text-sm leading-6 text-slate-500">Are you sure you want to log out?</p>
        </div>
        <footer className="grid grid-cols-2 gap-3 border-t border-slate-100 bg-slate-50/70 px-7 py-5">
          <button type="button" onClick={onCancel} disabled={busy} className="min-h-11 rounded-xl border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-100 focus:outline-none focus:ring-4 focus:ring-slate-200 disabled:opacity-60">
            Cancel
          </button>
          <button ref={confirmRef} type="button" onClick={onConfirm} disabled={busy} className="min-h-11 rounded-xl bg-red-600 px-4 text-sm font-bold text-white shadow-lg shadow-red-600/20 transition hover:bg-red-700 focus:outline-none focus:ring-4 focus:ring-red-200 disabled:opacity-60">
            {busy ? "Logging out…" : "Yes, log out"}
          </button>
        </footer>
      </section>
    </div>);
}
