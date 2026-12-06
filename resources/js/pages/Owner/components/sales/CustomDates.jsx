import { useState } from "react";

/** The longest range in days: SalesReport::MAX_CUSTOM_DAYS on the server (2 years). */
const MAX_DAYS = 731;

/** Same look as the date filters in Pet Medical Records, at a 40px touch height. */
const INPUT = "min-h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-700 focus:border-paw-blue focus:outline-none";

/** Days from one "YYYY-MM-DD" to another, both counted. Both read as UTC midnight, so the gap is whole days. */
function daysBetween(from, to) {
    return Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000) + 1;
}

/**
 * Why these dates can't be shown, in plain words, or null when they can. The same checks
 * as the server (SalesReport::customDays). "YYYY-MM-DD" dates compare correctly as text.
 */
function problemWith(from, to, today) {
    if (!from || !to) return "Pick both dates.";
    if (from > to) return "The start date is after the end date.";
    if (to > today) return "The end date can't be after today.";
    if (daysBetween(from, to) > MAX_DAYS) return "Pick dates at most 2 years apart.";
    return null;
}

/**
 * Sales Reports → Custom dates: a From and a To day (clinic dates), up to today. It opens
 * with the dates on screen; "Show report" stays off until the dates can be used.
 */
export default function CustomDates({ id, initialFrom, initialTo, today, busy, onShow, onClose }) {
    const [from, setFrom] = useState(initialFrom);
    const [to, setTo] = useState(initialTo);
    const problem = problemWith(from, to, today);

    const submit = (event) => {
        event.preventDefault();
        if (!problem) onShow(from, to);
    };

    return (<form id={id} onSubmit={submit} aria-label="Custom dates" className="flex flex-wrap items-end gap-3 rounded-2xl border border-[#e3ddf2] bg-white p-3 shadow-sm">
      <label className="flex flex-col gap-1 text-xs font-semibold text-gray-500">
        From
        <input type="date" value={from} max={today} onChange={(event) => setFrom(event.target.value)} className={INPUT}/>
      </label>
      <label className="flex flex-col gap-1 text-xs font-semibold text-gray-500">
        To
        <input type="date" value={to} min={from || undefined} max={today} onChange={(event) => setTo(event.target.value)} className={INPUT}/>
      </label>
      <button type="submit" disabled={Boolean(problem) || busy} className="min-h-10 rounded-xl bg-paw-blue px-4 text-[13px] font-bold text-white transition-colors hover:bg-paw-blue-dark disabled:cursor-not-allowed disabled:opacity-50">
        Show report
      </button>
      <button type="button" onClick={onClose} className="min-h-10 rounded-xl px-3 text-[13px] font-bold text-[#3d3553] transition-colors hover:bg-paw-blue-soft">
        Cancel
      </button>
      {/* Always in the page, so screen readers hear the message when it changes. */}
      <p aria-live="polite" className={problem ? "w-full text-xs font-semibold text-[#b42318]" : "sr-only"}>{problem}</p>
    </form>);
}
