import { CARD, peso } from "./salesFormat";

/**
 * The most recent bills the clerk marked as paid (whatever period is chosen), as a short
 * two-line list so it fits beside Smart suggestions: pet, service and receipt on the left;
 * the amount and the day it was paid on the right.
 */
export default function LatestPayments({ payments }) {
    return (<section className={`${CARD} flex min-w-0 flex-col gap-3`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Latest payments</h2>
        <p className="mt-1 text-xs text-gray-500">The last {payments.length || 5} bills marked as paid</p>
      </div>

      {payments.length === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No payments yet.</p>) : (<ul className="flex flex-col divide-y divide-[#f0edf6]">
          {payments.map((payment) => (<li key={payment.id} className="flex items-start justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
              <div className="min-w-0">
                <p className="truncate text-sm font-semibold text-[#1a0a3c]">
                  {payment.pet}
                  {payment.breed && <span className="font-normal text-gray-500"> · {payment.breed}</span>}
                </p>
                <p className="truncate text-xs text-gray-500">{payment.service} · {payment.receiptNo}</p>
              </div>
              <div className="flex-none text-right">
                <p className="text-sm font-bold text-[#1a0a3c] tabular-nums">{peso(payment.amount)}</p>
                <p className="whitespace-nowrap text-xs text-gray-500">{payment.paidOn}</p>
              </div>
            </li>))}
        </ul>)}
    </section>);
}
