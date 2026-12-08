/**
 * Small "i" icon that shows a hint bubble on hover or keyboard focus (tap on phones).
 * placement="bottom" opens it below, e.g. in table headers where above would be cut off.
 */
function HintIcon({ id, text, placement = "top" }) {
    const below = placement === "bottom";
    return (
        <span className="group relative inline-flex align-middle">
            <button type="button" aria-describedby={id} aria-label="More info" className="ml-1.5 grid size-4 place-items-center rounded-full text-slate-400 transition-colors hover:text-paw-blue focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-400">
                <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01" strokeLinecap="round"/></svg>
            </button>
            <span id={id} role="tooltip" className={`pointer-events-none invisible absolute left-1/2 z-20 w-56 -translate-x-1/2 whitespace-normal text-left normal-case ${below ? "top-full mt-2 -translate-y-1" : "bottom-full mb-2 translate-y-1"} rounded-lg bg-[#19043f] px-3 py-2 text-xs font-medium leading-snug text-white opacity-0 shadow-lg transition-[opacity,translate] duration-150 group-hover:visible group-hover:translate-y-0 group-hover:opacity-100 group-focus-within:visible group-focus-within:translate-y-0 group-focus-within:opacity-100`}>
                {text}
                <span className={`absolute left-1/2 -translate-x-1/2 border-4 border-transparent ${below ? "bottom-full border-b-[#19043f]" : "top-full border-t-[#19043f]"}`} aria-hidden="true"/>
            </span>
        </span>
    );
}
export default HintIcon;
