import { unitLabel } from "../../../shared/dashboard/units";
import { CARD, doctor, peso } from "../sales/salesFormat";
import { EXAMPLES, joinNames, plural } from "./homeFormat";

const ICON_PROPS = { width: 18, height: 18, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: 2.2, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true };

// Each kind of line has its own icon and words, so it never relies on colour alone.
const TONES = {
    urgent: { box: "bg-[#fdecea] text-[#7a1a12]", icon: "text-[#b42318]", button: "border-[#f3c4bf]" },
    warning: { box: "bg-[#fff4e0] text-[#6b3a00]", icon: "text-[#8a4b00]", button: "border-[#f0d9ad]" },
    good: { box: "bg-[#e6f5eb] text-[#0a5a25]", icon: "text-[#0a6b2c]" },
};

const ICONS = {
    corrections: <svg {...ICON_PROPS}><path d="M12 3l9 16H3l9-16z"/><path d="M12 10v4M12 17h.01"/></svg>,
    unpaid: <svg {...ICON_PROPS}><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>,
    supplies: <svg {...ICON_PROPS}><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/></svg>,
    clear: <svg {...ICON_PROPS} strokeWidth={3}><path d="M5 12l5 5 9-10"/></svg>,
};

function Alert({ tone, icon, title, detail, action }) {
    const style = TONES[tone];
    return (<div className={`flex flex-wrap items-center gap-3 rounded-xl px-3.5 py-3 ${style.box}`}>
      <span className={`grid size-9 flex-none place-items-center rounded-[10px] bg-white ${style.icon}`}>{icon}</span>
      <div className="min-w-[220px] flex-1">
        <p className="text-sm font-bold">{title}</p>
        {detail && <p className="mt-0.5 text-xs">{detail}</p>}
      </div>
      {action && (<button type="button" onClick={action.onClick} className={`min-h-10 rounded-[10px] border bg-white px-3.5 text-[13px] font-bold text-paw-blue transition-colors hover:bg-paw-blue-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-300 ${style.button}`}>
          {action.label} <span aria-hidden="true">→</span>
        </button>)}
    </div>);
}

/**
 * What needs the owner today, most urgent first: corrections waiting for approval,
 * unpaid bills older than 7 days, supplies at or below their reorder level.
 */
export default function AttentionList({ home, onOpenAmendments }) {
    const { corrections, unpaid, lowSupplies } = home;

    const alerts = [
        corrections.count > 0 && {
            key: "corrections",
            tone: "urgent",
            icon: ICONS.corrections,
            title: `${plural(corrections.count, "record correction")} waiting for your approval`,
            detail: corrections.pets.length > 0 && corrections.requestedBy.length > 0
                ? `${joinNames(corrections.requestedBy.map(doctor))} asked to fix records for ${joinNames(corrections.pets, corrections.pets.length === EXAMPLES && corrections.count > EXAMPLES)}`
                : null,
            action: { label: "Review now", onClick: onOpenAmendments },
        },
        unpaid.olderThanWeek > 0 && {
            key: "unpaid",
            tone: "warning",
            icon: ICONS.unpaid,
            title: `${plural(unpaid.olderThanWeek, "unpaid bill")} older than 7 days · ${peso(unpaid.olderThanWeekAmount)}`,
            detail: "Ask the Clerk to follow up with these pet owners.",
        },
        lowSupplies.count > 0 && {
            key: "supplies",
            tone: "warning",
            icon: ICONS.supplies,
            title: `${plural(lowSupplies.count, "supply", "supplies")} running low`,
            detail: [
                ...lowSupplies.items.map((item) => `${item.name}: ${item.inStock.toLocaleString()} ${unitLabel(item.unit, item.inStock)} left`),
                ...(lowSupplies.count > lowSupplies.items.length ? [`and ${lowSupplies.count - lowSupplies.items.length} more`] : []),
            ].join(" · ") + ". Ask the Admin to restock them.",
        },
    ].filter(Boolean);

    return (<section className={`${CARD} flex flex-col gap-3`} aria-labelledby="owner-attention-title">
      <div className="flex items-center justify-between gap-3">
        <h2 id="owner-attention-title" className="text-base font-bold text-[#1a0a3c]">Needs your attention</h2>
        {alerts.length > 0 && <span className="text-xs font-semibold text-gray-500">{plural(alerts.length, "thing")}</span>}
      </div>

      {alerts.length === 0 ? (<Alert tone="good" icon={ICONS.clear} title="Everything is on track" detail="No corrections waiting, no unpaid bills older than 7 days and no supplies running low."/>) : (<ul className="flex flex-col gap-2.5">
          {alerts.map(({ key, ...alert }) => <li key={key}><Alert {...alert}/></li>)}
        </ul>)}
    </section>);
}
