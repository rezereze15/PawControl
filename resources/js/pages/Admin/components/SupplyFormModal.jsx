import { useForm } from "@inertiajs/react";
import { unitLabel } from "../../shared/dashboard/units";
import { Field, MAX_COUNT, ModalBackdrop, ModalHeader, inputClass as input, isWholeNumber, needsExpiry, useCloseOnEscape } from "./supplyFormParts";

// Instant checks in the browser, so the admin sees mistakes before anything is sent.
// The server (ManagedSupplyRequest) still checks everything, because the browser can be bypassed.
function validate(data, otherNames, editing, options) {
    const errors = {};
    const name = data.name.trim();
    const price = String(data.unit_price).trim();

    if (!name) errors.name = "The supply name is required.";
    else if (otherNames.includes(name.toLowerCase())) errors.name = "A supply with this name already exists.";

    if (!data.category) errors.category = "Please choose a category.";
    if (!data.unit_of_measure) errors.unit_of_measure = "Please choose a unit.";

    // A count: whole numbers only (no "2.5 boxes").
    const reorder = String(data.reorder_level).trim();
    if (!reorder) errors.reorder_level = "The reorder level is required.";
    else if (!isWholeNumber(reorder)) errors.reorder_level = "Enter a whole number (0 or more).";
    else if (Number(reorder) > MAX_COUNT) errors.reorder_level = "That number is too high.";

    if (!price) errors.unit_price = "The unit price is required.";
    else if (!/^\d+(\.\d{1,2})?$/.test(price)) errors.unit_price = "Enter a valid amount with up to 2 decimals (e.g. 250 or 250.50).";
    else if (Number(price) > 99999999.99) errors.unit_price = "The price is too high.";

    if (!editing && data.first_batch) {
        const quantity = String(data.batch_quantity).trim();
        if (!isWholeNumber(quantity) || Number(quantity) < 1) errors.batch_quantity = "Enter a whole number, 1 or more.";
        else if (Number(quantity) > MAX_COUNT) errors.batch_quantity = "That number is too high.";
        if (!data.batch_received_on) errors.batch_received_on = "The date received is required.";
        if (!data.batch_expires_on && needsExpiry(data.category, options)) errors.batch_expires_on = `An expiration date is required for ${data.category} supplies.`;
    }

    return errors;
}

/**
 * Add (supply = null) or edit a medical supply. There is no stock field: a new supply's stock
 * is its optional first batch; an existing one's comes from Add batch / View batches.
 */
export default function SupplyFormModal({ supply, supplies = [], options = {}, onClose, onAddBatch, onViewBatches }) {
    const editing = Boolean(supply);
    const form = useForm({
        name: supply?.name ?? "",
        category: supply?.category ?? "",
        unit_of_measure: supply?.unitOfMeasure ?? "",
        description: supply?.description ?? "",
        reorder_level: supply?.reorderLevel ?? 10, // same default as the database
        unit_price: supply?.unitPrice ?? "",
        // Add only: the "First batch" section.
        ...(editing ? {} : {
            first_batch: true,
            batch_quantity: "",
            batch_expires_on: "",
            batch_lot_number: "",
            batch_received_on: options.today ?? "",
        }),
    });
    // Names already used by OTHER supplies (lower-case), for the instant duplicate check.
    const otherNames = supplies.filter((s) => s.id !== supply?.id).map((s) => s.name.toLowerCase());
    // Batches are counted in the unit, so it can't change once there are any.
    const unitLocked = editing && supply.hasBatches;
    const expiryRequired = needsExpiry(form.data.category, options);

    useCloseOnEscape(onClose, form.processing);

    function submit(event) {
        event.preventDefault();
        const errors = validate(form.data, otherNames, editing, options);
        form.clearErrors();
        if (Object.keys(errors).length > 0) {
            form.setError(errors);
            return; // Stop here: nothing is sent to the server.
        }
        const requestOptions = { preserveScroll: true, onSuccess: onClose };
        if (editing) form.put(`/admin/supplies/${supply.id}`, requestOptions);
        else form.post("/admin/supplies", requestOptions);
    }

    const set = (field) => (event) => form.setData(field, event.target.value);
    const unit = form.data.unit_of_measure;

    return (<ModalBackdrop onClose={onClose} busy={form.processing}>
      <form onSubmit={submit} role="dialog" aria-modal="true" aria-labelledby="supply-form-title" className="paw-pet-modal" style={{ width: "min(100%, 580px)" }} noValidate>
        <ModalHeader id="supply-form-title" title={editing ? "Edit Supply" : "Add New Supply"} subtitle={editing ? `Update ${supply.name}'s details. Stock changes through batches.` : "New supplies start as Active. Their stock comes from batches."} onClose={onClose} busy={form.processing}/>

        <div className="paw-pet-modal-body flex flex-col gap-4">
          <Field id="supply-name" label="Supply Name" required error={form.errors.name}>
            <input id="supply-name" className={input} value={form.data.name} onChange={set("name")} maxLength={100} autoComplete="off" required/>
          </Field>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Field id="supply-category" label="Category" required error={form.errors.category}>
              <select id="supply-category" className={input} value={form.data.category} onChange={set("category")} required>
                <option value="" disabled>Choose a category</option>
                {(options.categories ?? []).map((c) => <option key={c} value={c}>{c}</option>)}
              </select>
            </Field>
            <Field id="supply-unit" label="Unit" required error={form.errors.unit_of_measure} hint={unitLocked ? `Locked: this supply's batches are counted in ${supply.unitOfMeasure}.` : null}>
              <select id="supply-unit" className={input} value={form.data.unit_of_measure} onChange={set("unit_of_measure")} disabled={unitLocked} required>
                <option value="" disabled>Choose a unit</option>
                {(options.units ?? []).map((u) => <option key={u} value={u}>{u}</option>)}
              </select>
            </Field>
          </div>
          <Field id="supply-description" label="Description" error={form.errors.description} hint="Optional. Up to 255 characters.">
            <textarea id="supply-description" rows={2} className={input} value={form.data.description} onChange={set("description")} maxLength={255}/>
          </Field>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Field id="supply-reorder" label="Reorder Level" required error={form.errors.reorder_level} hint="Low stock alert at or below this number.">
              <input id="supply-reorder" type="number" inputMode="numeric" min="0" step="1" className={input} value={form.data.reorder_level} onChange={set("reorder_level")} required/>
            </Field>
            <Field id="supply-price" label="Unit Price (₱)" required error={form.errors.unit_price} hint="Selling price used in billing.">
              <input id="supply-price" type="number" inputMode="decimal" min="0" step="0.01" className={input} value={form.data.unit_price} onChange={set("unit_price")} placeholder="0.00" required/>
            </Field>
          </div>

          {editing ? (<div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4">
              <div className="min-w-0">
                <p className="text-xs font-bold text-gray-600">Stock (calculated, can't be edited)</p>
                <p className={`mt-1 text-xl font-extrabold ${supply.isLowStock ? "text-[#c2410c]" : "text-[#1a0a3c]"}`}>
                  {supply.stockQuantity.toLocaleString()} {unitLabel(supply.unitOfMeasure, supply.stockQuantity)}
                </p>
                <p className="text-xs text-gray-600">
                  From {supply.usableBatches === 1 ? "1 usable batch" : `${supply.usableBatches} usable batches`}.
                  {supply.expiredQuantity > 0 && ` ${supply.expiredQuantity} expired ${unitLabel(supply.unitOfMeasure, supply.expiredQuantity)} aren't counted.`}
                </p>
              </div>
              <div className="flex gap-2">
                <button type="button" onClick={onViewBatches} className="rounded-lg border border-violet-300 bg-white px-3 py-2 text-xs font-bold text-[#3b0f8c] hover:bg-violet-50">View batches</button>
                <button type="button" onClick={onAddBatch} className="rounded-lg bg-[#1a0a3c] px-3 py-2 text-xs font-bold text-white hover:bg-[#2d0a6e]">+ Add batch</button>
              </div>
            </div>) : (<fieldset className="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-gray-50 p-4">
              <legend className="sr-only">First batch</legend>
              <div>
                <h3 className="text-sm font-extrabold text-[#1a0a3c]">First batch</h3>
                <p className="text-xs text-gray-600">There's no Stock field: stock starts from this batch.</p>
              </div>
              <label className="flex items-center gap-2 text-sm font-semibold text-[#1a0a3c]">
                <input type="checkbox" checked={form.data.first_batch} onChange={(event) => form.setData("first_batch", event.target.checked)} className="h-4 w-4 accent-[#3b0f8c]"/>
                Add the first batch now
              </label>
              {form.data.first_batch ? (<div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <Field id="batch-quantity" label={`Quantity received${unit ? ` (${unitLabel(unit, 2)})` : ""}`} required error={form.errors.batch_quantity}>
                    <input id="batch-quantity" type="number" inputMode="numeric" min="1" step="1" className={input} value={form.data.batch_quantity} onChange={set("batch_quantity")} required/>
                  </Field>
                  <Field id="batch-expires" label="Expiration date" required={expiryRequired} error={form.errors.batch_expires_on} hint={form.data.category ? (expiryRequired ? `Required for ${form.data.category}.` : `Optional for ${form.data.category}. Leave empty if it doesn't expire.`) : null}>
                    <input id="batch-expires" type="date" min={options.today} className={input} value={form.data.batch_expires_on} onChange={set("batch_expires_on")}/>
                  </Field>
                  <Field id="batch-lot" label="Lot / batch number" error={form.errors.batch_lot_number} hint="Optional. From the supplier's label.">
                    <input id="batch-lot" className={input} value={form.data.batch_lot_number} onChange={set("batch_lot_number")} maxLength={50} autoComplete="off"/>
                  </Field>
                  <Field id="batch-received" label="Date received" required error={form.errors.batch_received_on}>
                    <input id="batch-received" type="date" max={options.today} className={input} value={form.data.batch_received_on} onChange={set("batch_received_on")} required/>
                  </Field>
                </div>) : (<p className="rounded-xl border border-orange-200 bg-orange-50 px-3 py-2 text-xs text-orange-800">
                  The supply starts with 0 stock and shows as Low stock. Use <strong>+ Add Batch</strong> when the delivery arrives.
                </p>)}
            </fieldset>)}
        </div>

        <footer className="paw-pet-modal-footer">
          <button type="button" onClick={onClose} disabled={form.processing} className="rounded-lg border border-gray-300 px-5 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-50">Cancel</button>
          <button type="submit" disabled={form.processing} className="rounded-lg bg-[#3b0f8c] px-6 py-2 text-sm font-bold text-white hover:bg-[#2d0a6e] disabled:opacity-60">
            {form.processing ? "Saving…" : editing ? "Save Changes" : "Add Supply"}
          </button>
        </footer>
      </form>
    </ModalBackdrop>);
}
