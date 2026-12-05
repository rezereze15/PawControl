/**
 * Corrections to Completed medical records (MedicalRecordAmendment on the server):
 * requested by the vet who completed the record, approved or rejected by the clinic owner.
 */

/** Same fields and labels as MedicalRecordAmendment::FIELDS; the record payload keys in camelCase. */
export const AMENDMENT_FIELDS = [
    { key: "diagnosis", recordKey: "diagnosis", label: "Diagnosis" },
    { key: "treatment", recordKey: "treatment", label: "Treatment" },
    { key: "suggestions", recordKey: "suggestions", label: "Home care & suggestions" },
    { key: "lab_results", recordKey: "labResults", label: "Lab results" },
    { key: "vet_notes", recordKey: "vetNotes", label: "Vet notes" },
];

const STATUS_STYLES = {
    Pending: "border-amber-300 bg-amber-50 text-amber-800",
    Approved: "border-emerald-300 bg-emerald-50 text-emerald-800",
    Rejected: "border-red-300 bg-red-50 text-red-700",
};

export function AmendmentStatusBadge({ status }) {
    return (<span className={`inline-flex whitespace-nowrap rounded-full border px-2.5 py-0.5 text-[11px] font-semibold ${STATUS_STYLES[status] ?? "border-gray-300 bg-gray-50 text-gray-600"}`}>
      {status}
    </span>);
}

export function formatStamp(iso) {
    const date = new Date(iso);
    return Number.isNaN(date.getTime()) ? "—" : new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", year: "numeric", hour: "numeric", minute: "2-digit" }).format(date);
}

/** Before and after, side by side (stacked on phones). Empty text shows as "(empty)". */
export function AmendmentDiff({ oldValue, newValue }) {
    const empty = <span className="italic text-gray-400">(empty)</span>;
    return (<div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
      <div className="rounded-lg border border-red-100 bg-red-50/60 px-3 py-2">
        <p className="mb-1 text-[11px] font-bold uppercase tracking-wider text-red-700">Before</p>
        <p className="whitespace-pre-line break-words text-sm text-[#2e2944]">{oldValue?.trim() ? oldValue : empty}</p>
      </div>
      <div className="rounded-lg border border-emerald-100 bg-emerald-50/60 px-3 py-2">
        <p className="mb-1 text-[11px] font-bold uppercase tracking-wider text-emerald-700">After</p>
        <p className="whitespace-pre-line break-words text-sm text-[#2e2944]">{newValue?.trim() ? newValue : empty}</p>
      </div>
    </div>);
}

/** A record's audit trail, oldest first: what changed, who asked and why, who decided. */
export function AmendmentHistory({ amendments = [], currentUserId }) {
    if (amendments.length === 0) return null;
    return (<div className="flex flex-col gap-2">
      <span className="text-[11px] font-bold uppercase tracking-wider text-[#5b5570]">Amendment history</span>
      <ol className="flex flex-col gap-2">
        {amendments.map((a) => (<li key={a.id} className="rounded-xl border border-[#ebe8f2] bg-white px-3.5 py-3">
            <details>
              <summary className="flex cursor-pointer list-none flex-wrap items-center gap-2 text-[13px]">
                <AmendmentStatusBadge status={a.status}/>
                <span className="font-semibold text-[#1a0a3c]">{a.fieldLabel}</span>
                <span className="text-[#5b5570]">
                  · {currentUserId != null && a.requestedById === currentUserId ? "You" : `Dr. ${a.requestedBy ?? "—"}`}, {formatStamp(a.requestedAt)}
                </span>
                <span className="ml-auto text-xs font-semibold text-paw-blue">Details</span>
              </summary>
              <div className="mt-3 flex flex-col gap-2.5">
                <p className="text-[13px] text-[#3f3a52]"><span className="font-semibold">Reason:</span> {a.reason}</p>
                <AmendmentDiff oldValue={a.oldValue} newValue={a.newValue}/>
                {a.status !== "Pending" && (<p className="text-xs text-[#5b5570]">
                    {a.status} by {a.reviewedBy ?? "the clinic owner"}{a.reviewedAt ? `, ${formatStamp(a.reviewedAt)}` : ""}
                    {a.reviewNote && <span className="mt-1 block text-[13px] text-[#3f3a52]"><span className="font-semibold">Note:</span> {a.reviewNote}</span>}
                  </p>)}
                {a.status === "Pending" && <p className="text-xs text-amber-800">Waiting for the clinic owner&apos;s approval. The record shows the old text until then.</p>}
              </div>
            </details>
          </li>))}
      </ol>
    </div>);
}
