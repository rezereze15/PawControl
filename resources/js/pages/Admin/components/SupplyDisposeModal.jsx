import { useForm } from "@inertiajs/react";
import { unitLabel } from "../../shared/dashboard/units";
import { Field, ModalBackdrop, inputClass as input, useCloseOnEscape } from "./supplyFormParts";

/** Confirm throwing out what's left of an expired batch. It's saved in the stock history. */
export default function SupplyDisposeModal({ supply, batch, onClose }) {
    const form = useForm({ note: "" });
    const left = batch.quantityLeft;
    const what = `${left.toLocaleString()} ${unitLabel(supply.unitOfMeasure, left)}`;

    useCloseOnEscape(onClose, form.processing);

    function confirm(event) {
        event.preventDefault();
        form.post(`/admin/supplies/${supply.id}/batches/${batch.id}/dispose`, { preserveScroll: true, onSuccess: onClose });
    }

    return (<ModalBackdrop onClose={onClose} busy={form.processing}>
      <form onSubmit={confirm} role="alertdialog" aria-modal="true" aria-labelledby="dispose-title" aria-describedby="dispose-desc" className="paw-pet-modal" style={{ width: "min(100%, 460px)" }}>
        <div className="paw-pet-modal-body flex flex-col gap-4">
          <div>
            <h2 id="dispose-title" className="text-lg font-extrabold text-[#1a0a3c]">Dispose of {batch.label}?</h2>
            <p id="dispose-desc" className="mt-2 text-sm leading-6 text-gray-600">
              {what} of {supply.name} expired on {batch.expiresOnLabel}. They're already not counted in stock.
              Disposing of them empties this batch for good and is saved in the stock history.
            </p>
          </div>
          <Field id="dispose-note" label="Note" error={form.errors.note} hint="Optional, e.g. “Put in the medical waste bin.”">
            <textarea id="dispose-note" rows={2} className={input} value={form.data.note} onChange={(e) => form.setData("note", e.target.value)} maxLength={255}/>
          </Field>
        </div>
        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={onClose} disabled={form.processing} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Back</button>
          <button type="submit" disabled={form.processing} className="rounded-lg bg-red-600 px-5 py-2 text-sm font-bold text-white hover:bg-red-700 disabled:opacity-60">
            {form.processing ? "Disposing…" : `Dispose of ${what}`}
          </button>
        </footer>
      </form>
    </ModalBackdrop>);
}
