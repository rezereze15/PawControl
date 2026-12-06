import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { LEGAL_DOCUMENTS } from '@/Components/legal/LegalText';
import { ui } from '@/Components/authStyles';

/**
 * Read-only popup showing the Terms and Conditions or the Privacy Policy.
 * `doc` is 'terms' or 'privacy'; `onClose` hides it.
 *
 * It opens on top of the sign-up modal (or the "complete your profile" modal)
 * without unmounting the form underneath, so nothing the user typed is lost.
 * Closes on ✕, a backdrop click, or Esc. Esc and clicks are
 * kept from reaching the modal below, so only this popup closes.
 */
export default function LegalModal({ doc, onClose }) {
    const content = LEGAL_DOCUMENTS[doc];
    const textArea = useRef(null);
    // Latest onClose without re-running the setup effect on every render (same as AuthModal).
    const onCloseRef = useRef(onClose);
    useEffect(() => {
        onCloseRef.current = onClose;
    });

    useEffect(() => {
        const opener = document.activeElement;
        // Focus the text so keyboard users can scroll it with the arrow keys.
        textArea.current?.focus({ preventScroll: true });

        // Listening on `window` in the capture phase runs before the modals underneath
        // hear the key, and stopImmediatePropagation keeps them from hearing it at all.
        const onKeyDown = (event) => {
            if (event.key !== 'Escape') return;
            event.preventDefault();
            event.stopImmediatePropagation();
            onCloseRef.current();
        };
        window.addEventListener('keydown', onKeyDown, true);

        return () => {
            window.removeEventListener('keydown', onKeyDown, true);
            // Put focus back on the link that opened the popup.
            if (opener instanceof HTMLElement) opener.focus({ preventScroll: true });
        };
    }, []);

    if (!content) return null;

    // React events bubble through portals to the parent component, so stop them here:
    // otherwise AuthModal would treat a click in this popup as a click outside its card.
    const stop = (event) => event.stopPropagation();

    return createPortal(<div className="fixed inset-0 z-[1100] grid place-items-center p-4 text-[#151b2a] sm:p-6" onPointerDown={stop} onClick={stop}>
      {/* Backdrop: a click that starts and ends on it closes the popup. */}
      <div className="fixed inset-0 bg-black/40 transition-opacity duration-200 ease-out starting:opacity-0" aria-hidden="true" onClick={onClose}/>

      <div role="dialog" aria-modal="true" aria-labelledby="legal-modal-title" className="relative flex max-h-[min(88vh,760px)] w-[min(100%,720px)] origin-center flex-col overflow-hidden rounded-3xl bg-white shadow-[0_1px_2px_rgb(25_4_63/0.08),0_32px_80px_-16px_rgb(25_4_63/0.45)] transition-[opacity,translate,scale] duration-[260ms] ease-[cubic-bezier(0.23,1,0.32,1)] starting:translate-y-2 starting:scale-[0.96] starting:opacity-0 motion-reduce:starting:translate-y-0 motion-reduce:starting:scale-100 max-[560px]:rounded-[20px]">
        <header className="flex items-start justify-between gap-4 border-b border-[#ece9f3] px-[clamp(20px,4vw,36px)] pt-6 pb-4">
          <div className="min-w-0">
            <p className={ui.kicker}>Please read carefully</p>
            <h2 id="legal-modal-title" className="m-0 text-[clamp(22px,2.6vw,28px)] leading-[1.2] font-extrabold tracking-[-0.02em] text-[#151b2a]">{content.title}</h2>
          </div>
          <button type="button" onClick={onClose} aria-label="Close" className="grid size-10 flex-none cursor-pointer place-items-center rounded-full border border-[rgb(25_4_63/0.08)] bg-white text-[#19043f] shadow-[0_4px_12px_rgb(25_4_63/0.12)] transition-[background-color,scale] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] hover:bg-[#faf9fd] active:scale-[0.94] focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[#ffbb50] motion-reduce:active:scale-100">
            <svg viewBox="0 0 20 20" aria-hidden="true" className="size-5" fill="none">
              <path d="M5 5l10 10M15 5 5 15" stroke="currentColor" strokeWidth="2.2" strokeLinecap="round"/>
            </svg>
          </button>
        </header>

        {/* Scrollable text. The [&_p] / [&_h3] classes style the plain tags pasted into LegalText.jsx. */}
        <div ref={textArea} tabIndex={0} className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-[clamp(20px,4vw,36px)] py-5 text-[15px] leading-relaxed text-[#3b4252] outline-none [&_h3]:mt-5 [&_h3]:mb-2 [&_h3]:text-base [&_h3]:font-bold [&_h3]:text-[#151b2a] [&_h3:first-child]:mt-0 [&_li]:mb-1 [&_p]:mb-3 [&_ul]:mb-3 [&_ul]:list-disc [&_ul]:pl-5">
          {content.body}
        </div>
      </div>
    </div>, document.body);
}
