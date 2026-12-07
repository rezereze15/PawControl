import { useMemo, useState } from "react";
import TablePagination, { paginate } from "@/Components/TablePagination";
import PaymentDetailsModal, { paymentStatusClass, peso } from "../components/PaymentDetailsModal";
import BillingReceiptModal from "../../Clerk/components/BillingReceiptModal";

const TYPES = { "All Types": null, "Clinic bills": "bill", "Down payments": "downPayment" };
const DATE_RANGES = { "All Time": null, "Last 30 Days": 30, "Last 3 Months": 90, "Last 12 Months": 365 };

function SearchIcon() {
    return <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4" strokeLinecap="round"/></svg>;
}

/** YYYY-MM-DD for "n days ago" (local time, like the rows' `day`). */
function daysAgo(days) {
    const date = new Date();
    date.setDate(date.getDate() - days);
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, "0"), String(date.getDate()).padStart(2, "0")].join("-");
}

function StatTile({ label, value, hint, tone }) {
    return (<div className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <p className="text-xs font-semibold uppercase tracking-wider text-slate-400">{label}</p>
        <p className={`mt-2 text-2xl font-extrabold tracking-tight ${tone}`}>{value}</p>
        <p className="mt-1 text-xs text-slate-500">{hint}</p>
    </div>);
}

/**
 * The pet owner's Payment History: ₱200 booking down payments and clinic bills for their
 * pets (DashboardController → PaymentHistory::forOwner). "Review" opens the bill's receipt
 * (read-only) or the down payment's details.
 */
function PaymentHistory({ payments = [] }) {
    const [search, setSearch] = useState("");
    const [type, setType] = useState("All Types");
    const [status, setStatus] = useState("All Status");
    const [dateRange, setDateRange] = useState("All Time");
    const [page, setPage] = useState(1);
    const [selected, setSelected] = useState(null);
    const pageSize = 10;

    const statusOptions = useMemo(() => [...new Set(payments.map((payment) => payment.status))].sort(), [payments]);

    const totals = useMemo(() => ({
        paid: payments.filter((payment) => payment.status === "Paid").reduce((sum, payment) => sum + payment.amount, 0),
        unpaid: payments.filter((payment) => payment.kind === "bill" && payment.status !== "Paid").reduce((sum, payment) => sum + payment.amount, 0),
        unpaidCount: payments.filter((payment) => payment.kind === "bill" && payment.status !== "Paid").length,
    }), [payments]);

    const filtered = useMemo(() => {
        const query = search.trim().toLowerCase();
        const days = DATE_RANGES[dateRange];
        const since = days ? daysAgo(days) : null;

        return payments.filter((payment) => {
            const matchesSearch = !query || [payment.pet, payment.description, payment.service, payment.reference, payment.receipt?.receiptNo]
                .some((value) => String(value ?? "").toLowerCase().includes(query));
            const matchesType = !TYPES[type] || payment.kind === TYPES[type];
            const matchesStatus = status === "All Status" || payment.status === status;
            const matchesDate = !since || payment.day >= since;

            return matchesSearch && matchesType && matchesStatus && matchesDate;
        });
    }, [payments, search, type, status, dateRange]);

    const { currentPage, pageCount, rows } = paginate(filtered, page, pageSize);

    function updateFilter(setter, value) {
        setter(value);
        setPage(1);
    }

    function resetFilters() {
        setSearch("");
        setType("All Types");
        setStatus("All Status");
        setDateRange("All Time");
        setPage(1);
    }

    const selectClass = "mt-1.5 h-10 w-full rounded-lg border border-gray-300 bg-white px-3 text-sm font-normal text-[#1a0a3c] outline-none focus:border-paw-blue";

    return (
        <div className="flex min-w-0 flex-col gap-6">
            {/* Clinic bills open the same receipt the clerk prints (read-only); down payments open their details. */}
            {selected?.kind === "bill" && <BillingReceiptModal bill={selected.receipt} readOnly onClose={() => setSelected(null)}/>}
            {selected?.kind === "downPayment" && <PaymentDetailsModal payment={selected} onClose={() => setSelected(null)}/>}

            <header>
                <p className="text-[11px] font-bold uppercase tracking-[.16em] text-violet-700">Your payments</p>
                <h2 className="mt-1 text-2xl font-extrabold tracking-tight text-[#1a0a3c]">Payment history</h2>
                <p className="mt-1 text-sm text-slate-500">Keep track of your down payments and clinic bills, and review each transaction.</p>
            </header>

            <section className="grid grid-cols-1 gap-4 sm:grid-cols-3" aria-label="Payment summary">
                <StatTile label="Total paid" value={peso.format(totals.paid)} hint="Down payments and bills you've paid" tone="text-emerald-700"/>
                <StatTile label="Unpaid balance" value={peso.format(totals.unpaid)} hint={totals.unpaidCount ? `${totals.unpaidCount} ${totals.unpaidCount === 1 ? "bill" : "bills"} to settle at the clinic` : "You're all settled"} tone={totals.unpaid > 0 ? "text-red-600" : "text-[#1a0a3c]"}/>
                <StatTile label="Transactions" value={payments.length} hint="All time" tone="text-[#1a0a3c]"/>
            </section>

            <section className="overflow-visible rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6" aria-label="Search and filter payments">
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                    <label className="min-w-0 text-xs font-semibold text-slate-500">
                        Search
                        <span className="relative mt-1.5 block">
                            <input type="search" value={search} onChange={(event) => updateFilter(setSearch, event.target.value)} placeholder="Search by pet, service, receipt or reference..." className="h-10 w-full rounded-lg border border-gray-300 bg-white pl-4 pr-9 text-sm font-normal text-[#1a0a3c] outline-none placeholder:text-gray-400 focus:border-paw-blue"/>
                            <span className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-slate-400"><SearchIcon/></span>
                        </span>
                    </label>
                    <label className="min-w-0 text-xs font-semibold text-slate-500">
                        Type
                        <select value={type} onChange={(event) => updateFilter(setType, event.target.value)} className={selectClass}>
                            {Object.keys(TYPES).map((option) => <option key={option}>{option}</option>)}
                        </select>
                    </label>
                    <label className="min-w-0 text-xs font-semibold text-slate-500">
                        Status
                        <select value={status} onChange={(event) => updateFilter(setStatus, event.target.value)} className={selectClass}>
                            <option>All Status</option>{statusOptions.map((option) => <option key={option}>{option}</option>)}
                        </select>
                    </label>
                    <label className="min-w-0 text-xs font-semibold text-slate-500">
                        Date
                        <select value={dateRange} onChange={(event) => updateFilter(setDateRange, event.target.value)} className={selectClass}>
                            {Object.keys(DATE_RANGES).map((option) => <option key={option}>{option}</option>)}
                        </select>
                    </label>
                    <div className="flex items-end">
                        <button type="button" onClick={resetFilters} className="inline-flex h-10 w-full items-center justify-center gap-1.5 rounded-lg px-3 text-sm font-semibold text-paw-blue transition hover:bg-paw-blue-soft hover:text-paw-blue-dark">
                            <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><path d="M4 11a8 8 0 1 1 2.3 5.7M4 5v6h6" strokeLinecap="round" strokeLinejoin="round"/></svg> Reset
                        </button>
                    </div>
                </div>
            </section>

            <section className="paw-list-card rounded-xl bg-white shadow-sm" aria-label="Payment table">
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[850px] border-collapse text-left">
                        <thead>
                            <tr className="border-b border-gray-100">
                                <th scope="col" className="px-5 py-4 font-bold text-[#1a0a3c]">Date</th>
                                <th scope="col" className="px-5 py-4 font-bold text-[#1a0a3c]">Pet</th>
                                <th scope="col" className="px-5 py-4 font-bold text-[#1a0a3c]">Description</th>
                                <th scope="col" className="px-5 py-4 text-right font-bold text-[#1a0a3c]">Amount</th>
                                <th scope="col" className="px-5 py-4 font-bold text-[#1a0a3c]">Status</th>
                                <th scope="col" className="px-5 py-4 font-bold text-[#1a0a3c]">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {rows.map((payment) => (
                                <tr key={payment.id} className="transition-colors hover:bg-gray-50">
                                    <td className="whitespace-nowrap px-5 py-4 text-gray-600">{payment.when}</td>
                                    <td className="px-5 py-4 font-bold text-[#1a0a3c]">{payment.pet}</td>
                                    <td className="px-5 py-4">
                                        <p className="text-gray-700">{payment.description}{payment.kind === "downPayment" && payment.method ? ` (${payment.method})` : ""}</p>
                                        <p className="text-xs text-gray-400">{payment.receipt?.receiptNo ?? payment.service}</p>
                                    </td>
                                    <td className="whitespace-nowrap px-5 py-4 text-right font-semibold text-[#1a0a3c]">{peso.format(payment.amount)}</td>
                                    <td className="px-5 py-4"><span className={`whitespace-nowrap rounded-full border px-3 py-1 text-xs font-semibold ${paymentStatusClass(payment.status)}`}>{payment.status}</span></td>
                                    <td className="px-5 py-4">
                                        {/* Eye + "Review" button, same look as the clerk tables. */}
                                        <button type="button" onClick={() => setSelected(payment)} aria-label={`Review ${payment.description.toLowerCase()} for ${payment.pet}`} className="flex w-fit items-center gap-1.5 rounded-lg p-2 text-gray-500 transition hover:bg-paw-blue-soft hover:text-paw-blue focus:outline-none focus:ring-2 focus:ring-violet-300">
                                            <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                                                <circle cx="12" cy="12" r="3"/>
                                            </svg>
                                            <span className="text-xs font-bold">Review</span>
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {rows.length === 0 && <tr><td colSpan="6" className="px-6 py-20 text-center">
                                <div className="mx-auto flex max-w-sm flex-col items-center">
                                    <span className="grid h-12 w-12 place-items-center rounded-xl bg-violet-50 text-violet-700"><SearchIcon/></span>
                                    {payments.length === 0 ? (<>
                                        <h2 className="mt-3 font-bold text-slate-800">No payments yet</h2>
                                        <p className="mt-1 text-sm text-slate-500">Your down payments and clinic bills will show up here.</p>
                                    </>) : (<>
                                        <h2 className="mt-3 font-bold text-slate-800">No payments found</h2>
                                        <p className="mt-1 text-sm text-slate-500">Try changing your search or filters.</p>
                                        <button type="button" onClick={resetFilters} className="mt-3 text-sm font-bold text-paw-blue hover:underline">Clear all filters</button>
                                    </>)}
                                </div>
                            </td></tr>}
                        </tbody>
                    </table>
                </div>
                <TablePagination page={currentPage} pageCount={pageCount} pageSize={pageSize} total={filtered.length} onPageChange={setPage}/>
            </section>
        </div>
    );
}

export default PaymentHistory;
