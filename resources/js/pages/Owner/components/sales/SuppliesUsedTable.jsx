import { unitLabel } from "../../../shared/dashboard/units";
import { CARD, peso } from "./salesFormat";

const ICON_PROPS = { width: 12, height: 12, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeLinecap: "round", strokeLinejoin: "round", "aria-hidden": true };

/** Low = at or below the reorder level (same rule as the Medical Supplies module). */
function StockTag({ low }) {
    return low ? (<span className="inline-flex items-center gap-1 rounded-full bg-[#fff4e0] px-2.5 py-0.5 text-xs font-bold text-[#8a4b00]">
        <svg {...ICON_PROPS} strokeWidth="2.5"><circle cx="12" cy="12" r="9"/><path d="M12 7v6"/><path d="M12 17h.01"/></svg>
        Low
      </span>) : (<span className="inline-flex items-center gap-1 rounded-full bg-[#e6f5eb] px-2.5 py-0.5 text-xs font-bold text-[#0a6b2c]">
        <svg {...ICON_PROPS} strokeWidth="3"><path d="M5 12l5 5 9-10"/></svg>
        OK
      </span>);
}

const amount = (quantity, unit) => `${quantity.toLocaleString()} ${unitLabel(unit, quantity)}`;

/** Supplies the vets used on the records completed in the period, with today's stock. */
export default function SuppliesUsedTable({ supplies }) {
    return (<section className={`${CARD} min-w-0`}>
      <h2 className="text-base font-bold text-[#1a0a3c]">Supplies used</h2>
      <p className="mt-1 text-xs text-gray-500">On records completed in this period, valued at the price saved on each record. Stock is today's.</p>

      {supplies.length === 0 ? (<p className="mt-4 rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No supplies used on completed records in this period yet.</p>) : (<div className="mt-3 overflow-x-auto">
          <table className="w-full min-w-[620px] text-left text-sm">
            <thead className="text-[11px] uppercase tracking-wide text-gray-500">
              <tr>
                <th className="py-2 pr-3 font-semibold">Supply</th>
                <th className="py-2 pr-3 font-semibold">Used</th>
                <th className="py-2 pr-3 text-right font-semibold">Value</th>
                <th className="py-2 pr-3 font-semibold">In stock</th>
                <th className="py-2 font-semibold">Stock</th>
              </tr>
            </thead>
            <tbody>
              {supplies.map((supply) => (<tr key={supply.id} className="border-t border-[#f0edf6]">
                  <td className="py-2.5 pr-3 font-semibold text-[#1a0a3c]">{supply.name}</td>
                  <td className="py-2.5 pr-3 text-gray-600 tabular-nums">{amount(supply.used, supply.unit)}</td>
                  <td className="py-2.5 pr-3 text-right font-bold text-[#1a0a3c] tabular-nums">{peso(supply.value)}</td>
                  <td className="py-2.5 pr-3 text-gray-600 tabular-nums">{amount(supply.inStock, supply.unit)}</td>
                  <td className="py-2.5"><StockTag low={supply.low}/></td>
                </tr>))}
            </tbody>
          </table>
        </div>)}
    </section>);
}
