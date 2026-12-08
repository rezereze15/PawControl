import DataTable from "@/Components/DataTable";
import StatusBadge from "@/Components/StatusBadge";
import { unitLabel } from "../../shared/dashboard/units";
import RowActionsMenu from "./RowActionsMenu";

// Formats "250.00" as "₱250.00".
const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });

const badge = "rounded-full border px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap";

// Inactive rows are greyed out; low-stock rows get a light orange background.
function rowColor(supply) {
    if (!supply.isActive) return "bg-gray-50/60";
    return supply.isLowStock ? "bg-orange-50/60" : "";
}

function batchCount(n) {
    return n === 1 ? "1 batch" : `${n} batches`;
}

const addIcon = <svg className="h-4 w-4 text-[#3b0f8c]" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>;
const listIcon = <svg className="h-4 w-4 text-[#3b0f8c]" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>;

export default function SupplyTable({ supplies, onEdit, onToggleStatus, onAddBatch, onViewBatches }) {
    return (<DataTable className="w-full text-sm">
      <thead>
        <tr className="border-b border-gray-100">
          {["Supply", "Category", "Stock", "Next expiry", "Unit Price", "Status", "Actions"].map((h) => (<th key={h} className="px-6 py-4 text-left text-sm font-bold text-[#1a0a3c]">{h}</th>))}
        </tr>
      </thead>
      <tbody className="divide-y divide-gray-100">
        {supplies.length === 0 && (<tr><td colSpan={7} className="px-6 py-12 text-center text-sm text-gray-400">No supplies match these filters.</td></tr>)}
        {supplies.map((s) => (<tr key={s.id} className={`transition-colors hover:bg-gray-50 ${rowColor(s)}`}>
            <td className="px-6 py-4">
              <p className="font-semibold text-[#1a0a3c]">{s.name}</p>
              {s.description && <p className="mt-0.5 text-xs text-gray-500">{s.description}</p>}
            </td>
            <td className="whitespace-nowrap px-6 py-4 text-gray-600">{s.category}</td>
            <td className="whitespace-nowrap px-6 py-4">
              <div className="flex items-center gap-2">
                <span className={`font-semibold ${s.isLowStock ? "text-[#c2410c]" : "text-[#1a0a3c]"}`}>
                  {s.stockQuantity.toLocaleString()} {unitLabel(s.unitOfMeasure, s.stockQuantity)}
                </span>
                {s.isLowStock && <StatusBadge className={`${badge} border-orange-300 bg-orange-100 text-orange-800`}>Low stock</StatusBadge>}
              </div>
              <p className="mt-0.5 text-xs text-gray-500">{batchCount(s.usableBatches)} · Reorder at {s.reorderLevel.toLocaleString()}</p>
            </td>
            <td className="whitespace-nowrap px-6 py-4">
              <p className={s.nextExpiryLabel ? "font-medium text-[#1a0a3c]" : "text-gray-500"}>{s.nextExpiryLabel ?? (s.usableBatches ? "No expiry date" : "—")}</p>
              <div className="mt-1 flex flex-col items-start gap-1">
                {s.isExpiringSoon && <StatusBadge className={`${badge} border-amber-300 bg-amber-50 text-amber-800`}>{s.daysToNextExpiry === 0 ? "Expires today" : `Expires in ${s.daysToNextExpiry} day${s.daysToNextExpiry === 1 ? "" : "s"}`}</StatusBadge>}
                {s.expiredQuantity > 0 && <StatusBadge className={`${badge} border-red-300 bg-red-50 text-red-700`}>{s.expiredQuantity} expired · dispose</StatusBadge>}
              </div>
            </td>
            <td className="whitespace-nowrap px-6 py-4 font-semibold text-[#1a0a3c]">{peso.format(Number(s.unitPrice))}</td>
            <td className="px-6 py-4">
              <StatusBadge className={`rounded-full border px-3 py-1 text-xs font-semibold ${s.isActive ? "border-green-400 bg-green-50 text-green-700" : "border-gray-300 bg-gray-50 text-gray-500"}`}>{s.isActive ? "Active" : "Inactive"}</StatusBadge>
            </td>
            <td className="px-6 py-4">
              <RowActionsMenu label={`Actions for ${s.name}`} editLabel="Edit supply" active={s.isActive} onEdit={() => onEdit(s)} onToggleStatus={() => onToggleStatus(s)} extraItems={[
                    { label: "Add batch", icon: addIcon, onClick: () => onAddBatch(s) },
                    { label: "View batches", icon: listIcon, onClick: () => onViewBatches(s) },
                ]}/>
            </td>
          </tr>))}
      </tbody>
    </DataTable>);
}
