import { CARD } from "./salesFormat";

const SERIES = "#6250d6";

/**
 * A ranked list drawn as bars: name above, bar, value at its tip. Plain HTML rather
 * than a chart, so long names ("Surgery & Intensive Monitoring") wrap instead of
 * being squeezed into an axis.
 *
 * rows: [{ name, value (number, sets the bar length), label (text shown at the tip),
 *          detail (optional gray text beside the name), key (optional, when names can repeat) }]
 */
export default function RankedBars({ title, subtitle, rows, emptyText }) {
    const max = Math.max(...rows.map((row) => row.value), 0);

    return (<section className={`${CARD} flex min-w-0 flex-col gap-3.5`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">{title}</h2>
        <p className="mt-1 text-xs text-gray-500">{subtitle}</p>
      </div>

      {rows.length === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">{emptyText}</p>) : (<ol className="flex flex-col gap-3">
          {rows.map((row) => (<li key={row.key ?? row.name} className="flex flex-col gap-1.5">
              <div className="flex flex-wrap justify-between gap-x-3">
                <span className="text-[13px] font-semibold text-gray-700">{row.name}</span>
                {row.detail && <span className="text-xs text-gray-500">{row.detail}</span>}
              </div>
              <div className="flex items-center gap-2">
                {/* Bars stop at 78% of the width, leaving room for the value at the tip. */}
                <div className="h-3.5 rounded-r" style={{ width: `${max > 0 ? Math.max(2, (row.value / max) * 78) : 2}%`, background: SERIES }} aria-hidden="true"/>
                <span className="whitespace-nowrap text-[12.5px] font-bold text-[#1a0a3c] tabular-nums">{row.label}</span>
              </div>
            </li>))}
        </ol>)}
    </section>);
}
