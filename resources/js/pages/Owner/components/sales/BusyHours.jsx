import { CARD } from "./salesFormat";

// One purple, light → dark: no visits, then 5 steps up to the busiest square.
const SHADES = ["#f3f1f8", "#e1dbf7", "#bfb2f0", "#9483e4", "#6a52d2", "#432aa6"];
// The numbers turn white on the two darkest shades (both pass 4.5:1 contrast).
const WHITE_FROM = 4;

const visitsWord = (count) => (count === 1 ? "visit" : "visits");

/**
 * Busiest days and hours (SalesInsights::busyHours): a heatmap drawn as a real table, so
 * screen readers can move cell by cell. Each square shows its number, so the colour is
 * never the only clue.
 */
export default function BusyHours({ busyHours, visits, rangeLabel }) {
    const { hours, days, busiest } = busyHours;
    const max = Math.max(0, ...days.flatMap((day) => day.counts));
    const level = (count) => (count === 0 || max === 0 ? 0 : Math.ceil((count / max) * (SHADES.length - 1)));

    return (<section className={`${CARD} flex min-w-0 flex-col gap-4`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Busiest days and hours</h2>
        <p className="mt-1 text-xs text-gray-500">Completed visits by the time they were booked. Darker means busier.</p>
      </div>

      {visits === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No completed visits in this period yet.</p>) : (<>
          {/* Scrolls sideways on narrow screens instead of squeezing the squares. */}
          <div className="overflow-x-auto">
            <table className="w-full min-w-[460px] table-fixed border-separate border-spacing-[3px]">
              <caption className="sr-only">Completed visits per weekday and hour, {rangeLabel}</caption>
              <thead>
                <tr>
                  <td className="w-11"/>
                  {hours.map((hour) => (<th key={hour} scope="col" className="pb-1 text-[11px] font-medium whitespace-nowrap text-gray-500">{hour}</th>))}
                </tr>
              </thead>
              <tbody>
                {days.map((day) => (<tr key={day.label}>
                    <th scope="row" className="pr-1 text-left text-xs font-semibold text-[#3d3553]">
                      <span aria-hidden="true">{day.short}</span>
                      <span className="sr-only">{day.label}</span>
                    </th>
                    {day.counts.map((count, index) => {
                        const shade = level(count);
                        return (<td key={hours[index]} title={`${day.label}, ${hours[index]}: ${count} ${visitsWord(count)}`} className="h-8 rounded text-center text-xs font-bold tabular-nums" style={{ background: SHADES[shade], color: shade >= WHITE_FROM ? "#ffffff" : "#1a0a3c" }}>
                            {count > 0 ? count : <span className="sr-only">0</span>}
                          </td>);
                    })}
                  </tr>))}
              </tbody>
            </table>
          </div>

          <div className="flex flex-wrap items-center justify-between gap-3">
            <p className="text-sm text-gray-700">
              {busiest && <>Busiest: <strong className="text-[#1a0a3c]">{busiest.label}</strong> ({busiest.visits} {visitsWord(busiest.visits)})</>}
            </p>
            <span className="inline-flex items-center gap-1 text-[11.5px] text-gray-500" aria-hidden="true">
              Less
              {SHADES.map((shade) => <span key={shade} className="size-3.5 rounded-[3px]" style={{ background: shade }}/>)}
              More
            </span>
          </div>
        </>)}
    </section>);
}
