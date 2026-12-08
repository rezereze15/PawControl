import DataTable from "@/Components/DataTable";
import StatusBadge from "@/Components/StatusBadge";
import RowActionsMenu from "./RowActionsMenu";
import { unitLabel } from "../../shared/dashboard/units";
import HintIcon from "../../Customer/components/HintIcon";

// Formats "1500.00" as "₱1,500.00".
const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });

export default function ServiceTable({ services, onEdit, onToggleStatus, onToggleBooking }) {
    return (<DataTable className="w-full text-sm">
      <thead>
        <tr className="border-b border-gray-100">
          {["Service", "Description", "Supplies Used", "Estimated Price", "Status", "Show in Booking", "Actions"].map((h) => (<th key={h} className="whitespace-nowrap px-6 py-4 text-left text-sm font-bold text-[#1a0a3c]">
              {h}
              {h === "Show in Booking" && <HintIcon id="show-in-booking-hint" placement="bottom" text="When on, customers can pick this service when they book an appointment. Turn it off for services that need a vet to decide first, like ICU or surgery. Hidden services still work for vets and billing."/>}
            </th>))}
        </tr>
      </thead>
      <tbody className="divide-y divide-gray-100">
        {services.length === 0 && (<tr><td colSpan={7} className="px-6 py-12 text-center text-sm text-gray-400">No services match these filters.</td></tr>)}
        {services.map((s) => (<tr key={s.id} className={`transition-colors hover:bg-gray-50 ${s.isActive ? "" : "bg-gray-50/60"}`}>
            <td className="px-6 py-4 font-semibold text-[#1a0a3c]">{s.name}</td>
            <td className="px-6 py-4 text-gray-600">{s.description || <span className="text-gray-400">No description</span>}</td>
            <td className="px-6 py-4">
              {s.supplies.length === 0 ? <span className="text-gray-400">None yet</span> : (<ul className="flex flex-col gap-1 text-xs">
                  {s.supplies.map((supply) => (<li key={supply.id} className={`whitespace-nowrap ${supply.isActive ? "text-gray-700" : "text-gray-400"}`}>
                      {supply.name} <span className="font-semibold">× {supply.quantity} {unitLabel(supply.unitOfMeasure, supply.quantity)}</span>
                      {!supply.isActive && " (inactive)"}
                    </li>))}
                </ul>)}
            </td>
            <td className="whitespace-nowrap px-6 py-4 font-semibold text-[#1a0a3c]">{peso.format(Number(s.price))}</td>
            <td className="px-6 py-4">
              <StatusBadge className={`rounded-full border px-3 py-1 text-xs font-semibold ${s.isActive ? "border-green-400 bg-green-50 text-green-600" : "border-gray-300 bg-gray-50 text-gray-500"}`}>{s.isActive ? "Active" : "Inactive"}</StatusBadge>
            </td>
            <td className="px-6 py-4">
              <BookingSwitch service={s} onToggle={() => onToggleBooking(s)}/>
            </td>
            <td className="px-6 py-4">
              <RowActionsMenu label={`Actions for ${s.name}`} editLabel="Edit service" active={s.isActive} onEdit={() => onEdit(s)} onToggleStatus={() => onToggleStatus(s)}/>
            </td>
          </tr>))}
      </tbody>
    </DataTable>);
}

// On: customers can pick this service when booking. Inactive services can never be booked.
function BookingSwitch({ service, onToggle }) {
    const on = service.showInBooking && service.isActive;
    return (<div className="flex items-center gap-2">
      <button type="button" role="switch" aria-checked={on} aria-label={`Show ${service.name} in booking`} disabled={!service.isActive} onClick={onToggle} className={`relative inline-flex h-6 w-11 flex-none items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-paw-blue/30 disabled:cursor-not-allowed disabled:opacity-50 ${on ? "bg-paw-blue" : "bg-gray-300"}`}>
        <span className={`inline-block size-5 rounded-full bg-white shadow transition-transform ${on ? "translate-x-5" : "translate-x-0.5"}`}/>
      </button>
      {!service.isActive && <span className="text-xs text-gray-400">Inactive</span>}
    </div>);
}
