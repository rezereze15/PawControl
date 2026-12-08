import { useForm } from "@inertiajs/react";
import { unitLabel } from "../../shared/dashboard/units";
import { Field, MAX_COUNT, ModalBackdrop, ModalHeader, inputClass as input, isWholeNumber, useCloseOnEscape } from "./supplyFormParts";

const COUNT_CORRECTION = "count_correction";

/**
 * Correct one batch by hand, with a reason and a note for the stock history.
 *  - Count correction: type what is on the shelf now (it can go up or down).
 *  - Any other reason: type how many to take out.
 */
export default function SupplyAdjustModal({ supply, batch, options = {}, onClose }) {
    // No reason is picked at first, so a wrong one isn't saved by accident.
    const form = useForm({ reason: "", quantity: "", note: "" });
    const left = batch.quantityLeft;
    const counting = form.data.reason === COUNT_CORRECTION;
    const typed = isWholeNumber(form.data.quantity) ? Number(form.data.quantity) : null;
    const after = typed === null || !form.data.reason ? null : counting ? typed : left - typed;
    const units = (n) => unitLabel(supply.unitOfMeasure, n);

    useCloseOnEscape(onClose, form.processing);

    function validate() {
        const errors = {};
        if (!form.data.reason) errors.reason = "Choose why you're adjusting this batch.";
        if (typed === null) errors.quantity = "Enter a whole number.";
        else if (typed > MAX_COUNT) errors.quantity = "That number is too high.";
        else if (counting && typed === left) errors.quantity = "That's already the count for this batch.";
        else if (form.data.reason && !counting && typed < 1) errors.quantity = "Enter at least 1.";
        else if (form.data.reason && !counting && typed > left) errors.quantity = `Only ${left} left in this batch.`;
        if (!form.data.note.trim()) errors.note = "Write what happened, for the stock history.";
        return errors;
    }

    function submit(event) {
        event.preventDefault();
        const errors = validate();
        form.clearErrors();
        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return;
        }
        form.post(`/admin/supplies/${supply.id}/batches/${batch.id}/adjust`, { preserveScroll: true, onSuccess: onClose });
    }

    return (<ModalBackdrop onClose={onClose} busy={form.processing}>
      <form onSubmit={submit} role="dialog" aria-modal="true" aria-labelledby="adjust-title" className="paw-pet-modal" style={{ width: "min(100%, 520px)" }} noValidate>
        <ModalHeader id="adjust-title" title={`Adjust ${batch.label}`} subtitle={`${supply.name} · ${left.toLocaleString()} ${units(left)} left in this batch`} onClose={onClose} busy={form.processing}/>

        <div className="paw-pet-modal-body flex flex-col gap-4">
          <fieldset>
            <legend className="mb-1.5 block text-xs font-bold text-[#1a0a3c]">Reason <span className="text-red-500">*</span></legend>
            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
              {(options.adjustReasons ?? []).map((reason) => (<label key={reason.value} className={`flex cursor-pointer items-center gap-2 rounded-lg border-2 px-3 py-2 text-sm transition ${form.data.reason === reason.value ? "border-[#3b0f8c] bg-violet-50 font-semibold text-[#1a0a3c]" : "border-gray-200 text-gray-700 hover:border-gray-300"}`}>
                  <input type="radio" name="reason" value={reason.value} checked={form.data.reason === reason.value} onChange={(e) => form.setData("reason", e.target.value)} className="h-4 w-4 border-gray-300 text-[#3b0f8c] focus:ring-[#3b0f8c]"/>
                  {reason.label}
                </label>))}
            </div>
            {form.errors.reason && <p className="mt-1 text-xs text-red-600" role="alert">{form.errors.reason}</p>}
          </fieldset>

          <Field id="adjust-qty" label={counting ? `Count on the shelf now (${units(2)})` : `How many to take out (${units(2)})`} required error={form.errors.quantity} hint={counting ? `The batch will be set to this number. It's ${left} now.` : `Up to ${left}.`}>
            <input id="adjust-qty" type="number" inputMode="numeric" min={counting ? 0 : 1} max={counting ? undefined : left} step="1" className={input} value={form.data.quantity} onChange={(e) => form.setData("quantity", e.target.value)} required/>
          </Field>

          <Field id="adjust-note" label="Note" required error={form.errors.note} hint="Say what happened, e.g. “Dropped 2 vials while restocking.”">
            <textarea id="adjust-note" rows={2} className={input} value={form.data.note} onChange={(e) => form.setData("note", e.target.value)} maxLength={255}/>
          </Field>

          {after !== null && after >= 0 && after !== left && (<div className="rounded-xl border border-violet-200 bg-violet-50 px-4 py-3">
              <p className="text-[11px] font-bold uppercase tracking-wide text-violet-800">After saving</p>
              <p className="mt-1 text-base font-bold text-[#1a0a3c]">
                {batch.label}: {left.toLocaleString()} → {after.toLocaleString()} {units(after)}
              </p>
              <p className="text-xs text-gray-600">Saved in the stock history with your name and note.</p>
            </div>)}
        </div>

        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={onClose} disabled={form.processing} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Back</button>
          <button type="submit" disabled={form.processing} className="rounded-lg bg-[#3b0f8c] px-6 py-2 text-sm font-bold text-white hover:bg-[#2d0a6e] disabled:opacity-60">
            {form.processing ? "Saving…" : "Save Adjustment"}
          </button>
        </footer>
      </form>
    </ModalBackdrop>);
}
