import DataTable from "@/Components/DataTable";
import StatusBadge from "@/Components/StatusBadge";
import Skeleton from "@/Components/Skeleton";
import { PetAvatar } from "../../shared/dashboard/PetAvatar";
import { RecordStatusBadge } from "../../shared/dashboard/recordStatus";
export const STATUS_BADGE = {
    Pending: "border border-yellow-400 text-yellow-600 bg-yellow-50",
    Confirmed: "border border-blue-400 text-blue-600 bg-blue-50",
    Rejected: "border border-red-400 text-red-600 bg-red-50",
    Cancelled: "bg-red-400 text-white",
};
/** Marks a clerk-created emergency walk-in (and whether the owner has no account yet). */
export function EmergencyTag({ walkIn, className = "" }) {
    return (<span className={`mt-1 flex flex-wrap gap-1 ${className}`}>
      <span className="rounded-full bg-red-100 px-2 py-0.5 text-[11px] font-bold text-red-700">Emergency</span>
      {walkIn && <span className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">Walk-in · no account</span>}
    </span>);
}

/**
 * Appointment list. Clerk view: appointment status + visit status, and a Review action.
 * Veterinarian view: accepted appointments with a day label (`dayLabel`), the linked
 * record's status and who handles it (`handler`), and a View action (where Select starts).
 */
/** Placeholder rows in the table's shape, shown while the list is being refreshed. */
function SkeletonRows({ veterinarianView, count = 5 }) {
    return Array.from({ length: count }, (_, i) => (<tr key={`skeleton-${i}`} aria-hidden="true">
        <td className="px-5 py-4">
          <Skeleton className="h-3.5 w-28"/>
          <Skeleton className="mt-1.5 h-3 w-20"/>
        </td>
        <td className="px-5 py-4">
          <div className="flex items-center gap-3">
            <Skeleton className="size-8 flex-none rounded-full"/>
            <div>
              <Skeleton className="h-3.5 w-16"/>
              <Skeleton className="mt-1.5 h-3 w-14"/>
            </div>
          </div>
        </td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-20"/></td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-14"/></td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-24"/></td>
        <td className="px-5 py-4"><Skeleton className="h-6 w-20 rounded-full"/></td>
        <td className="px-5 py-4"><Skeleton className="h-8 w-16 rounded-lg"/></td>
      </tr>));
}

export default function AppointmentTable({ appointments, veterinarianView, onView, loading = false, emptyMessage = "No appointments match these filters." }) {
    return (<DataTable className="w-full text-sm">
              <thead>
                <tr className="border-b border-gray-100">
                  {[
            "Owner",
            "Pet",
            "Date",
            "Time",
            "Type",
            veterinarianView ? "Record" : "Status",
            "Actions",
        ].map((h) => (<th key={h} className="px-5 py-4 text-left font-bold text-[#1a0a3c]">
                      {h}
                    </th>))}
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-100" aria-busy={loading}>
                {loading && <SkeletonRows veterinarianView={veterinarianView}/>}
                {!loading && appointments.length === 0 && (<tr>
                    <td colSpan={7} className="px-5 py-12 text-center text-sm text-gray-400">{emptyMessage}</td>
                  </tr>)}
                {!loading && appointments.map((a) => (<tr key={a.id} className="hover:bg-gray-50 transition-colors">
                    <td className="px-5 py-4">
                      <p className="font-semibold text-[#1a0a3c] text-sm">
                        {a.owner}
                      </p>
                      <p className="text-gray-400 text-xs">{a.phone}</p>
                    </td>
                    <td className="px-5 py-4">
                      <div className="flex items-center gap-3">
                        <PetAvatar name={a.pet} photo={a.photo} size="sm"/>
                        <div>
                          <p className="font-bold text-[#1a0a3c]">{a.pet}</p>
                          <p className="text-gray-400 text-xs">{veterinarianView ? `ID-${String(a.petId).padStart(4, "0")}` : `Ref. ${a.referenceNumber}`}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-5 py-4 text-gray-600">
                      <span className="whitespace-nowrap">{a.date}</span>
                      {a.dayLabel && <span className={`block text-xs font-semibold ${a.overdue ? "text-red-600" : a.dayLabel === "Today" ? "text-paw-blue" : "text-gray-400"}`}>{a.dayLabel}</span>}
                    </td>
                    <td className="px-5 py-4 text-gray-600">{a.time}</td>
                    <td className="px-5 py-4 text-gray-600">
                      {a.type}
                      {a.isEmergency && <EmergencyTag walkIn={a.isWalkIn}/>}
                    </td>
                    {veterinarianView && (<td className="px-5 py-4">
                      <div className="flex flex-col items-start gap-1">
                        <RecordStatusBadge status={a.visitStatus}/>
                        {a.handler && <span className={`text-xs ${a.handler === "You" ? "font-semibold text-paw-blue" : "text-gray-500"}`}>{a.handler}</span>}
                      </div>
                    </td>)}
                    {!veterinarianView && (<td className="px-5 py-4">
                      <div className="flex flex-col items-start gap-1">
                        <StatusBadge className={`px-3 py-1 rounded-full text-xs font-semibold ${STATUS_BADGE[a.status] ?? ""}`}>
                          {a.status}
                        </StatusBadge>
                        {/* Visit progress from the medical record (Upcoming / Ongoing / Completed). */}
                        <RecordStatusBadge status={a.visitStatus}/>
                      </div>
                    </td>)}
                    <td className="px-5 py-4">
                      {veterinarianView ? (<button type="button" onClick={() => onView?.(a)} aria-label={`View ${a.pet}'s appointment`} className="flex w-fit items-center gap-1.5 rounded-lg p-2 text-gray-500 transition hover:bg-paw-blue-soft hover:text-paw-blue focus:outline-none focus:ring-2 focus:ring-violet-300">
                          <svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                          </svg>
                          <span className="text-xs font-bold">View</span>
                        </button>) : (<button type="button" onClick={() => onView?.(a)} aria-label={`View ${a.pet}'s appointment`} className="rounded-lg border border-paw-blue px-3 py-1.5 text-xs font-semibold text-paw-blue transition-colors hover:bg-paw-blue-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-paw-blue/40 focus-visible:ring-offset-2">View</button>)}
                    </td>
                  </tr>))}
              </tbody>
            </DataTable>);
}
