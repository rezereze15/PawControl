import { useState } from 'react';
import SearchField from '@/Components/SearchField';
import SupplyTable from '../components/SupplyTable';
import SupplyFormModal from '../components/SupplyFormModal';
import SupplyStatusModal from '../components/SupplyStatusModal';
import SupplyBatchFormModal from '../components/SupplyBatchFormModal';
import SupplyBatchesModal from '../components/SupplyBatchesModal';
import SupplyAdjustModal from '../components/SupplyAdjustModal';
import SupplyDisposeModal from '../components/SupplyDisposeModal';

const select = "rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-[#3b0f8c] focus:outline-none";

// The Status filter's choices beyond Active/Inactive, also used by the summary cards.
const STOCK_FILTERS = {
    "Low stock": (s) => s.isLowStock,
    "Expiring soon": (s) => s.isExpiringSoon,
    "Has expired stock": (s) => s.expiredQuantity > 0,
};

function AdminManageSupplies({ supplies = [], options = {} }) {
    const [search, setSearch] = useState("");
    const [category, setCategory] = useState("");
    // "" (all) | "Active" | "Inactive" | a key of STOCK_FILTERS
    const [statusFilter, setStatusFilter] = useState("");
    const counts = Object.fromEntries(Object.entries(STOCK_FILTERS).map(([name, test]) => [name, supplies.filter(test).length]));
    // Which window is open (only one at a time):
    //  { mode: "create" } | { mode: "edit", id } | { mode: "status", id }
    //  { mode: "addBatch", id?, returnTo? }   id: the supply picked from a row (none from the header button)
    //  { mode: "batches", id }
    //  { mode: "editBatch" | "adjust" | "dispose", id, batch }   these go back to the batches window
    const [dialog, setDialog] = useState(null);
    // Look the supply up by id so each window always shows the latest server data.
    const dialogSupply = dialog?.id ? supplies.find((s) => s.id === dialog.id) : null;
    const close = () => setDialog(null);
    const backToBatches = () => setDialog({ mode: "batches", id: dialog.id });
    const openBatches = (id) => setDialog({ mode: "batches", id });
    const addBatch = (id = null, returnTo = null) => setDialog({ mode: "addBatch", id, returnTo });

    // Filtering happens in the browser, like Manage Services.
    const query = search.trim().toLowerCase();
    const filtered = supplies.filter((s) => (!query || [s.name, s.description].some((f) => String(f ?? "").toLowerCase().includes(query)))
        && (!category || s.category === category)
        && (!statusFilter || (STOCK_FILTERS[statusFilter] ? STOCK_FILTERS[statusFilter](s) : (statusFilter === "Active") === s.isActive)));
    const toggleFilter = (name) => setStatusFilter((current) => (current === name ? "" : name));

    return (<div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-3xl font-extrabold text-[#1a0a3c]">Manage Medical Supplies</h1>
          <p className="mt-1 text-sm text-gray-500">Track the clinic's medical supplies, their batches and expiration dates</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="button" onClick={() => setDialog({ mode: "create" })} className="whitespace-nowrap rounded-lg border-2 border-[#1a0a3c] bg-white px-5 py-2 text-sm font-bold text-[#1a0a3c] transition-colors hover:bg-violet-50">
            + Add New Supply
          </button>
          <button type="button" onClick={() => addBatch()} disabled={supplies.length === 0} title={supplies.length === 0 ? "Add a supply first" : "Record a new delivery of a supply that already exists"} className="whitespace-nowrap rounded-lg bg-[#1a0a3c] px-5 py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#2d0a6e] disabled:cursor-not-allowed disabled:opacity-50">
            + Add Batch
          </button>
        </div>
      </div>

      <div className="flex items-start gap-3 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-sm text-[#1a0a3c]">
        <svg className="mt-0.5 h-5 w-5 flex-shrink-0 text-[#3b0f8c]" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01" strokeLinecap="round"/></svg>
        <p>
          <strong>Stock can't be typed in.</strong> It's the total of each supply's usable batches: it goes up when you add a batch,
          down when a vet uses it on a medical record, and an expired batch stops counting on its expiration date.
          To fix a wrong count, open <em>View batches</em> and use <em>Adjust</em>.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <FilterCard name="Low stock" count={counts["Low stock"]} note="At or below the reorder level" tone="orange" active={statusFilter === "Low stock"} onClick={toggleFilter}/>
        <FilterCard name="Expiring soon" count={counts["Expiring soon"]} note={`A batch expires within ${options.expiringSoonDays ?? 30} days`} tone="amber" active={statusFilter === "Expiring soon"} onClick={toggleFilter}/>
        <FilterCard name="Has expired stock" count={counts["Has expired stock"]} note="Not counted anymore: dispose of it" tone="red" active={statusFilter === "Has expired stock"} onClick={toggleFilter}/>
      </div>

      <div className="rounded-xl bg-white px-5 py-4 shadow-sm">
        <div className="flex flex-wrap items-end gap-4">
          <div className="min-w-[200px] flex-1">
            <label className="mb-1 block text-xs font-semibold text-gray-500">Search</label>
            <SearchField value={search} onChange={setSearch} placeholder="Search by name or description..." className="w-full"/>
          </div>
          <div>
            <label htmlFor="supply-category-filter" className="mb-1 block text-xs font-semibold text-gray-500">Category</label>
            <select id="supply-category-filter" value={category} onChange={(e) => setCategory(e.target.value)} className={select}>
              <option value="">All Categories</option>
              {(options.categories ?? []).map((c) => <option key={c} value={c}>{c}</option>)}
            </select>
          </div>
          <div>
            <label htmlFor="supply-status-filter" className="mb-1 block text-xs font-semibold text-gray-500">Status</label>
            <select id="supply-status-filter" value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className={select}>
              <option value="">All Status</option>
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
              {Object.keys(STOCK_FILTERS).map((name) => <option key={name} value={name}>{name} ({counts[name]})</option>)}
            </select>
          </div>
        </div>
      </div>

      {/* overflow-visible so the ⋮ menu isn't cut off on the last row. */}
      <div className="overflow-visible rounded-xl bg-white shadow-sm">
        <SupplyTable supplies={filtered} onEdit={(s) => setDialog({ mode: "edit", id: s.id })} onToggleStatus={(s) => setDialog({ mode: "status", id: s.id })} onAddBatch={(s) => addBatch(s.id)} onViewBatches={(s) => openBatches(s.id)}/>
      </div>
      <p className="text-sm text-gray-500">Showing {filtered.length} of {supplies.length} supplies</p>

      {dialog?.mode === "create" && <SupplyFormModal supplies={supplies} options={options} onClose={close}/>}
      {dialog?.mode === "edit" && dialogSupply && (<SupplyFormModal key={dialogSupply.id} supply={dialogSupply} supplies={supplies} options={options} onClose={close} onViewBatches={() => openBatches(dialogSupply.id)} onAddBatch={() => addBatch(dialogSupply.id, { mode: "edit", id: dialogSupply.id })}/>)}
      {dialog?.mode === "status" && dialogSupply && <SupplyStatusModal supply={dialogSupply} onClose={close}/>}

      {/* Cancel or save goes back to where the admin came from (the batches window or the edit form). */}
      {dialog?.mode === "addBatch" && <SupplyBatchFormModal supplies={supplies} supplyId={dialog.id} options={options} onClose={() => setDialog(dialog.returnTo)}/>}
      {dialog?.mode === "batches" && (<SupplyBatchesModal key={dialog.id} supplyId={dialog.id} onClose={close} onAddBatch={(id) => addBatch(id, { mode: "batches", id })} onEditBatch={(batch) => setDialog({ mode: "editBatch", id: dialog.id, batch })} onAdjust={(batch) => setDialog({ mode: "adjust", id: dialog.id, batch })} onDispose={(batch) => setDialog({ mode: "dispose", id: dialog.id, batch })}/>)}
      {dialog?.mode === "editBatch" && dialogSupply && <SupplyBatchFormModal supplies={supplies} supplyId={dialogSupply.id} batch={dialog.batch} options={options} onClose={backToBatches}/>}
      {dialog?.mode === "adjust" && dialogSupply && <SupplyAdjustModal supply={dialogSupply} batch={dialog.batch} options={options} onClose={backToBatches}/>}
      {dialog?.mode === "dispose" && dialogSupply && <SupplyDisposeModal supply={dialogSupply} batch={dialog.batch} onClose={backToBatches}/>}
    </div>);
}

/** A summary card that also filters the table (click again to clear). */
function FilterCard({ name, count, note, tone, active, onClick }) {
    const tones = {
        orange: { ring: "ring-orange-400", number: "text-orange-700", dot: "bg-orange-500" },
        amber: { ring: "ring-amber-400", number: "text-amber-700", dot: "bg-amber-500" },
        red: { ring: "ring-red-400", number: "text-red-700", dot: "bg-red-500" },
    }[tone];
    return (<button type="button" onClick={() => onClick(name)} aria-pressed={active} className={`flex items-center justify-between gap-3 rounded-xl bg-white px-5 py-4 text-left shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-violet-400 ${active ? `ring-2 ${tones.ring}` : ""}`}>
      <span>
        <span className="flex items-center gap-2 text-sm font-bold text-[#1a0a3c]">
          <span className={`h-2 w-2 rounded-full ${tones.dot}`} aria-hidden="true"/>
          {name}
        </span>
        <span className="mt-0.5 block text-xs text-gray-500">{active ? "Showing only these · click to clear" : note}</span>
      </span>
      <span className={`text-3xl font-extrabold ${count > 0 ? tones.number : "text-gray-300"}`}>{count}</span>
    </button>);
}
export default AdminManageSupplies;
