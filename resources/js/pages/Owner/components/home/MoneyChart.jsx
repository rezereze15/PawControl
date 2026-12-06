import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { CARD, compactPeso, peso } from "../sales/salesFormat";
import { shortDate } from "./homeFormat";
import HomeLink from "./HomeLink";

// Same colour and axis style as the Sales Reports chart (RevenueChart).
const SERIES = "#6250d6";
const AXIS_TICK = { fontSize: 11, fill: "#6b6480" };

function DayTooltip({ active, payload }) {
    const point = payload?.[0]?.payload;
    if (!active || !point) return null;
    return (<div className="rounded-xl border border-[#e3ddf2] bg-white px-3 py-2 shadow-[0_6px_18px_rgba(26,10,60,0.12)]">
      <p className="text-[11px] text-gray-500">{point.label}</p>
      <p className="text-[15px] font-bold text-[#1a0a3c] tabular-nums">{peso(point.amount)}</p>
    </div>);
}

/**
 * Money collected per day over the last 14 days, today last (so far). A rolling 14 days
 * instead of "this month", so the chart never looks empty early in a month.
 * Same rule as Sales Reports: a bill counts on the day it was paid.
 */
export default function MoneyChart({ days, onOpenSales }) {
    const last = days.length - 1;
    const total = days.reduce((sum, day) => sum + day.amount, 0);
    const range = `${shortDate(days[0].date)} – ${shortDate(days[last].date)}`;
    const points = days.map((day, i) => ({
        ...day,
        short: i === last ? "Today" : shortDate(day.date),
        label: i === last ? `Today so far (${day.label})` : day.label,
    }));

    return (<section className={`${CARD} flex h-full min-w-0 flex-col gap-3`}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h2 className="text-base font-bold text-[#1a0a3c]">Money collected · last 14 days</h2>
          <p className="mt-1 text-xs text-gray-500">Paid bills, counted on the day they were paid · {peso(total)} from {range}</p>
        </div>
        <HomeLink onClick={onOpenSales} className="-mr-3">See full sales report</HomeLink>
      </div>

      {total === 0 ? (<div className="flex h-56 items-center justify-center rounded-xl bg-[#f7f5fc] px-4 text-center text-sm text-gray-500">
          No payments in the last 14 days. The chart fills in as the clerk marks bills as paid.
        </div>) : (<div className="h-56" role="img" aria-label={`Money collected per day, ${range}: ${peso(total)} in total.`}>
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={points} margin={{ top: 8, right: 4, bottom: 0, left: 0 }} barCategoryGap="25%">
              <CartesianGrid vertical={false} stroke="#efecf5"/>
              {/* preserveStartEnd: on a narrow screen some middle dates are skipped instead of overlapping. */}
              <XAxis dataKey="short" tick={AXIS_TICK} tickLine={false} axisLine={{ stroke: "#e3ddf2" }} interval="preserveStartEnd" minTickGap={10}/>
              <YAxis tick={AXIS_TICK} tickLine={false} axisLine={false} tickFormatter={compactPeso} width={56} allowDecimals={false}/>
              <Tooltip content={<DayTooltip/>} cursor={{ fill: "#f1eef8" }}/>
              <Bar dataKey="amount" fill={SERIES} radius={[4, 4, 0, 0]} maxBarSize={28} isAnimationActive={false}/>
            </BarChart>
          </ResponsiveContainer>
        </div>)}

      {total > 0 && (<details className="text-sm">
          <summary className="cursor-pointer text-xs font-semibold text-paw-blue">Show the numbers as a table</summary>
          <div className="mt-2 max-h-56 overflow-y-auto rounded-xl border border-[#f0edf6]">
            <table className="w-full text-left text-xs">
              <thead className="sticky top-0 bg-[#f7f5fc] text-gray-500">
                <tr>
                  <th className="px-3 py-2 font-semibold">Day</th>
                  <th className="px-3 py-2 text-right font-semibold">Collected</th>
                </tr>
              </thead>
              <tbody>
                {points.map((point) => (<tr key={point.date} className="border-t border-[#f0edf6]">
                    <td className="px-3 py-1.5 text-gray-600">{point.label}</td>
                    <td className="px-3 py-1.5 text-right font-semibold text-[#1a0a3c] tabular-nums">{peso(point.amount)}</td>
                  </tr>))}
              </tbody>
            </table>
          </div>
        </details>)}
    </section>);
}
