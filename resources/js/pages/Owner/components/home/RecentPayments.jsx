import { CARD, peso } from "../sales/salesFormat";
import { whenPaid } from "./homeFormat";

/**
 * The newest bills marked as paid, as a short list for a narrow box. (Sales Reports
 * shows the same payments as a wider table: LatestPayments.)
 */
export default function RecentPayments({ payments, today }) {
    return (<section className={`${CARD} flex min-w-0 flex-col gap-3`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">Latest payments</h2>
        <p className="mt-1 text-xs text-gray-500">The last {payments.length || 5} bills marked as paid</p>
      </div>

      {payments.length === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">No payments yet.</p>) : (<ul className="flex flex-col gap-3">
          {payments.map((payment) => (<li key={payment.id} className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="truncate text-sm font-bold text-[#1a0a3c]">{payment.pet}</p>
                <p className="truncate text-xs text-gray-500">{payment.service} · {whenPaid(payment.paidAt, today)}</p>
              </div>
              <span className="whitespace-nowrap text-sm font-bold text-[#1a0a3c] tabular-nums">{peso(payment.amount)}</span>
            </li>))}
        </ul>)}
    </section>);
}
