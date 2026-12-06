import { Area, CartesianGrid, ComposedChart, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { CARD, compactPeso, peso } from "./salesFormat";
import ChartReading from "./ChartReading";

const SERIES = "#6250d6";
const AXIS_TICK = { fontSize: 11, fill: "#6b6480" };

const hasValue = (value) => value !== null && value !== undefined;

function RevenueTooltip({ active, payload }) {
    const point = payload?.[0]?.payload;
    if (!active || !point) return null;
    const ahead = point.paid === null;
    const value = ahead ? point.expected : point.paid;
    if (!hasValue(value)) return null;
    return (<div className="rounded-xl border border-[#e3ddf2] bg-white px-3 py-2 shadow-[0_6px_18px_rgba(26,10,60,0.12)]">
      <p className="text-[11px] text-gray-500">{point.label}</p>
      <p className="text-[15px] font-bold text-[#1a0a3c] tabular-nums">{ahead ? "about " : ""}{peso(value)}</p>
      <p className="text-[11px] text-gray-500">{ahead ? "Expected" : "Paid"}</p>
    </div>);
}

/** Solid line = paid; dashed line = expected (shown only when there is enough history). */
function Legend() {
    return (<div className="flex gap-4 text-xs text-gray-600" aria-hidden="true">
      <span className="inline-flex items-center gap-1.5"><span className="h-0.5 w-5" style={{ background: SERIES }}/>Paid</span>
      <span className="inline-flex items-center gap-1.5"><span className="w-5 border-t-2 border-dashed" style={{ borderColor: SERIES }}/>Expected</span>
    </div>);
}

/** What one chart point covers (report.unit): an hour (Today), a day, or a month. */
const SUBTITLES = {
    hour: "Paid bills, counted in the hour they were paid",
    day: "Paid bills, counted on the day they were paid",
    month: "Paid bills, counted on the day they were paid, per month",
};
const TABLE_HEADINGS = { hour: "Hour", day: "Day", month: "Month" };

/**
 * "How to read it": what one point is, then the dashed line when it shows, or where the
 * line stops when the period runs past now.
 */
function howToRead(unit, hasExpected, stopsEarly) {
    const intro = `Each point is one ${unit}'s payments.`;
    if (hasExpected) {
        return `${intro} The solid line is money already received; the dashed line is what past ${unit === "month" ? "months" : "weeks"} suggest for the ${unit}s still to come.`;
    }
    if (stopsEarly) return `${intro} The line stops at ${unit === "hour" ? "the current hour" : "today"}.`;
    return intro;
}

/** About 5 labels along the bottom, whatever the number of points (a month: every 7th day). */
function tickInterval(points) {
    return points > 12 ? Math.ceil(points / 5) - 1 : 0;
}

/**
 * Money received per hour (Today), per day (week, month, short custom ranges) or per month
 * (year, long custom ranges). The solid line stops now; for the week, month and year the
 * dashed line continues with what is expected (SalesForecast::expectedFor).
 */
export default function RevenueChart({ report }) {
    const { series, unit, totals } = report;
    const hasExpected = series.some((point) => point.paid === null && hasValue(point.expected));
    const stopsEarly = series.some((point) => point.paid === null);

    return (<section className={`${CARD} min-w-0`}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-base font-bold text-[#1a0a3c]">Revenue over time</h2>
          <p className="mt-1 text-xs text-gray-500">{SUBTITLES[unit] ?? SUBTITLES.day}</p>
        </div>
        {totals.revenue > 0 && hasExpected && <Legend/>}
      </div>

      {totals.revenue === 0 ? (<div className="mt-4 flex h-56 items-center justify-center rounded-xl bg-[#f7f5fc] px-4 text-center text-sm text-gray-500">
          No paid bills in this period yet. The chart fills in as the clerk marks bills as paid.
        </div>) : (<div className="mt-4 h-60" role="img" aria-label={`Revenue chart, ${report.rangeLabel}: ${peso(totals.revenue)} in total.`}>
          <ResponsiveContainer width="100%" height="100%">
            <ComposedChart data={series} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
              <CartesianGrid vertical={false} stroke="#efecf5"/>
              <XAxis dataKey="short" tick={AXIS_TICK} tickLine={false} axisLine={{ stroke: "#e3ddf2" }} interval={tickInterval(series.length)} minTickGap={8}/>
              <YAxis tick={AXIS_TICK} tickLine={false} axisLine={false} tickFormatter={compactPeso} width={56} allowDecimals={false}/>
              <Tooltip content={<RevenueTooltip/>} cursor={{ stroke: "#cfc8e6" }}/>
              <Area type="linear" dataKey="paid" stroke={SERIES} strokeWidth={2} fill={SERIES} fillOpacity={0.1} dot={false} activeDot={{ r: 5, fill: SERIES, stroke: "#ffffff", strokeWidth: 2 }} connectNulls={false} isAnimationActive={false}/>
              {hasExpected && (<Line type="linear" dataKey="expected" stroke={SERIES} strokeWidth={2} strokeDasharray="5 5" dot={false} activeDot={{ r: 5, fill: "#ffffff", stroke: SERIES, strokeWidth: 2 }} connectNulls={false} isAnimationActive={false}/>)}
            </ComposedChart>
          </ResponsiveContainer>
        </div>)}

      <ChartReading readings={report.readings?.revenue} how={howToRead(unit, hasExpected, stopsEarly)} className="mt-4"/>

      {totals.revenue > 0 && (<details className="mt-3 text-sm">
          <summary className="cursor-pointer text-xs font-semibold text-paw-blue">Show the numbers as a table</summary>
          <div className="mt-2 max-h-56 overflow-y-auto rounded-xl border border-[#f0edf6]">
            <table className="w-full text-left text-xs">
              <thead className="sticky top-0 bg-[#f7f5fc] text-gray-500">
                <tr>
                  <th className="px-3 py-2 font-semibold">{TABLE_HEADINGS[unit] ?? TABLE_HEADINGS.day}</th>
                  <th className="px-3 py-2 text-right font-semibold">Paid</th>
                  {hasExpected && <th className="px-3 py-2 text-right font-semibold">Expected</th>}
                </tr>
              </thead>
              <tbody>
                {series.filter((point) => point.paid !== null || (hasExpected && hasValue(point.expected))).map((point) => (<tr key={point.key} className="border-t border-[#f0edf6]">
                    <td className="px-3 py-1.5 text-gray-600">{point.label}</td>
                    <td className="px-3 py-1.5 text-right font-semibold text-[#1a0a3c] tabular-nums">{point.paid === null ? "—" : peso(point.paid)}</td>
                    {hasExpected && (<td className="px-3 py-1.5 text-right text-gray-600 tabular-nums">{point.paid === null ? peso(point.expected) : "—"}</td>)}
                  </tr>))}
              </tbody>
            </table>
          </div>
        </details>)}
    </section>);
}
