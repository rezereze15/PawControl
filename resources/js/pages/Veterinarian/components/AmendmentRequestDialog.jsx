import { useEffect, useMemo } from "react";
import { useForm } from "@inertiajs/react";
import { AMENDMENT_FIELDS, AmendmentDiff } from "../../shared/dashboard/amendments";
import { RECORD_FILES_RELOAD } from "../../shared/dashboard/recordStatus";

const input = "w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:border-[#3b0f8c] focus:outline-none focus:ring-1 focus:ring-[#3b0f8c]";
const MIN_REASON = 10;

/** A request changes only the record's amendment history (and the flash message). */
const AMENDMENT_RELOAD = RECORD_FILES_RELOAD;

/**
 * The vet who completed a record asks to correct one clinical text field. Nothing changes
 * on the record until the clinic owner approves; the old text is kept either way.
 */
export default function AmendmentRequestDialog({ patient, record, onClose }) {
    // A field with a request already waiting can't get a second one.
    const pendingFields = useMemo(() => new Set((record.amendments ?? []).filter((a) => a.status === "Pending").map((a) => a.field)), [record.amendments]);
    const available = AMENDMENT_FIELDS.filter((f) => !pendingFields.has(f.key));
    const first = available[0];
    const form = useForm({ field: first?.key ?? "", new_value: first ? record[first.recordKey] ?? "" : "", reason: "" });

    const field = AMENDMENT_FIELDS.find((f) => f.key === form.data.field);
    const current = field ? record[field.recordKey] ?? "" : "";
    const unchanged = form.data.new_value.trim() === current.trim();
    const reasonShort = form.data.reason.trim().length < MIN_REASON;
    const emptyDiagnosis = form.data.field === "diagnosis" && !form.data.new_value.trim();

    useEffect(() => {
        // Capture on document so the record popup underneath (listening on window) stays open.
        const onKeyDown = (event) => {
            if (event.key !== "Escape") return;
            event.stopPropagation();
            if (!form.processing) onClose();
        };
        document.addEventListener("keydown", onKeyDown, true);
        return () => document.removeEventListener("keydown", onKeyDown, true);
    }, [form.processing, onClose]);

    function chooseField(key) {
        const next = AMENDMENT_FIELDS.find((f) => f.key === key);
        form.setData((data) => ({ ...data, field: key, new_value: next ? record[next.recordKey] ?? "" : "" }));
        form.clearErrors();
    }

    function submit(event) {
        event.preventDefault();
        if (unchanged || reasonShort || emptyDiagnosis || form.processing) return;
        form.post(`/medical-records/${record.id}/amendments`, {
            preserveScroll: true,
            preserveState: true,
            only: AMENDMENT_RELOAD,
            onSuccess: onClose,
        });
    }

    return (<div className="paw-modal-backdrop" style={{ zIndex: 60 }} onMouseDown={(event) => {
            if (event.target === event.currentTarget && !form.processing) onClose();
        }}>
      <form onSubmit={submit} role="dialog" aria-modal="true" aria-labelledby="amendment-title" className="paw-pet-modal" style={{ width: "min(100%, 760px)" }}>
        <header className="paw-pet-modal-header">
          <div className="min-w-0">
            <h2 id="amendment-title" className="text-xl font-extrabold text-[#1a0a3c]">Request Amendment</h2>
            <p className="truncate text-xs text-gray-500">{patient.name} · {record.recordNumber} · {record.type}</p>
          </div>
          <button type="button" onClick={onClose} disabled={form.processing} aria-label="Close" className="rounded-xl p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" strokeLinecap="round"/></svg>
          </button>
        </header>

        <div className="paw-pet-modal-body flex flex-col gap-4">
          <p className="flex items-start gap-2 rounded-lg border border-violet-100 bg-violet-50 px-3 py-2.5 text-xs text-[#3b0f8c]">
            <svg className="mt-0.5 h-4 w-4 flex-shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4" strokeLinecap="round"/></svg>
            This record is locked. Your correction goes to the clinic owner for approval, and the original text stays on file. Services, supplies and the bill can&apos;t be changed here.
          </p>

          {available.length === 0 ? (<p className="rounded-lg bg-amber-50 px-3 py-3 text-sm text-amber-800">Every field already has a correction waiting for the clinic owner.</p>) : (<>
              <div>
                <label htmlFor="amendment-field" className="mb-1 block text-xs font-bold text-[#1a0a3c]">Field to correct</label>
                <select id="amendment-field" value={form.data.field} onChange={(event) => chooseField(event.target.value)} className={input}>
                  {AMENDMENT_FIELDS.map((f) => <option key={f.key} value={f.key} disabled={pendingFields.has(f.key)}>{f.label}{pendingFields.has(f.key) ? " (request pending)" : ""}</option>)}
                </select>
                {form.errors.field && <p className="mt-1 text-xs text-red-600" role="alert">{form.errors.field}</p>}
              </div>

              <div>
                <label htmlFor="amendment-text" className="mb-1 block text-xs font-bold text-[#1a0a3c]">Corrected text</label>
                <textarea id="amendment-text" rows={5} maxLength={5000} value={form.data.new_value} onChange={(event) => { form.setData("new_value", event.target.value); form.clearErrors("new_value"); }} className={input}/>
                {form.errors.new_value && <p className="mt-1 text-xs text-red-600" role="alert">{form.errors.new_value}</p>}
                {!form.errors.new_value && emptyDiagnosis && <p className="mt-1 text-xs text-red-600">The diagnosis can be corrected, but not left empty.</p>}
              </div>

              {!unchanged && <AmendmentDiff oldValue={current} newValue={form.data.new_value}/>}

              <div>
                <label htmlFor="amendment-reason" className="mb-1 block text-xs font-bold text-[#1a0a3c]">Reason for the correction <span className="text-red-500">*</span></label>
                <textarea id="amendment-reason" rows={3} maxLength={1000} value={form.data.reason} onChange={(event) => { form.setData("reason", event.target.value); form.clearErrors("reason"); }} placeholder="e.g. Wrong dosage: entered 50 mg, should be 5 mg." className={input}/>
                {form.errors.reason
                ? <p className="mt-1 text-xs text-red-600" role="alert">{form.errors.reason}</p>
                : <p className="mt-1 text-[11px] text-gray-400">At least {MIN_REASON} characters. The clinic owner sees this.</p>}
              </div>
            </>)}

          {form.errors.amendment && <p className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{form.errors.amendment}</p>}
        </div>

        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={onClose} disabled={form.processing} className="mr-auto rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Cancel</button>
          <button type="submit" disabled={available.length === 0 || unchanged || reasonShort || emptyDiagnosis || form.processing} className="rounded-lg bg-paw-blue px-6 py-2 text-sm font-bold text-white hover:bg-paw-blue-dark disabled:opacity-60">
            {form.processing ? "Sending…" : "Send for approval"}
          </button>
        </footer>
      </form>
    </div>);
}
