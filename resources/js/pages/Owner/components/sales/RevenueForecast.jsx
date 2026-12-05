import { Area, CartesianGrid, ComposedChart, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import NotReady from "./NotReady";
import { CARD, compactPeso, peso } from "./salesFormat";

const SERIES = "#6250d6";
const AXIS_TICK = { fontSize: 11, fill: "#6b6480" };

/** A forecast is a guess: show it to the nearest ₱100. */
const about = (amount) => peso(Math.round(amount / 100) * 100);

function ForecastTooltip({ active, payload }) {
    const point = payload?.[0]?.payload;
    if (!active || !point) return null;
    return (<div className="rounded-xl border border-[#e3ddf2] bg-white px-3 py-2 shadow-[0_6px_18px_rgba(26,10,60,0.12)]">
      <p className="text-[11px] text-gray-500">{point.label}</p>
      {point.actual !== null ? (<>
          <p className="text-[15px] font-bold text-[#1a0a3c] tabular-nums">{peso(point.actual)}</p>
          <p className="text-[11px] text-gray-500">Paid (finished month)</p>
        </>) : (<>
          <p className="text-[15px] font-bold text-[#1a0a3c] tabular-nums">about {about(point.forecast)}</p>
          <p className="text-[11px] text-gray-500">Likely {about(point.range[0])} – {about(point.range[1])}</p>
          {point.soFar !== null && <p className="text-[11px] text-gray-500">{peso(point.soFar)} paid so far</p>}
        </>)}
    </div>);
}

/** Hollow dots only on the months ahead (the finished months have solid dots). */
function ForecastDot({ cx, cy, payload, index }) {
    if (payload?.actual !== null || cx == null || cy == null) return <g key={`forecast-dot-${index}`}/>;
    return <circle key={`forecast-dot-${index}`} cx={cx} cy={cy} r={4} fill="#ffffff" stroke={SERIES} strokeWidth={2}/>;
}

function Header({ children }) {
    return (<div className="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Revenue forecast</h2>
        <p className="mt-1 text-xs text-gray-500">Solid line: finished months. Dashed line: expected.</p>
      </div>
      {children}
    </div>);
}

/** This month and next month, from the trend of the last full months (SalesForecast::revenue). */
export default function RevenueForecast({ revenue }) {
    if (!revenue.ready) {
        return (<section className={`${CARD} flex min-w-0 flex-col gap-4`}>
          <Header/>
          <NotReady title="Not enough history for a revenue forecast yet">
            {revenue.readyOn
                ? `A trend needs ${revenue.monthsNeeded} full months of paid bills. There ${revenue.monthsSoFar === 1 ? "is 1" : `are ${revenue.monthsSoFar}`} so far, so the forecast will appear on its own around ${revenue.readyOn}.`
                : "The forecast starts once the clerk marks bills as paid."}
          </NotReady>
        </section>);
    }

    const { thisMonth, nextMonth } = revenue;

    return (<section className={`${CARD} min-w-0`}>
      <Header>
        <div className="text-right">
          <p className="text-xs font-semibold text-gray-500">{nextMonth.label}</p>
          <p className="text-2xl font-extrabold tracking-tight text-[#1a0a3c] tabular-nums">about {about(nextMonth.forecast)}</p>
          <p className="text-xs text-gray-500">likely between {about(nextMonth.low)} and {about(nextMonth.high)}</p>
        </div>
      </Header>

      <div className="mt-4 h-56" role="img" aria-label={`Revenue forecast: about ${about(thisMonth.forecast)} for ${thisMonth.label} and about ${about(nextMonth.forecast)} for ${nextMonth.label}.`}>
        <ResponsiveContainer width="100%" height="100%">
          <ComposedChart data={revenue.points} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
            <CartesianGrid vertical={false} stroke="#efecf5"/>
            <XAxis dataKey="short" tick={AXIS_TICK} tickLine={false} axisLine={{ stroke: "#e3ddf2" }} interval={0}/>
            <YAxis tick={AXIS_TICK} tickLine={false} axisLine={false} tickFormatter={compactPeso} width={56} allowDecimals={false}/>
            <Tooltip content={<ForecastTooltip/>} cursor={{ stroke: "#cfc8e6" }}/>
            {/* [low, high] pairs: Recharts fills the band between them. */}
            <Area type="linear" dataKey="range" stroke="none" fill={SERIES} fillOpacity={0.12} activeDot={false} connectNulls={false} isAnimationActive={false}/>
            <Line type="linear" dataKey="actual" stroke={SERIES} strokeWidth={2} dot={{ r: 4, fill: SERIES, stroke: "#ffffff", strokeWidth: 2 }} activeDot={{ r: 5 }} connectNulls={false} isAnimationActive={false}/>
            <Line type="linear" dataKey="forecast" stroke={SERIES} strokeWidth={2} strokeDasharray="5 5" dot={<ForecastDot/>} activeDot={false} connectNulls={false} isAnimationActive={false}/>
          </ComposedChart>
        </ResponsiveContainer>
      </div>

      <p className="mt-3 text-sm text-gray-700">
        <strong className="text-[#1a0a3c]">{thisMonth.label}:</strong> about {about(thisMonth.forecast)} expected, {peso(thisMonth.soFar)} paid so far.
      </p>
      <p className="mt-3 rounded-xl bg-[#f7f5fc] px-4 py-3 text-xs text-gray-700">
        <strong className="text-[#1a0a3c]">How this works:</strong> we draw the straight line that best fits the last {revenue.monthsUsed} full months (a "trend line") and continue it ahead. The shaded band shows how far real months usually land from that line.
      </p>
    </section>);
}
