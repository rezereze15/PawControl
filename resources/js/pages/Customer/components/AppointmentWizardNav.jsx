/** Shared press/focus styling for the wizard's footer buttons. */
const BUTTON = "inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-full px-6 text-sm font-bold transition-[background-color,border-color,color,scale] duration-150 ease-[cubic-bezier(0.23,1,0.32,1)] active:enabled:scale-[0.97] motion-reduce:active:enabled:scale-100 focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[#ffbb50] disabled:cursor-not-allowed disabled:opacity-50";

/**
 * Booking wizard footer: Back/Cancel on the left, Next on the right. On phones the two
 * stack full width with Next on top, so the main action is the easiest to reach.
 */
function AppointmentWizardNav({ backLabel = "Back", onBack, nextLabel = "Next", onNext, nextDisabled = false }) {
    return (<div className="flex flex-col-reverse gap-3 border-t border-gray-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
      <button type="button" onClick={onBack} className={`${BUTTON} border-2 border-gray-300 text-gray-600 hover:border-paw-blue hover:bg-paw-blue-soft hover:text-paw-blue`}>
        {backLabel}
      </button>
      <button type="button" onClick={onNext} disabled={nextDisabled} className={`${BUTTON} bg-paw-blue px-8 text-white shadow-[0_10px_22px_-10px_rgb(25_4_63/0.7)] hover:enabled:bg-paw-blue-dark`}>
        {nextLabel}
        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
          <path d="M5 12h14m-5-5l5 5-5 5" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>
      </button>
    </div>);
}
export default AppointmentWizardNav;
