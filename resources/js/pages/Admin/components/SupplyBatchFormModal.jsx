import { useForm } from "@inertiajs/react";
import { unitLabel } from "../../shared/dashboard/units";
import { Field, MAX_COUNT, ModalBackdrop, ModalHeader, inputClass as input, isWholeNumber, needsExpiry, useCloseOnEscape } from "./supplyFormParts";

/**
 * Add a batch (a delivery) of a supply that already exists, or (batch given) edit a batch's
 * lot number, dates and notes. Amounts are never edited here.
 *  - supplyId: the supply chosen at the start (from a row's ⋮ menu); null lets the admin pick.
 */
export default function SupplyBatchFormModal({ supplies = [], supplyId = null, batch = null, options = {}, onClose }) {
    const editing = Boolean(batch);
    const form = useForm({
        supply_id: supplyId ? String(supplyId) : "",
        quantity: "",
        expires_on: batch?.expiresOn ?? "",
        lot_number: batch?.lotNumber ?? "",
        received_on: batch?.receivedOn ?? options.today ?? "",
        notes: batch?.notes ?? "",
    });
    const supply = supplies.find((s) => String(s.id) === form.data.supply_id) ?? null;
    // An opening stock batch's date was never known, so it may stay empty.
    const expiryRequired = supply ? needsExpiry(supply.category, options) && !(editing && batch.isOpeningStock) : false;
    const quantity = isWholeNumber(form.data.quantity) ? Number(form.data.quantity) : 0;
    const after = supply ? supply.stockQuantity + quantity : 0;

    useCloseOnEscape(onClose, form.processing);

    function validate() {
        const errors = {};
        if (!supply) errors.supply_id = "Choose the supply that was delivered.";
        if (!editing) {
            if (!isWholeNumber(form.data.quantity) || quantity < 1) errors.quantity = "Enter a whole number, 1 or more.";
            else if (quantity > MAX_COUNT) errors.quantity = "That number is too high.";
        }
        if (!form.data.received_on) errors.received_on = "The date received is required.";
        else if (options.today && form.data.received_on > options.today) errors.received_on = "The date received can't be in the future.";
        if (!form.data.expires_on && expiryRequired) errors.expires_on = `An expiration date is required for ${supply.category} supplies.`;
        else if (form.data.expires_on && !editing && options.today && form.data.expires_on < options.today) errors.expires_on = "This date has already passed.";
        else if (form.data.expires_on && form.data.received_on && form.data.expires_on < form.data.received_on) errors.expires_on = "The expiration date can't be before the date received.";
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
        const requestOptions = { preserveScroll: true, onSuccess: onClose };
        if (editing) form.put(`/admin/supplies/${supply.id}/batches/${batch.id}`, requestOptions);
        else form.post(`/admin/supplies/${supply.id}/batches`, requestOptions);
    }

    const set = (field) => (event) => form.setData(field, event.target.value);
    const units = supply ? unitLabel(supply.unitOfMeasure, 2) : "";

    return (<ModalBackdrop onClose={onClose} busy={form.processing}>
      <form onSubmit={submit} role="dialog" aria-modal="true" aria-labelledby="batch-form-title" className="paw-pet-modal" style={{ width: "min(100%, 580px)" }} noValidate>
        <ModalHeader id="batch-form-title" title={editing ? `Edit ${batch.label}` : "Add Batch"} subtitle={editing ? `${supply?.name ?? ""} · amounts change only through usage, Adjust and Dispose.` : "Record a new delivery of a supply that already exists."} onClose={onClose} busy={form.processing}/>

        <div className="paw-pet-modal-body flex flex-col gap-4">
          {!editing && (<Field id="batch-supply" label="Supply" required error={form.errors.supply_id}>
              <select id="batch-supply" className={input} value={form.data.supply_id} onChange={set("supply_id")} required>
                <option value="" disabled>Choose a supply</option>
                {/* Same order as the table: active supplies first (A-Z), then inactive ones. */}
                {supplies.map((s) => <option key={s.id} value={s.id}>{s.name} ({s.category} · {unitLabel(s.unitOfMeasure, 2)}){s.isActive ? "" : " — inactive"}</option>)}
              </select>
              {supply && (<p className="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-gray-600">
                  <span>Current stock: <strong>{supply.stockQuantity.toLocaleString()} {unitLabel(supply.unitOfMeasure, supply.stockQuantity)}</strong> · reorder at {supply.reorderLevel}</span>
                  {supply.isLowStock && <span className="rounded-full border border-orange-300 bg-orange-100 px-2 py-0.5 text-[11px] font-semibold text-orange-800">Low stock</span>}
                </p>)}
            </Field>)}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {!editing && (<Field id="batch-qty" label={`Quantity received${units ? ` (${units})` : ""}`} required error={form.errors.quantity} hint="Whole number, 1 or more.">
                <input id="batch-qty" type="number" inputMode="numeric" min="1" step="1" className={input} value={form.data.quantity} onChange={set("quantity")} required/>
              </Field>)}
            <Field id="batch-exp" label="Expiration date" required={expiryRequired} error={form.errors.expires_on} hint={supply ? (expiryRequired ? `Required for ${supply.category} supplies.` : "Optional. Leave empty if it doesn't expire.") : null}>
              <input id="batch-exp" type="date" min={editing ? undefined : options.today} className={input} value={form.data.expires_on} onChange={set("expires_on")}/>
            </Field>
            <Field id="batch-lot" label="Lot / batch number" error={form.errors.lot_number} hint="Optional. Copy it from the supplier's label.">
              <input id="batch-lot" className={input} value={form.data.lot_number} onChange={set("lot_number")} maxLength={50} autoComplete="off"/>
            </Field>
            <Field id="batch-received" label="Date received" required error={form.errors.received_on} hint={editing ? null : "Today by default. Can't be a future date."}>
              <input id="batch-received" type="date" max={options.today} className={input} value={form.data.received_on} onChange={set("received_on")} required/>
            </Field>
          </div>
          <Field id="batch-notes" label="Notes" error={form.errors.notes} hint="Optional, e.g. the supplier's invoice number.">
            <textarea id="batch-notes" rows={2} className={input} value={form.data.notes} onChange={set("notes")} maxLength={255}/>
          </Field>

          {!editing && supply && (<div className="rounded-xl border border-violet-200 bg-violet-50 px-4 py-3">
              <p className="text-[11px] font-bold uppercase tracking-wide text-violet-800">After saving</p>
              <p className="mt-1 text-base font-bold text-[#1a0a3c]">
                {supply.name}: {supply.stockQuantity.toLocaleString()} → {after.toLocaleString()} {unitLabel(supply.unitOfMeasure, after)}
              </p>
              <p className="text-xs text-gray-600">
                {after <= supply.reorderLevel ? `Still low stock (reorder at ${supply.reorderLevel}).` : supply.isLowStock ? `No longer low stock (reorder at ${supply.reorderLevel}).` : `Above the reorder level of ${supply.reorderLevel}.`}
              </p>
            </div>)}
        </div>

        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={onClose} disabled={form.processing} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Cancel</button>
          <button type="submit" disabled={form.processing} className="rounded-lg bg-[#3b0f8c] px-6 py-2 text-sm font-bold text-white hover:bg-[#2d0a6e] disabled:opacity-60">
            {form.processing ? "Saving…" : editing ? "Save Changes" : "Add Batch"}
          </button>
        </footer>
      </form>
    </ModalBackdrop>);
}
