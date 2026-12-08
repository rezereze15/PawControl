import { useEffect, useState } from "react";
import { unitLabel } from "../../shared/dashboard/units";
import { ModalBackdrop, ModalHeader, expiryDistance, useCloseOnEscape } from "./supplyFormParts";

const STATUS_BADGES = {
    usable: "border-emerald-300 bg-emerald-50 text-emerald-800",
    expiring: "border-amber-300 bg-amber-50 text-amber-800",
    expired: "border-red-300 bg-red-50 text-red-700",
    used_up: "border-gray-300 bg-gray-100 text-gray-600",
    disposed: "border-gray-300 bg-gray-100 text-gray-600",
};

const actionButton = "rounded-md border px-2.5 py-1 text-xs font-semibold transition focus:outline-none focus:ring-2 focus:ring-violet-300";

/**
 * A supply's batches (next to be used first) and its stock history, read from
 * GET /admin/supplies/{id}/batches each time the window opens.
 */
export default function SupplyBatchesModal({ supplyId, onClose, onAddBatch, onEditBatch, onAdjust, onDispose }) {
    const [data, setData] = useState(null);
    const [status, setStatus] = useState("loading"); // loading | done | error
    const [attempt, setAttempt] = useState(0);
    const [showFinished, setShowFinished] = useState(false);

    useCloseOnEscape(onClose, false);

    useEffect(() => {
        const controller = new AbortController();
        fetch(`/admin/supplies/${supplyId}/batches`, {
            headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin",
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) throw new Error(String(response.status));
                return response.json();
            })
            .then((body) => {
                setData(body);
                setStatus("done");
            })
            .catch(() => {
                if (!controller.signal.aborted) setStatus("error");
            });
        return () => controller.abort();
    }, [supplyId, attempt]);

    const retry = () => {
        setStatus("loading");
        setAttempt((n) => n + 1);
    };

    const supply = data?.supply;
    const batches = data?.batches ?? [];
    // Used-up and disposed batches are kept for the history but hidden at first.
    const finished = batches.filter((b) => b.status === "used_up" || b.status === "disposed");
    const shown = showFinished ? batches : batches.filter((b) => !finished.includes(b));
    const next = batches.find((b) => b.isNext);
    const units = (n) => (supply ? unitLabel(supply.unitOfMeasure, n) : "");

    return (<ModalBackdrop onClose={onClose} busy={false}>
      <section role="dialog" aria-modal="true" aria-labelledby="batches-title" className="paw-pet-modal" style={{ width: "min(100%, 1000px)" }}>
        <ModalHeader id="batches-title" title={supply ? `${supply.name}: batches` : "Batches"} subtitle={supply ? `${supply.category} · counted in ${unitLabel(supply.unitOfMeasure, 2)} · reorder at ${supply.reorderLevel}${supply.isActive ? "" : " · inactive"}` : null} onClose={onClose} busy={false}>
          {supply && (<button type="button" onClick={() => onAddBatch(supply.id)} className="whitespace-nowrap rounded-lg bg-[#1a0a3c] px-4 py-2 text-xs font-bold text-white hover:bg-[#2d0a6e]">
              + Add batch
            </button>)}
        </ModalHeader>

        <div className="paw-pet-modal-body flex flex-col gap-5" aria-live="polite">
          {status === "loading" && <p className="py-10 text-center text-sm text-gray-500" role="status">Loading batches…</p>}
          {status === "error" && (<div className="flex flex-col items-center gap-3 py-10 text-center" role="alert">
              <p className="text-sm text-red-700">Couldn't load the batches. Check your connection and try again.</p>
              <button type="button" onClick={retry} className="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Try again</button>
            </div>)}

          {status === "done" && supply && (<>
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <SummaryCard label="Usable stock" tone="violet" value={`${supply.stockQuantity.toLocaleString()} ${units(supply.stockQuantity)}`} note={supply.stockQuantity <= supply.reorderLevel ? `Low stock: reorder at ${supply.reorderLevel}` : "What vets can use right now"}/>
                <SummaryCard label="Expired, not counted" tone={supply.expiredQuantity > 0 ? "red" : "gray"} value={`${supply.expiredQuantity.toLocaleString()} ${units(supply.expiredQuantity)}`} note={supply.expiredQuantity > 0 ? "Dispose of these below" : "Nothing expired"}/>
                <SummaryCard label="Next to use" tone="gray" value={next ? next.label : "None"} note={next ? (next.expiresOnLabel ? `Expires ${next.expiresOnLabel} (${expiryDistance(next.daysUntilExpiry)})` : "No expiration date") : "No usable batch: add one"}/>
              </div>
              <p className="-mt-2 text-xs text-gray-500">
                When a vet uses this supply, it's taken from the batch that expires first. Batches without an expiration date are used last.
              </p>

              <div>
                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                  <h3 className="text-sm font-extrabold text-[#1a0a3c]">Batches</h3>
                  {finished.length > 0 && (<label className="flex items-center gap-2 text-xs text-gray-600">
                      <input type="checkbox" checked={showFinished} onChange={(e) => setShowFinished(e.target.checked)} className="h-4 w-4 rounded border-gray-300 text-[#3b0f8c] focus:ring-[#3b0f8c]"/>
                      Show used-up and disposed batches ({finished.length})
                    </label>)}
                </div>
                {shown.length === 0 ? (<p className="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">
                    {batches.length === 0 ? "No batches yet. Use + Add batch when a delivery arrives." : "Every batch is used up or disposed of. Tick the box above to see them."}
                  </p>) : (<div className="overflow-x-auto rounded-xl border border-gray-200">
                    <table className="w-full min-w-[760px] text-left text-sm">
                      <thead className="bg-gray-50 text-[11px] font-bold uppercase tracking-wide text-gray-500">
                        <tr>
                          <th scope="col" className="px-3 py-2">Batch</th>
                          <th scope="col" className="px-3 py-2">Received</th>
                          <th scope="col" className="px-3 py-2">Expires</th>
                          <th scope="col" className="px-3 py-2 text-right">Left</th>
                          <th scope="col" className="px-3 py-2">Status</th>
                          <th scope="col" className="px-3 py-2 text-right">Actions</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-gray-100">
                        {shown.map((batch) => (<BatchRow key={batch.id} batch={batch} units={units} onEdit={() => onEditBatch(batch)} onAdjust={() => onAdjust(batch)} onDispose={() => onDispose(batch)}/>))}
                      </tbody>
                    </table>
                  </div>)}
              </div>

              <History lines={data.history ?? []} limit={data.historyLimit} units={units}/>
            </>)}
        </div>

        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={onClose} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Close</button>
        </footer>
      </section>
    </ModalBackdrop>);
}

function SummaryCard({ label, value, note, tone }) {
    const tones = {
        violet: "border-violet-200 bg-violet-50",
        red: "border-red-200 bg-red-50",
        gray: "border-gray-200 bg-white",
    };
    return (<div className={`rounded-xl border px-4 py-3 ${tones[tone]}`}>
      <p className="text-[11px] font-bold uppercase tracking-wide text-gray-500">{label}</p>
      <p className="mt-1 truncate text-lg font-extrabold text-[#1a0a3c]" title={value}>{value}</p>
      <p className={`text-xs ${tone === "red" ? "font-semibold text-red-700" : "text-gray-500"}`}>{note}</p>
    </div>);
}

function statusBadge(batch) {
    if (batch.status === "disposed") return { tone: "disposed", text: batch.disposedOnLabel ? `Disposed ${batch.disposedOnLabel}` : "Disposed" };
    if (batch.status === "used_up") return { tone: "used_up", text: "Used up" };
    if (batch.status === "expired") return { tone: "expired", text: "Expired: not counted" };
    if (batch.isExpiringSoon) return { tone: "expiring", text: batch.isNext ? "Next to use · expiring soon" : "Expiring soon" };
    return { tone: "usable", text: batch.isNext ? "Next to use" : "Usable" };
}

function BatchRow({ batch, units, onEdit, onAdjust, onDispose }) {
    const badge = statusBadge(batch);
    const done = batch.status === "disposed";
    const faded = batch.status === "used_up" || done;

    return (<tr className={faded ? "text-gray-500" : "text-gray-800"}>
      <td className="px-3 py-2.5 align-top">
        <p className="font-semibold text-[#1a0a3c]">{batch.label}</p>
        {batch.isOpeningStock && <p className="text-[11px] text-gray-500">The count from before batches were added</p>}
        {batch.notes && <p className="max-w-[220px] truncate text-[11px] text-gray-500" title={batch.notes}>{batch.notes}</p>}
      </td>
      <td className="whitespace-nowrap px-3 py-2.5 align-top">{batch.receivedOnLabel}</td>
      <td className="whitespace-nowrap px-3 py-2.5 align-top">
        {batch.expiresOnLabel ?? <span className="text-gray-400">No date</span>}
        {batch.expiresOnLabel && !faded && (<p className={`text-[11px] ${batch.status === "expired" ? "text-red-700" : batch.isExpiringSoon ? "text-amber-700" : "text-gray-500"}`}>
            {expiryDistance(batch.daysUntilExpiry)}
          </p>)}
      </td>
      <td className="whitespace-nowrap px-3 py-2.5 text-right align-top">
        <span className="font-semibold">{batch.quantityLeft.toLocaleString()}</span>
        <span className="text-gray-500"> / {batch.quantityReceived.toLocaleString()} {units(batch.quantityReceived)}</span>
      </td>
      <td className="px-3 py-2.5 align-top">
        <span className={`inline-block whitespace-nowrap rounded-full border px-2 py-0.5 text-[11px] font-semibold ${STATUS_BADGES[badge.tone]}`}>{badge.text}</span>
      </td>
      <td className="px-3 py-2.5 align-top">
        {!done && (<div className="flex flex-wrap justify-end gap-1.5">
            {batch.status === "expired" && (<button type="button" onClick={onDispose} className={`${actionButton} border-red-300 bg-red-600 text-white hover:bg-red-700`} aria-label={`Dispose of ${batch.label}`}>Dispose</button>)}
            <button type="button" onClick={onAdjust} className={`${actionButton} border-gray-300 text-gray-700 hover:bg-gray-50`} aria-label={`Adjust ${batch.label}`}>Adjust</button>
            <button type="button" onClick={onEdit} className={`${actionButton} border-gray-300 text-gray-700 hover:bg-gray-50`} aria-label={`Edit details of ${batch.label}`}>Edit details</button>
          </div>)}
      </td>
    </tr>);
}

function History({ lines, limit, units }) {
    // The server sends at most `limit` saved lines; "Batch expired" lines are worked out on top of those.
    const savedLines = lines.filter((line) => line.type !== "expired").length;
    return (<div>
      <h3 className="mb-2 text-sm font-extrabold text-[#1a0a3c]">Stock history</h3>
      {lines.length === 0 ? (<p className="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm text-gray-500">No changes yet.</p>) : (<div className="max-h-[320px] overflow-auto rounded-xl border border-gray-200">
          <table className="w-full min-w-[760px] text-left text-sm">
            <thead className="sticky top-0 bg-gray-50 text-[11px] font-bold uppercase tracking-wide text-gray-500">
              <tr>
                <th scope="col" className="px-3 py-2">Date</th>
                <th scope="col" className="px-3 py-2">Batch</th>
                <th scope="col" className="px-3 py-2">What happened</th>
                <th scope="col" className="px-3 py-2 text-right">Change</th>
                <th scope="col" className="px-3 py-2">By</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {lines.map((line) => (<tr key={line.id} className="text-gray-800">
                  <td className="whitespace-nowrap px-3 py-2 align-top text-gray-600">{line.date}</td>
                  <td className="whitespace-nowrap px-3 py-2 align-top">{line.batch}</td>
                  <td className="px-3 py-2 align-top">{line.what}</td>
                  <td className="whitespace-nowrap px-3 py-2 text-right align-top font-semibold">
                    <Change value={line.change} units={units}/>
                  </td>
                  <td className="whitespace-nowrap px-3 py-2 align-top text-gray-600">{line.by}</td>
                </tr>))}
            </tbody>
          </table>
        </div>)}
      {limit && savedLines >= limit &&<p className="mt-1.5 text-[11px] text-gray-500">Showing the latest {limit} changes.</p>}
    </div>);
}

function Change({ value, units }) {
    if (!value) return <span className="text-gray-400">—</span>;
    const amount = Math.abs(value);
    return value > 0
        ? <span className="text-emerald-700">+{amount.toLocaleString()} {units(amount)}</span>
        : <span className="text-red-700">−{amount.toLocaleString()} {units(amount)}</span>;
}
