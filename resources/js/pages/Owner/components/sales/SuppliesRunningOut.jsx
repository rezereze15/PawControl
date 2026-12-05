import { unitLabel } from "../../../shared/dashboard/units";
import NotReady from "./NotReady";
import { CARD } from "./salesFormat";

const ICON_PROPS = { width: 12, height: 12, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: 2.5, strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true };

// Each level has a word and an icon, not only a colour.
const LEVELS = {
    now: { chip: "Reorder now", className: "bg-[#fdecea] text-[#b42318]", bar: "#d03b3b", icon: <svg {...ICON_PROPS}><path d="M12 3l9 16H3l9-16z"/><path d="M12 10v4"/><path d="M12 17h.01"/></svg> },
    soon: { chip: "Reorder soon", className: "bg-[#fff4e0] text-[#8a4b00]", bar: "#e8a317", icon: <svg {...ICON_PROPS}><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg> },
    ok: { chip: "Enough for now", className: "bg-[#e6f5eb] text-[#0a6b2c]", bar: "#0ca30c", icon: <svg {...ICON_PROPS} strokeWidth={3}><path d="M5 12l5 5 9-10"/></svg> },
};

const amount = (quantity, unit) => `${quantity.toLocaleString()} ${unitLabel(unit, quantity)}`;
const perDay = (value) => Number(value.toFixed(1)).toString();

/** Days of stock left at the rate the vets used each supply lately (SalesForecast::supplies). */
export default function SuppliesRunningOut({ supplies }) {
    return (<section className={`${CARD} flex min-w-0 flex-col gap-3`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Supplies running out</h2>
        <p className="mt-1 text-xs text-gray-500">Stock left ÷ how much the vets used per day{supplies.ready ? ` over the last ${supplies.daysUsed} days` : ""}</p>
      </div>

      {!supplies.ready && (<NotReady title="Not enough history for supply forecasts yet">
          {supplies.readyOn
            ? `This needs ${supplies.daysNeeded} days of visits. It will appear on its own around ${supplies.readyOn}.`
            : "This starts once the vets record visits."}
        </NotReady>)}

      {supplies.ready && supplies.items.length === 0 && (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No supplies were used in the last {supplies.daysUsed} days.</p>)}

      {supplies.ready && supplies.items.length > 0 && (<ul className="flex flex-col">
          {supplies.items.map((item) => {
              const level = LEVELS[item.level];
              return (<li key={item.id} className="flex flex-wrap items-center gap-x-5 gap-y-2.5 border-t border-[#f0edf6] py-3 first:border-t-0">
                  <div className="min-w-[200px] flex-1">
                    <p className="text-sm font-bold text-[#1a0a3c]">{item.name}</p>
                    <p className="mt-0.5 text-xs text-gray-500">{amount(item.inStock, item.unit)} left · uses about {perDay(item.perDay)} a day</p>
                  </div>
                  <div className="flex min-w-[180px] flex-1 flex-col gap-1.5">
                    {/* The bar shows up to 30 days of stock. */}
                    <div className="h-2 rounded bg-[#f0edf6]" aria-hidden="true">
                      <div className="h-2 rounded" style={{ width: `${Math.max(2, Math.min(100, (item.daysLeft / 30) * 100))}%`, background: level.bar }}/>
                    </div>
                    <span className="text-xs text-gray-700">
                      {item.daysLeft === 0 ? <strong className="text-[#b42318]">Out of stock</strong> : (<><strong className="text-[#1a0a3c]">about {item.daysLeft} {item.daysLeft === 1 ? "day" : "days"}</strong> · runs out around {item.runsOutOn}</>)}
                    </span>
                  </div>
                  <span className={`inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-bold ${level.className}`}>
                    {level.icon}
                    {level.chip}
                  </span>
                </li>);
          })}
        </ul>)}
    </section>);
}
