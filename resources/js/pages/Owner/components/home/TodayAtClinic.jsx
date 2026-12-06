import { LockIcon, RecordStatusBadge } from "../../../shared/dashboard/recordStatus";
import { CARD, doctor } from "../sales/salesFormat";
import HomeLink from "./HomeLink";

/**
 * The four medical record statuses, in the order a visit moves through them, with what each
 * means. Each tile wears its status colour: lighter shades of the pill (RECORD_STATUS_STYLES).
 */
const STATUSES = [
    { status: "Upcoming", hint: "No vet has picked it yet", tile: "border-amber-200 bg-amber-50", label: "text-amber-700", dot: "bg-amber-500" },
    { status: "Selected", hint: "A vet picked it, not started", tile: "border-sky-200 bg-sky-50", label: "text-sky-700", dot: "bg-sky-500" },
    { status: "Ongoing", hint: "Being examined now", tile: "border-emerald-200 bg-emerald-50", label: "text-emerald-700", dot: "animate-pulse bg-emerald-500" },
    { status: "Completed", hint: "Finished and locked", tile: "border-violet-200 bg-violet-50", label: "text-violet-800" },
];

/**
 * Today's visits by medical record status (same words and colours as Pet Medical
 * Records), then the first few visits: still in progress first, finished ones last.
 */
export default function TodayAtClinic({ visits, onOpenRecords }) {
    const more = visits.total - visits.list.length;

    return (<section className={`${CARD} flex min-w-0 flex-col gap-3`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Today at the clinic</h2>
        <p className="mt-1 text-xs text-gray-500">Today&apos;s pet medical records, by status</p>
      </div>

      <ul className="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-2">
        {STATUSES.map(({ status, hint, tile, label, dot }) => {
            const count = visits.byStatus[status] ?? 0;
            // A status with no visits today turns plain white, so the busy ones stand out.
            return (<li key={status} className={`flex flex-col gap-0.5 rounded-xl border px-3 py-2.5 ${count > 0 ? tile : "border-[#ece8f5] bg-white"}`}>
                <span className={`flex items-center gap-1.5 text-xs font-bold ${label}`}>
                  {/* Same mark as the status pill: a lock for Completed, a dot (pulsing for Ongoing) for the rest. */}
                  {status === "Completed" ? <LockIcon className="h-3 w-3 flex-none"/> : <span className={`size-[7px] flex-none rounded-full ${dot}`} aria-hidden="true"/>}
                  {status}
                </span>
                <span className={`text-[26px] font-extrabold leading-tight tabular-nums ${count > 0 ? "text-[#1a0a3c]" : "text-gray-400"}`}>{count}</span>
                <span className="text-[11px] leading-snug text-gray-600">{hint}</span>
              </li>);
        })}
      </ul>

      {visits.list.length === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No visits booked for today.</p>) : (<ul className="flex flex-col">
          {visits.list.map((visit) => (<li key={visit.id} className="flex items-center gap-3 border-t border-[#f0edf6] py-2.5 first:border-t-0">
              <span className="w-[60px] flex-none whitespace-nowrap text-xs font-semibold text-gray-500 tabular-nums">{visit.time}</span>
              <div className="min-w-0 flex-1">
                <p className="truncate text-sm font-bold text-[#1a0a3c]">{visit.pet}</p>
                <p className="truncate text-xs text-gray-500">{visit.service} · {visit.veterinarian ? doctor(visit.veterinarian) : "No vet yet"}</p>
              </div>
              <RecordStatusBadge status={visit.status}/>
            </li>))}
        </ul>)}

      <HomeLink onClick={onOpenRecords} className="-ml-3 mt-auto self-start">
        {more > 0 ? `+${more} more · Open Pet Medical Records` : "Open Pet Medical Records"}
      </HomeLink>
    </section>);
}
