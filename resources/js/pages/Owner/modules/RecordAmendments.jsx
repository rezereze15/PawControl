import { useEffect, useMemo, useState } from "react";
import { useForm } from "@inertiajs/react";
import SearchField from "@/Components/SearchField";
import TablePagination, { paginate } from "@/Components/TablePagination";
import { PetAvatar } from "../../shared/dashboard/PetAvatar";
import { AmendmentDiff, AmendmentStatusBadge, formatStamp } from "../../shared/dashboard/amendments";

const PAGE_SIZE = 10;
const control = "rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 focus:border-paw-blue focus:outline-none";
/** A decision changes the queue and the corrected record. */
const REVIEW_RELOAD = ["recordAmendments", "petRecords", "flash"];

function formatVisit(iso) {
    const date = new Date(iso);
    return Number.isNaN(date.getTime()) ? "—" : new Intl.DateTimeFormat("en-US", { month: "short", day: "numeric", year: "numeric" }).format(date);
}

/** One request in full: what the vet wants changed and why, and (while pending) the decision. */
function ReviewDialog({ amendment, onClose }) {
    const form = useForm({ review_note: "" });
    const [rejecting, setRejecting] = useState(false);
    const pending = amendment.status === "Pending";

    useEffect(() => {
        const onKeyDown = (event) => event.key === "Escape" && !form.processing && onClose();
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [form.processing, onClose]);

    function decide(action) {
        if (form.processing) return;
        if (action === "reject" && form.data.review_note.trim().length < 5) {
            form.setError("review_note", "Tell the vet why the correction is rejected (at least 5 characters).");
            return;
        }
        form.post(`/record-amendments/${amendment.id}/${action}`, { preserveScroll: true, preserveState: true, only: REVIEW_RELOAD, onSuccess: onClose });
    }

    return (<div className="paw-modal-backdrop" onMouseDown={(event) => {
            if (event.target === event.currentTarget && !form.processing) onClose();
        }}>
      <section role="dialog" aria-modal="true" aria-labelledby="amendment-review-title" className="paw-pet-modal" style={{ width: "min(100%, 820px)" }}>
        <header className="paw-pet-modal-header">
          <div className="flex min-w-0 items-center gap-3">
            <PetAvatar name={amendment.pet} photo={amendment.photo} size="md"/>
            <div className="min-w-0">
              <h2 id="amendment-review-title" className="flex flex-wrap items-center gap-2 text-xl font-extrabold text-[#1a0a3c]">
                <span className="truncate">{amendment.fieldLabel} correction</span>
                <AmendmentStatusBadge status={amendment.status}/>
              </h2>
              <p className="truncate text-xs text-gray-500">
                {amendment.pet} · {amendment.recordNumber} · {amendment.type} · Visit {formatVisit(amendment.visitAt)}{amendment.owner ? ` · Owner: ${amendment.owner}` : ""}
              </p>
            </div>
          </div>
          <button type="button" onClick={onClose} disabled={form.processing} aria-label="Close" className="rounded-xl p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" strokeLinecap="round"/></svg>
          </button>
        </header>

        <div className="paw-pet-modal-body flex flex-col gap-4">
          <dl className="grid grid-cols-1 gap-3 rounded-xl bg-gray-50 px-4 py-3 text-sm sm:grid-cols-2">
            <div><dt className="text-xs text-gray-500">Requested by</dt><dd className="font-semibold text-[#1a0a3c]">Dr. {amendment.requestedBy ?? "—"}</dd></div>
            <div><dt className="text-xs text-gray-500">Requested on</dt><dd className="font-semibold text-[#1a0a3c]">{formatStamp(amendment.requestedAt)}</dd></div>
            <div className="sm:col-span-2"><dt className="text-xs text-gray-500">Reason</dt><dd className="whitespace-pre-line font-semibold text-[#1a0a3c]">{amendment.reason}</dd></div>
          </dl>

          <AmendmentDiff oldValue={amendment.oldValue} newValue={amendment.newValue}/>

          {!pending && (<p className={`rounded-xl border px-4 py-3 text-sm ${amendment.status === "Approved" ? "border-emerald-100 bg-emerald-50 text-emerald-900" : "border-red-100 bg-red-50 text-red-800"}`}>
              <span className="font-bold">{amendment.status}</span> by {amendment.reviewedBy ?? "—"}{amendment.reviewedAt ? `, ${formatStamp(amendment.reviewedAt)}` : ""}
              {amendment.reviewNote && <span className="mt-1 block">Note: {amendment.reviewNote}</span>}
            </p>)}

          {pending && (<div>
              <label htmlFor="review-note" className="mb-1 block text-xs font-bold text-[#1a0a3c]">
                {rejecting ? <>Why is it rejected? <span className="text-red-500">*</span></> : "Note for the vet (optional)"}
              </label>
              <textarea id="review-note" rows={3} maxLength={1000} value={form.data.review_note} onChange={(event) => { form.setData("review_note", event.target.value); form.clearErrors(); }} placeholder={rejecting ? "e.g. The exam notes say left ear only." : ""} className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-paw-blue focus:outline-none focus:ring-1 focus:ring-paw-blue"/>
              {form.errors.review_note && <p className="mt-1 text-xs text-red-600" role="alert">{form.errors.review_note}</p>}
            </div>)}

          {form.errors.amendment && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{form.errors.amendment}</p>}
        </div>

        <footer className="paw-pet-modal-footer">
          {!pending ? (<button type="button" onClick={onClose} className="rounded-lg bg-paw-blue px-6 py-2 text-sm font-bold text-white hover:bg-paw-blue-dark">Close</button>) : rejecting ? (<>
              <button type="button" onClick={() => { setRejecting(false); form.clearErrors(); }} disabled={form.processing} className="mr-auto rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Back</button>
              <button type="button" onClick={() => decide("reject")} disabled={form.processing} className="rounded-lg bg-red-600 px-5 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-60">{form.processing ? "Rejecting…" : "Reject correction"}</button>
            </>) : (<>
              <button type="button" onClick={() => { setRejecting(true); form.clearErrors(); }} disabled={form.processing} className="mr-auto rounded-lg border-2 border-red-500 px-5 py-2 text-sm font-semibold text-red-600 hover:bg-red-50 disabled:opacity-60">Reject</button>
              <button type="button" onClick={() => decide("approve")} disabled={form.processing} className="rounded-lg bg-green-700 px-6 py-2 text-sm font-bold text-white hover:bg-green-800 disabled:opacity-60">{form.processing ? "Approving…" : "Approve & apply to record"}</button>
            </>)}
        </footer>
      </section>
    </div>);
}

/**
 * Clinic owner: corrections vets asked for on Completed (locked) records. Pending ones
 * wait for a decision; History is the audit trail of every approved and rejected request.
 */
export default function RecordAmendments({ amendments = [] }) {
    const [tab, setTab] = useState("pending");
    const [search, setSearch] = useState("");
    const [status, setStatus] = useState("All");
    const [vet, setVet] = useState("All");
    const [page, setPage] = useState(1);
    const [openId, setOpenId] = useState(null);

    const pendingCount = amendments.filter((a) => a.status === "Pending").length;
    const vets = useMemo(() => [...new Set(amendments.map((a) => a.requestedBy).filter(Boolean))].sort(), [amendments]);
    const query = search.trim().toLowerCase();
    const filtered = amendments
        .filter((a) => (tab === "pending" ? a.status === "Pending" : a.status !== "Pending"))
        .filter((a) => tab === "pending" || status === "All" || a.status === status)
        .filter((a) => vet === "All" || a.requestedBy === vet)
        .filter((a) => !query || [a.pet, a.recordNumber, a.requestedBy, a.fieldLabel, a.owner, a.reason].some((f) => String(f ?? "").toLowerCase().includes(query)));
    const { currentPage, pageCount, rows } = paginate(filtered, page, PAGE_SIZE);
    const open = amendments.find((a) => a.id === openId);
    const reset = (setter) => (value) => { setter(value); setPage(1); };

    return (<div className="flex flex-col gap-6">
      <div>
        <h1 className="text-3xl font-extrabold text-[#1a0a3c]">Record Amendments</h1>
        <p className="mt-1 text-sm text-gray-500">Corrections vets requested on completed medical records. A record changes only when you approve, and the original text is always kept.</p>
      </div>

      <div role="tablist" aria-label="Amendment requests" className="flex gap-1 self-start rounded-2xl border border-[#e3ddf2] bg-white p-1">
        {[["pending", `Pending (${pendingCount})`], ["history", "History"]].map(([id, label]) => (<button key={id} type="button" role="tab" aria-selected={tab === id} onClick={() => { setTab(id); setPage(1); }} className={`min-h-10 rounded-xl px-4 text-[13px] font-bold transition-colors ${tab === id ? "bg-paw-blue text-white" : "text-[#3d3553] hover:bg-paw-blue-soft"}`}>
            {label}
          </button>))}
      </div>

      <div className="flex flex-wrap items-end gap-4 rounded-xl bg-white px-6 py-4 shadow-sm">
        <label className="flex min-w-[16rem] flex-[2] flex-col gap-1 text-xs text-gray-500">
          Search
          <SearchField value={search} onChange={reset(setSearch)} placeholder="Search by pet, record no., vet, field or reason..." className="w-full rounded-lg border border-gray-300 py-2 pl-9 pr-4 text-sm focus:border-paw-blue focus:outline-none"/>
        </label>
        {tab === "history" && (<label className="flex flex-col gap-1 text-xs text-gray-500">
            Decision
            <select value={status} onChange={(event) => reset(setStatus)(event.target.value)} className={control}>
              <option value="All">All</option>
              <option>Approved</option>
              <option>Rejected</option>
            </select>
          </label>)}
        <label className="flex flex-col gap-1 text-xs text-gray-500">
          Veterinarian
          <select value={vet} onChange={(event) => reset(setVet)(event.target.value)} className={control}>
            <option value="All">All vets</option>
            {vets.map((name) => <option key={name} value={name}>Dr. {name}</option>)}
          </select>
        </label>
      </div>

      <div className="paw-list-card bg-white rounded-xl shadow-sm">
        <div className="overflow-x-auto">
          <table className="w-full min-w-[860px] text-sm">
            <thead>
              <tr className="border-b border-gray-100">
                {["Pet / Record", "Field", "Requested by", "Reason", "Status", "Actions"].map((h) => <th key={h} className="px-5 py-4 text-left font-bold text-[#1a0a3c]">{h}</th>)}
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {rows.length === 0 && (<tr><td colSpan={6} className="px-5 py-12 text-center text-gray-400">
                  {tab === "pending" ? (pendingCount === 0 ? "No corrections are waiting for you." : "No pending requests match your search.") : "No reviewed requests match these filters."}
                </td></tr>)}
              {rows.map((a) => (<tr key={a.id} className="hover:bg-gray-50 transition-colors">
                  <td className="px-5 py-4">
                    <div className="flex items-center gap-3">
                      <PetAvatar name={a.pet} photo={a.photo} size="sm"/>
                      <div className="min-w-0">
                        <p className="font-bold text-[#1a0a3c]">{a.pet}</p>
                        <p className="text-xs text-gray-500">{a.recordNumber} · {formatVisit(a.visitAt)}</p>
                      </div>
                    </div>
                  </td>
                  <td className="px-5 py-4 font-semibold text-[#1a0a3c]">{a.fieldLabel}</td>
                  <td className="px-5 py-4">
                    <p className="font-semibold text-[#1a0a3c]">Dr. {a.requestedBy ?? "—"}</p>
                    <p className="text-xs text-gray-500">{formatStamp(a.requestedAt)}</p>
                  </td>
                  <td className="max-w-xs px-5 py-4 text-gray-600"><p className="line-clamp-2">{a.reason}</p></td>
                  <td className="px-5 py-4">
                    <AmendmentStatusBadge status={a.status}/>
                    {a.reviewedBy && <p className="mt-1 text-xs text-gray-500">by {a.reviewedBy}</p>}
                  </td>
                  <td className="px-5 py-4">
                    <button type="button" onClick={() => setOpenId(a.id)} className={`rounded-lg px-3 py-1.5 text-xs font-bold ${a.status === "Pending" ? "bg-paw-blue text-white hover:bg-paw-blue-dark" : "border border-paw-blue text-paw-blue hover:bg-paw-blue-soft"}`}>
                      {a.status === "Pending" ? "Review" : "View"}
                    </button>
                  </td>
                </tr>))}
            </tbody>
          </table>
        </div>
        <TablePagination page={currentPage} pageCount={pageCount} pageSize={PAGE_SIZE} total={filtered.length} onPageChange={setPage} label="requests"/>
      </div>

      {open && <ReviewDialog key={open.id} amendment={open} onClose={() => setOpenId(null)}/>}
    </div>);
}
