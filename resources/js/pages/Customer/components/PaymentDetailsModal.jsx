import { useEffect } from "react";

export const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });

export function paymentStatusClass(status = "") {
    const key = status.toLowerCase();
    if (key === "paid") return "border-emerald-200 bg-emerald-50 text-emerald-700";
    if (key === "unpaid" || key === "rejected") return "border-red-200 bg-red-50 text-red-700";
    if (key === "cancelled") return "border-slate-200 bg-slate-50 text-slate-600";
    return "border-amber-200 bg-amber-50 text-amber-800"; // Pending verification, Partially Paid
}

function Detail({ label, children }) {
    return (<div className="rounded-xl border border-slate-100 bg-slate-50 p-4">
        <dt className="text-[11px] font-bold uppercase tracking-wider text-slate-400">{label}</dt>
        <dd className="mt-1 break-words text-sm font-semibold text-slate-800">{children || "Not available"}</dd>
    </div>);
}

function Notice({ tone, children }) {
    const tones = {
        green: "border-emerald-100 bg-emerald-50 text-emerald-800",
        amber: "border-amber-100 bg-amber-50 text-amber-800",
        red: "border-red-100 bg-red-50 text-red-800",
    };
    return <div className={`mt-4 rounded-xl border p-4 text-sm leading-6 ${tones[tone]}`} role="status">{children}</div>;
}

/**
 * "Review" popup for a ₱200 booking down payment on the pet owner's Payment History.
 * (Clinic bills open the clerk's BillingReceiptModal, read-only, instead.)
 */
function PaymentDetailsModal({ payment, onClose }) {
    useEffect(() => {
        const onKeyDown = (event) => event.key === "Escape" && onClose();
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [onClose]);

    return (
        <div className="paw-modal-backdrop" onMouseDown={(event) => {
            if (event.target === event.currentTarget) onClose();
        }}>
            <section role="dialog" aria-modal="true" aria-labelledby="payment-details-title" className="paw-pet-modal paw-pet-details-modal">
                <header className="paw-pet-modal-header">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-[.16em] text-violet-700">Transaction details</p>
                        <h2 id="payment-details-title" className="mt-1 text-2xl font-extrabold tracking-tight text-[#1a0a3c]">Booking down payment</h2>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Close transaction details" className="rounded-xl p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-violet-500">
                        <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" strokeLinecap="round"/></svg>
                    </button>
                </header>

                <div className="paw-pet-modal-body">
                    <div className="flex items-center gap-4 rounded-2xl bg-gradient-to-br from-violet-950 via-violet-900 to-indigo-800 p-5 text-white">
                        <div className="min-w-0 flex-1">
                            <p className="text-sm text-violet-100">{payment.pet}</p>
                            <p className="mt-0.5 text-3xl font-extrabold tracking-tight">{peso.format(payment.amount)}</p>
                            <p className="mt-0.5 text-xs text-violet-200">Paid online when booking</p>
                        </div>
                        <span className={`whitespace-nowrap rounded-full border px-3 py-1 text-xs font-bold ${paymentStatusClass(payment.status)}`}>{payment.status}</span>
                    </div>

                    <dl className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <Detail label="Booking reference">{payment.reference}</Detail>
                        <Detail label="Payment method">{payment.method}</Detail>
                        <Detail label="Booked on">{payment.when}</Detail>
                        <Detail label="Appointment">{`${payment.service} · ${payment.visitDate}`}</Detail>
                    </dl>

                    {payment.status === "Paid" && <Notice tone="green">The clinic verified this payment. It will be deducted from your clinic bill for this visit.</Notice>}
                    {payment.status === "Pending verification" && <Notice tone="amber">The clinic is still checking your proof of payment. You'll be notified once your appointment is confirmed.</Notice>}
                    {payment.rejectionReason && <Notice tone="red">
                        <p className="text-xs font-bold uppercase tracking-wider text-red-500">Reason provided by the clinic</p>
                        <p className="mt-1">{payment.rejectionReason}</p>
                    </Notice>}

                    {payment.proofUrl && <a href={payment.proofUrl} target="_blank" rel="noopener noreferrer" className="mt-4 flex items-center justify-between rounded-xl border border-violet-100 bg-violet-50 p-4 text-sm font-semibold text-violet-800 transition hover:bg-violet-100">
                        <span>View uploaded proof of payment{payment.proofIsPdf ? " (PDF)" : ""}</span>
                        <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><path d="M14 3h7v7M10 14 21 3M21 14v7H3V3h7" strokeLinecap="round" strokeLinejoin="round"/></svg>
                    </a>}
                </div>

                <footer className="paw-pet-modal-footer">
                    <button type="button" onClick={onClose} className="rounded-xl bg-paw-blue px-6 py-3 text-sm font-bold text-white shadow-lg shadow-violet-900/15 transition hover:bg-paw-blue-dark focus:outline-none focus:ring-4 focus:ring-violet-200">Done</button>
                </footer>
            </section>
        </div>
    );
}

export default PaymentDetailsModal;
