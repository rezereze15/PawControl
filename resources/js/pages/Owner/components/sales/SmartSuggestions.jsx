import { useId, useState } from "react";
import { CARD } from "./salesFormat";

/** How many suggestions show before "Show N more". */
const SHOWN = 4;

const ICON_PROPS = { width: 18, height: 18, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: 2, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true };

// Each kind (SalesSuggestions::suggestion) has its own icon, not only its own colour.
const KINDS = {
    stock: { className: "bg-[#fdecea] text-[#b42318]", icon: <svg {...ICON_PROPS}><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg> },
    money: { className: "bg-[#fff4e0] text-[#8a4b00]", icon: <svg {...ICON_PROPS}><circle cx="12" cy="12" r="9"/><path d="M12 7v6"/><path d="M12 17h.01"/></svg> },
    down: { className: "bg-[#fff4e0] text-[#8a4b00]", icon: <svg {...ICON_PROPS}><path d="M3 7l6 6 4-4 8 8"/><path d="M15 17h6v-6"/></svg> },
    up: { className: "bg-[#e6f5eb] text-[#0a6b2c]", icon: <svg {...ICON_PROPS}><path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/></svg> },
    calendar: { className: "bg-[#e8f1fc] text-[#1c5cab]", icon: <svg {...ICON_PROPS}><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg> },
    people: { className: "bg-[#efeafc] text-[#4b2bb0]", icon: <svg {...ICON_PROPS}><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/></svg> },
};

/**
 * Smart suggestions (App\Support\SalesSuggestions): what the rules noticed in the numbers,
 * most urgent first, each with what it is based on.
 */
export default function SmartSuggestions({ suggestions, hasData }) {
    const [showAll, setShowAll] = useState(false);
    const listId = useId();
    const hidden = suggestions.length - SHOWN;
    const shown = showAll ? suggestions : suggestions.slice(0, SHOWN);

    return (<section className={`${CARD} flex min-w-0 flex-col gap-4`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Smart suggestions</h2>
        <p className="mt-1 text-xs text-gray-500">Written by rules that check your numbers each time the report loads</p>
      </div>

      {suggestions.length === 0 ? (<p className="flex items-center justify-center gap-2 rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">
          {hasData && <svg {...ICON_PROPS} className="shrink-0 text-[#0a6b2c]"><path d="M5 12l5 5 9-10"/></svg>}
          {hasData ? "Nothing needs your attention right now." : "Suggestions appear once the clinic has paid bills and visits."}
        </p>) : (<>
          {/* One column with thin lines between, so it fits beside Latest payments. */}
          <ul id={listId} className="flex flex-col divide-y divide-[#f0edf6]">
            {shown.map((suggestion) => {
                const kind = KINDS[suggestion.kind] ?? KINDS.up;
                return (<li key={suggestion.id} className="flex items-start gap-3 py-3 first:pt-0 last:pb-0">
                    <span className={`flex size-9 shrink-0 items-center justify-center rounded-[10px] ${kind.className}`}>{kind.icon}</span>
                    <div className="flex min-w-0 flex-col gap-0.5">
                      <p className="text-sm font-bold text-[#1a0a3c]">{suggestion.title}</p>
                      {suggestion.detail && <p className="text-[13px] text-[#3d3553]">{suggestion.detail}</p>}
                      <p className="mt-0.5 text-[11.5px] text-gray-500">Based on: {suggestion.basis}</p>
                    </div>
                  </li>);
            })}
          </ul>
          {hidden > 0 && (<button type="button" aria-expanded={showAll} aria-controls={listId} onClick={() => setShowAll((open) => !open)} className="min-h-10 self-start rounded-xl px-3 text-[13px] font-bold text-paw-blue transition-colors hover:bg-paw-blue-soft">
              {showAll ? "Show fewer" : `Show ${hidden} more`}
            </button>)}
        </>)}
    </section>);
}
