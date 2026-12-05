import NotReady from "./NotReady";
import { CARD } from "./salesFormat";

const SERIES = "#6250d6";
const BAR_HEIGHT = 140;

/** 8, 2.5 (averages keep one decimal). */
const count = (value) => Number(value.toFixed(1)).toString();
const visitsWord = (value) => (value === 1 ? "visit" : "visits");

/** Next week: the usual number of visits per weekday, next to what is already booked. */
export default function ExpectedVisits({ visits }) {
    const booked = visits.days.reduce((sum, day) => sum + day.booked, 0);
    const bookedLine = `Already booked for ${visits.weekLabel}: ${booked} ${visitsWord(booked)}.`;

    if (!visits.ready) {
        return (<section className={`${CARD} flex min-w-0 flex-col gap-4`}>
          <h2 className="text-base font-bold text-[#1a0a3c]">Expected visits next week</h2>
          <NotReady title="Not enough history for visit averages yet">
            {visits.readyOn
                ? `Averages need ${visits.weeksNeeded} full weeks of visits. They will appear on their own around ${visits.readyOn}.`
                : "Averages start once the clinic has visits."}
          </NotReady>
          <p className="text-sm text-gray-700">{bookedLine}</p>
        </section>);
    }

    const max = Math.max(1, ...visits.days.map((day) => Math.max(day.expected, day.booked)));
    const busiest = visits.days.reduce((best, day) => (day.expected > best.expected ? day : best), visits.days[0]);

    return (<section className={`${CARD} flex min-w-0 flex-col gap-4`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Expected visits next week</h2>
        <p className="mt-1 text-xs text-gray-500">{visits.weekLabel} · the average for each weekday over the last {visits.weeksUsed} weeks</p>
      </div>

      <ol className="flex items-end justify-between gap-1.5 border-b border-[#e3ddf2] px-1" style={{ height: BAR_HEIGHT + 28 }}>
        {visits.days.map((day) => (<li key={day.date} className="flex h-full flex-1 flex-col items-center justify-end gap-1.5">
            <span className="sr-only">{day.label}: about {count(day.expected)} expected, {day.booked} booked.</span>
            <span className="text-xs font-bold text-[#1a0a3c] tabular-nums" aria-hidden="true">{count(day.expected)}</span>
            <span className="w-5 rounded-t" style={{ height: Math.max(2, (day.expected / max) * BAR_HEIGHT), background: SERIES }} aria-hidden="true"/>
          </li>))}
      </ol>
      <div className="-mt-2 flex justify-between gap-1.5 px-1" aria-hidden="true">
        {visits.days.map((day) => (<div key={day.date} className="flex flex-1 flex-col items-center">
            <span className="text-xs font-semibold text-gray-700">{day.short}</span>
            <span className="text-[11px] text-gray-500 tabular-nums">{day.booked} booked</span>
          </div>))}
      </div>

      <p className="text-sm text-gray-700">
        {busiest.expected > 0 && <>Busiest: <strong className="text-[#1a0a3c]">{busiest.label}</strong> (about {count(busiest.expected)} {visitsWord(busiest.expected)}). </>}
        {bookedLine}
      </p>
    </section>);
}
