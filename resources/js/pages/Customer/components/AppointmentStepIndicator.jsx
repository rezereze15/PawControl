import { APPT_STEPS } from "./appointmentConstants";

/**
 * Wizard progress. Phones: numbered circles only, plus "Step 2 of 4 · <label>" below
 * (the labels don't fit side by side). From 640px up the labels sit under each circle.
 * Finished steps are buttons (when `onSelect` is given) so the user can jump back.
 */
function AppointmentStepIndicator({ current, onSelect }) {
    return (<div className="mb-6 sm:mb-8">
      <ol className="flex w-full items-start" aria-label="Booking progress">
        {APPT_STEPS.map((label, i) => {
            const done = i < current;
            const active = i === current;
            const clickable = done && onSelect;
            const circle = (<span className={`flex size-8 flex-shrink-0 items-center justify-center rounded-full text-xs font-bold transition-[background-color,box-shadow,color] duration-200 sm:size-10 sm:text-sm ${active
                ? "bg-paw-blue text-white ring-4 ring-[#ffbb50]/45"
                : done
                    ? "bg-paw-blue text-white"
                    : "border-2 border-gray-300 bg-white text-gray-400"}`}>
                {done ? (<svg className="size-4 sm:size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
                    <path d="M4 10l4 4 8-8" strokeLinecap="round" strokeLinejoin="round"/>
                  </svg>) : (i + 1)}
              </span>);
            const text = (<span className={`mt-2 hidden max-w-[140px] text-center text-xs leading-snug sm:block ${active ? "font-bold text-[#1a0a3c]" : done ? "font-semibold text-[#1a0a3c]/80" : "text-gray-400"}`} aria-hidden="true">
                {label}
              </span>);
            return (<li key={label} className="relative flex flex-1 flex-col items-center" aria-current={active ? "step" : undefined}>
            {i < APPT_STEPS.length - 1 && (<div className="absolute top-4 z-0 h-0.5 overflow-hidden rounded-full bg-gray-200 sm:top-5" style={{ left: "calc(50% + 22px)", width: "calc(100% - 44px)" }} aria-hidden="true">
                <div className={`h-full origin-left bg-paw-blue transition-transform duration-300 ease-[cubic-bezier(0.23,1,0.32,1)] ${done ? "scale-x-100" : "scale-x-0"}`}/>
              </div>)}
            {clickable ? (<button type="button" onClick={() => onSelect(i)} className="group relative z-10 flex cursor-pointer flex-col items-center rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-[#ffbb50]" title={`Go back to ${label}`}>
                <span className="transition-transform duration-150 group-hover:scale-105 group-active:scale-95 motion-reduce:transform-none">{circle}</span>
                {text}
                <span className="sr-only">{label} (done, go back)</span>
              </button>) : (<div className="relative z-10 flex flex-col items-center">
                {circle}
                {text}
                <span className="sr-only">{label}{done ? " (done)" : ""}</span>
              </div>)}
          </li>);
        })}
      </ol>
      <p className="mt-3 text-center text-sm text-gray-500 sm:hidden">
        Step {current + 1} of {APPT_STEPS.length} · <span className="font-bold text-[#1a0a3c]">{APPT_STEPS[current]}</span>
      </p>
    </div>);
}
export default AppointmentStepIndicator;
