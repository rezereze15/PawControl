import { useCallback, useEffect, useState } from 'react';
import { flushSync } from 'react-dom';
import { router } from '@inertiajs/react';
import clinicLogo from '../../../imports/BIGPAW_LOGO-removebg-preview.webp';
import { CLINIC_INFO } from '../../shared/dashboard/data';
import ConfirmDialog from '../../Veterinarian/components/ConfirmDialog';

const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

/** Matches Billing::PAYMENT_METHODS on the server. */
const PAYMENT_METHODS = { cash: 'Cash', online: 'Online' };

const lineAmount =(item) => (Number(item.qty) || 0) * (Number(item.unitPrice) || 0);

/**
 * Subtotal, discount, down payment and total for a billing (also used for the list's Amount
 * column). The ₱200 down payment was paid online at booking, so the total due excludes it.
 */
export function billingTotals(bill) {
    const subtotal = [...(bill.items ?? []), ...(bill.others ?? [])].reduce((sum, item) => sum + lineAmount(item), 0);
    const discount = Number(bill.discount) || 0;
    const downPayment = Number(bill.downPayment) || 0;
    return { subtotal, discount, downPayment, total: Math.max(0, subtotal - discount - downPayment) };
}

/** "Dr. Name" for the attending vet; names already titled ("Dr. X", "Doc X") are kept as is. */
export function vetDisplayName(name) {
    const trimmed = String(name ?? '').trim();
    if (!trimmed) return '—';
    return /^(dr|doc)\.?\s/i.test(trimmed) ? trimmed : `Dr. ${trimmed}`;
}

function formatDate(day) {
    if (!day) return '—';
    return new Date(`${day}T00:00:00`).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
}

const headerButton = 'rounded-lg border border-paw-blue px-4 py-1.5 text-sm font-medium text-paw-blue transition hover:bg-paw-blue-soft focus:outline-none focus:ring-2 focus:ring-violet-300';
const cellInput = 'w-full rounded-md border border-gray-300 px-2 py-1 text-sm focus:border-paw-blue focus:outline-none';

function NumberCell({ value, editing, onChange, money }) {
    if (!editing) return <span>{money ? peso.format(Number(value) || 0) : value}</span>;
    return (<input type="number" min="0" step={money ? '0.01' : '1'} value={value} onChange={(event) => onChange(event.target.value)} className={`${cellInput} max-w-[110px] text-right`}/>);
}

/**
 * Billing receipt popup for a bill from the database (created when the vet completed the
 * visit). The clerk can adjust it, then "Mark as Paid" saves the receipt as shown and
 * settles it. Paid receipts are read-only.
 *
 * `readOnly`: the pet owner's view (Payment History). View only: no Edit, Print / Export PDF,
 * "Others" lines, reference number box or Mark as Paid, even while the bill is unpaid.
 */
export default function BillingReceiptModal({ bill, onClose, readOnly = false }) {
    const [draft, setDraft] = useState(bill);
    const [editing, setEditing] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [paying, setPaying] = useState(false);
    const [error, setError] = useState(null);
    const paid = bill.status === 'Paid';
    // Nothing can be changed: the bill is settled, or the pet owner is viewing it.
    const locked = paid || readOnly;
    // A paid receipt shows what was saved; until then, the clerk's working copy.
    const shown = paid ? bill : draft;
    const isEditing = editing && !locked;

    useEffect(() => {
        const onKey = (event) => event.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const update = (changes) => setDraft((current) => ({ ...current, ...changes }));
    const updateItem = (id, changes) => update({ items: draft.items.map((item) => (item.id === id ? { ...item, ...changes } : item)) });
    // "Others": extra lines the clerk adds with the + button. `key` only tells rows apart in React.
    const others = shown.others ?? [];
    const updateOther = (key, changes) => update({ others: others.map((line) => (line.key === key ? { ...line, ...changes } : line)) });
    const removeOther = (key) => update({ others: others.filter((line) => line.key !== key) });
    const addOther = () => {
        update({ others: [...others, { key: Date.now() + Math.random(), description: '', qty: 1, unitPrice: 0 }] });
        setEditing(true);
    };

    const { subtotal, discount, downPayment, total } = billingTotals(shown);

    const closeConfirm = useCallback(() => setConfirming(false), []);

    /**
     * Print / Save as PDF. Leaves edit mode first so the paper shows values, not input
     * boxes, and names the document after the receipt so the PDF is saved as e.g.
     * "BILL-2026-000002.pdf". The page layout is in Dashboard.css (@media print).
     */
    const print = () => {
        flushSync(() => setEditing(false));
        const title = document.title;
        const restore = () => {
            document.title = title;
            window.removeEventListener('afterprint', restore);
        };
        window.addEventListener('afterprint', restore);
        document.title = shown.receiptNo || title;
        window.print();
    };
    const isBlank = (line) => lineAmount(line) === 0 && !String(line.description ?? '').trim();

    // What still blocks "Mark as Paid", or null when it can be clicked.
    const paymentHint = !draft.paymentMethod
        ? 'Choose “Paid via” first.'
        : draft.paymentMethod === 'online' && !String(draft.referenceNumber ?? '').trim()
            ? 'Enter the reference number for an online payment.'
            : null;

    const markPaid = () => {
        router.post(`/billings/${bill.id}/pay`, {
            items: draft.items.map(({ id, description, qty, unitPrice }) => ({ id, description, qty: Number(qty) || 0, unitPrice: Number(unitPrice) || 0 })),
            others: others.map(({ description, qty, unitPrice }) => ({ description: description ?? '', qty: Number(qty) || 0, unitPrice: Number(unitPrice) || 0 })),
            discount: Number(draft.discount) || 0,
            notes: draft.notes ?? '',
            referenceNumber: draft.paymentMethod === 'online' ? (draft.referenceNumber ?? '') : '',
            paymentMethod: draft.paymentMethod ?? '',
        }, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                setPaying(true);
                setError(null);
            },
            onSuccess: () => {
                setEditing(false);
                setConfirming(false);
            },
            onError: (errors) => {
                setConfirming(false);
                setError(Object.values(errors)[0] ?? 'The bill could not be marked as paid.');
            },
            onFinish: () => setPaying(false),
        });
    };

    return (<div className="paw-billing-receipt-overlay paw-overlay-in fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onClick={onClose}>
      <div role="dialog" aria-modal="true" aria-labelledby="billing-receipt-title" onClick={(event) => event.stopPropagation()} className="paw-billing-receipt paw-dialog-in flex max-h-[92vh] w-full max-w-3xl flex-col overflow-y-auto rounded-3xl bg-white shadow-2xl">
        <div className="paw-receipt-noprint flex flex-wrap items-center justify-between gap-3 px-6 pb-4 pt-6">
          <h2 id="billing-receipt-title" className="text-2xl font-extrabold text-[#1a0a3c]">Billing Receipt</h2>
          <div className="flex items-center gap-3">
            {!locked && (<button type="button" onClick={() => setEditing((on) => !on)} aria-pressed={isEditing} className={`${headerButton} ${isEditing ? 'bg-paw-blue-soft' : ''}`}>
                {isEditing ? 'Done' : 'Edit'}
              </button>)}
            {/* Clerk only: the pet owner's read-only view has no Print / Export PDF. */}
            {!readOnly && (<>
              <button type="button" onClick={print} className={headerButton}>Print</button>
              {/* No PDF library yet: the browser print dialog's "Save as PDF" produces the file. */}
              <button type="button" onClick={print} title="Choose “Save as PDF” in the print dialog" className={headerButton}>Export PDF</button>
            </>)}
            <button type="button" onClick={onClose} aria-label="Close" className="rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600">
              <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" strokeLinecap="round"/>
              </svg>
            </button>
          </div>
        </div>

        <div className="flex flex-wrap items-center justify-between gap-4 border-y border-gray-100 px-6 py-5 shadow-[0_2px_6px_rgb(23_4_61/6%)]">
          <div className="flex items-center gap-4">
            <img src={clinicLogo} alt="Big Paws Animal Clinic logo" className="h-20 w-20 rounded-full object-contain"/>
            <div>
              <p className="text-2xl font-extrabold text-[#1a0a3c]">{CLINIC_INFO.name}</p>
              <p className="text-sm text-gray-500">{CLINIC_INFO.address}</p>
              <p className="mt-1 text-sm text-gray-500">Contact: {CLINIC_INFO.contact}</p>
            </div>
          </div>
          <div className="text-right">
            <p className="paw-receipt-printonly mb-2 text-lg font-extrabold uppercase tracking-wide text-[#1a0a3c]">Billing Receipt</p>
            <p className="text-sm text-gray-500">Receipt No.</p>
            <p className="text-sm font-bold text-[#1a0a3c]">{shown.receiptNo}</p>
            <p className="mt-2 text-sm text-gray-500">Date Issued</p>
            <p className="text-sm font-bold text-[#1a0a3c]">{formatDate(shown.dateIssued)}</p>
          </div>
        </div>

        <div className="flex flex-col gap-6 px-6 py-5">
          <div className="grid gap-6 sm:grid-cols-2">
            <div className="text-sm">
              <p className="mb-2 text-xs font-medium uppercase text-gray-500">Billed To</p>
              <p className="font-bold text-[#1a0a3c]">{shown.owner}</p>
              <p className="mt-1 text-[#1a0a3c]">{shown.email}</p>
              <p className="mt-1 text-[#1a0a3c]">{shown.phone}</p>
            </div>
            <div className="text-sm">
              <p className="mb-2 text-xs font-medium uppercase text-gray-500">Pet Information</p>
              <dl className="grid grid-cols-[120px_1fr] gap-y-1 text-[#1a0a3c]">
                <dt>Pet Name</dt><dd>{shown.pet}</dd>
                <dt>Species/Breed</dt><dd>{shown.species}{shown.breed ? ` (${shown.breed})` : ''}</dd>
                <dt>Patient ID:</dt><dd>ID-{String(shown.petId).padStart(4, '0')}</dd>
              </dl>
            </div>
          </div>

          <div className="overflow-hidden rounded-lg border border-gray-200 shadow-sm">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[560px] text-sm text-[#1a0a3c]">
                <thead>
                  <tr className="border-b border-gray-200 text-xs font-bold uppercase">
                    <th className="px-3 py-3 text-left">Item / Description</th>
                    <th className="px-3 py-3 text-center">Qty</th>
                    <th className="px-3 py-3 text-right">Unit Price</th>
                    <th className="px-3 py-3 text-right">Amount</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-gray-200">
                  {shown.items.map((item) => (<tr key={item.id}>
                      <td className="px-3 py-2.5">
                        {isEditing
                    ? <input type="text" value={item.description} onChange={(event) => updateItem(item.id, { description: event.target.value })} className={cellInput}/>
                    : item.description}
                      </td>
                      <td className="px-3 py-2.5 text-center">
                        <NumberCell value={item.qty} editing={isEditing} onChange={(qty) => updateItem(item.id, { qty })}/>
                      </td>
                      <td className="px-3 py-2.5 text-right">
                        <NumberCell value={item.unitPrice} editing={isEditing} money onChange={(unitPrice) => updateItem(item.id, { unitPrice })}/>
                      </td>
                      <td className="px-3 py-2.5 text-right">{peso.format(lineAmount(item))}</td>
                    </tr>))}
                  {/* A paid receipt's "Others" (if any) was saved as a normal line above. */}
                  {!locked && (<>
                  {others.map((line, index) => (<tr key={line.key} className={isBlank(line) ? 'paw-receipt-noprint' : undefined}>
                      <td className="px-3 py-2.5">
                        {isEditing
                    ? (<div className="flex items-center gap-2">
                          <input type="text" value={line.description} onChange={(event) => updateOther(line.key, { description: event.target.value })} placeholder="Other item" aria-label={`Other item ${index + 1}`} autoFocus={!line.description && index === others.length - 1} className={cellInput}/>
                          <button type="button" onClick={() => removeOther(line.key)} aria-label={`Remove other item ${index + 1}`} className="paw-receipt-noprint grid size-7 flex-none place-items-center rounded-md text-gray-400 transition hover:bg-red-50 hover:text-red-600">
                            <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" strokeLinecap="round"/></svg>
                          </button>
                        </div>)
                    : (line.description || 'Others')}
                      </td>
                      <td className="px-3 py-2.5 text-center">
                        <NumberCell value={line.qty} editing={isEditing} onChange={(qty) => updateOther(line.key, { qty })}/>
                      </td>
                      <td className="px-3 py-2.5 text-right">
                        <NumberCell value={line.unitPrice} editing={isEditing} money onChange={(unitPrice) => updateOther(line.key, { unitPrice })}/>
                      </td>
                      <td className="px-3 py-2.5 text-right">{peso.format(lineAmount(line))}</td>
                    </tr>))}
                  <tr className="paw-receipt-noprint">
                    <td colSpan={4} className="px-3 py-2">
                      <button type="button" onClick={addOther} className="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-sm font-semibold text-paw-blue transition hover:bg-paw-blue-soft focus:outline-none focus:ring-2 focus:ring-violet-300">
                        <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true"><path d="M12 5v14M5 12h14" strokeLinecap="round"/></svg>
                        Add other item
                      </button>
                    </td>
                  </tr>
                  </>)}
                </tbody>
              </table>
            </div>
            <div className="grid border-t border-gray-200 sm:grid-cols-[1fr_minmax(240px,40%)]">
              <div className="p-3 text-sm">
                <p className="mb-2 text-xs font-bold uppercase text-[#1a0a3c]">Notes</p>
                {isEditing
                    ? <textarea value={shown.notes} onChange={(event) => update({ notes: event.target.value })} rows={3} className={`${cellInput} resize-none`}/>
                    : <p className="whitespace-pre-line text-gray-600">{shown.notes}</p>}
              </div>
              <dl className="divide-y divide-gray-200 border-t border-gray-200 text-sm text-[#1a0a3c] sm:border-l sm:border-t-0">
                <div className="flex items-center justify-between gap-3 px-3 py-3">
                  <dt className="font-bold">Subtotal</dt>
                  <dd>{peso.format(subtotal)}</dd>
                </div>
                <div className="flex items-center justify-between gap-3 px-3 py-3">
                  <dt className="font-bold">Discount</dt>
                  <dd>
                    {isEditing
                    ? <input type="number" min="0" step="0.01" value={shown.discount} onChange={(event) => update({ discount: event.target.value })} aria-label="Discount" className={`${cellInput} max-w-[110px] text-right`}/>
                    : `– ${peso.format(discount)}`}
                  </dd>
                </div>
                {/* Always shown, so the clerk can see whether the ₱200 online down payment was credited. */}
                <div className="flex items-center justify-between gap-3 px-3 py-3">
                  <dt>
                    <span className="block font-bold">Down payment</span>
                    <span className="block text-xs text-gray-500">{downPayment > 0 ? "Paid online at booking" : "None (walk-in)"}</span>
                  </dt>
                  <dd className={downPayment > 0 ? "text-green-700" : ""}>– {peso.format(downPayment)}</dd>
                </div>
                <div className="flex items-center justify-between gap-3 bg-violet-50 px-3 py-3">
                  <dt className="font-bold uppercase">Total Due</dt>
                  <dd className="font-semibold">{peso.format(total)}</dd>
                </div>
              </dl>
            </div>
          </div>

          <p className="-mt-3 text-sm text-gray-500">
            Attending Veterinarian: <span className="ml-1 font-semibold text-[#1a0a3c]">{vetDisplayName(shown.veterinarian)}</span>
          </p>

          {/* Printed too: the receipt shows it was settled. */}
          {paid && (<div className="-mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500" role="status">
              <span className="rounded-full border border-green-600 bg-green-50 px-3 py-0.5 text-xs font-bold uppercase tracking-wide text-green-700">Paid</span>
              {shown.paidAt && <span>Paid on <span className="font-semibold text-[#1a0a3c]">{formatDate(shown.paidAt)}</span></span>}
              {shown.referenceNumber && <span>Reference No. <span className="font-semibold text-[#1a0a3c]">{shown.referenceNumber}</span></span>}
              {shown.paidBy && <span>Received by <span className="font-semibold text-[#1a0a3c]">{shown.paidBy}</span></span>}
            </div>)}

          {/* Pet owner viewing a bill that isn't settled yet. */}
          {readOnly && !paid && (<div className="-mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-500" role="status">
              <span className="rounded-full border border-red-500 bg-red-50 px-3 py-0.5 text-xs font-bold uppercase tracking-wide text-red-600">{shown.status || 'Unpaid'}</span>
              <span>Please settle this bill at the clinic.</span>
            </div>)}

          {/* Clerk's records only: never printed, emailed or shown to the pet owner. */}
          {paid && !readOnly && shown.paymentMethod && (<p className="paw-receipt-noprint -mt-4 text-sm text-gray-500">
              Paid via <span className="font-semibold text-[#1a0a3c]">{PAYMENT_METHODS[shown.paymentMethod] ?? shown.paymentMethod}</span>
              <span className="ml-2 text-xs text-gray-400">(not shown on the receipt)</span>
            </p>)}
          <div className="paw-receipt-noprint mt-4 flex flex-col gap-6">
            {!locked && (<div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                <div className="flex flex-col gap-1">
                <label htmlFor="billing-payment-method" className="text-xs font-semibold text-gray-500">Paid via <span className="text-red-500">*</span></label>
                <select id="billing-payment-method" required aria-required="true" value={shown.paymentMethod ?? ''} onChange={(event) => update({ paymentMethod: event.target.value })} title="Not shown on the receipt" className={`w-auto flex-none cursor-pointer rounded-xl border border-gray-300 bg-white px-3 py-2.5 text-sm focus:border-paw-blue focus:outline-none ${shown.paymentMethod ? 'text-[#1a0a3c]' : 'text-gray-400'}`}>
                  <option value="" disabled>Select…</option>
                  {Object.entries(PAYMENT_METHODS).map(([value, label]) => <option key={value} value={value} className="text-[#1a0a3c]">{label}</option>)}
                </select>
                </div>
                {/* Only online payments have a reference number. */}
                {shown.paymentMethod === 'online' && (<div className="flex w-full max-w-sm flex-col gap-1">
                    <label htmlFor="billing-reference-number" className="text-xs font-semibold text-gray-500">Reference No. <span className="text-red-500">*</span></label>
                    <input id="billing-reference-number" type="text" required aria-required="true" maxLength={100} value={shown.referenceNumber ?? ''} onChange={(event) => update({ referenceNumber: event.target.value })} placeholder="Enter receipt reference number" className="w-full rounded-xl border border-gray-300 px-3 py-2.5 text-sm focus:border-paw-blue focus:outline-none"/>
                  </div>)}
              </div>)}
            {error && <p className="-mt-3 text-sm text-red-600" role="alert">{error}</p>}
            <div className="flex items-center justify-between gap-3">
              {!locked && (<div className="flex flex-wrap items-center gap-3">
                  <button type="button" onClick={() => {
                    setError(null);
                    setConfirming(true);
                }} disabled={paying || Boolean(paymentHint)} aria-describedby={paymentHint ? 'billing-payment-hint' : undefined} className="rounded-lg bg-paw-blue px-6 py-2 text-sm font-semibold text-white transition hover:bg-paw-blue-dark focus:outline-none focus:ring-2 focus:ring-violet-300 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:bg-paw-blue">
                    {paying ? 'Saving…' : 'Mark as Paid'}
                  </button>
                  {paymentHint && <span id="billing-payment-hint" className="text-xs text-gray-500">{paymentHint}</span>}
                </div>)}
              <p className="ml-auto text-sm text-gray-500">Page 1 of 1</p>
            </div>
          </div>
        </div>
      </div>
      {/* Clicks in the prompt must not reach the overlay, which closes the receipt. */}
      {confirming && (<div onClick={(event) => event.stopPropagation()}>
          <ConfirmDialog title="Mark this bill as paid?" tone="sky" icon="lock" confirmLabel="Yes, mark as paid" busyLabel="Saving…" busy={paying} onConfirm={markPaid} onCancel={closeConfirm}>
            Total collected: <strong>{peso.format(total)}</strong>. Once paid, this receipt can no longer be edited.
          </ConfirmDialog>
        </div>)}
    </div>);
}
