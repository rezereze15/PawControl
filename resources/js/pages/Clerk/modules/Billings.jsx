import { useCallback, useEffect, useMemo, useState } from 'react';
import { router, usePoll } from '@inertiajs/react';
import SearchField from '@/Components/SearchField';
import Skeleton from '@/Components/Skeleton';
import RefreshButton from '../components/RefreshButton';
import DataTable from '@/Components/DataTable';
import StatusBadge from '@/Components/StatusBadge';
import TablePagination, { paginate } from '@/Components/TablePagination';
import { PetAvatar } from '../../shared/dashboard/PetAvatar';
import BillingReceiptModal, { billingTotals, vetDisplayName } from '../components/BillingReceiptModal';

const PAGE_SIZE = 5;
/** How often the list quietly checks for new bills while this screen is open. */
const POLL_MS = 30_000;
/** Only the billings are fetched again: the rest of the dashboard stays as it is. */
const REFRESH = { only: ['billings'], preserveScroll: true, preserveState: true };

/** Placeholder rows shown while a manual refresh is loading. */
function SkeletonRows({ count = PAGE_SIZE }) {
    return Array.from({ length: count }, (_, i) => (<tr key={i}>
        <td className="px-5 py-4">
          <div className="flex items-center gap-3">
            <Skeleton className="size-8 flex-none rounded-full"/>
            <div><Skeleton className="h-3.5 w-20"/><Skeleton className="mt-1.5 h-3 w-14"/></div>
          </div>
        </td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-24"/></td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-20"/></td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-16"/></td>
        <td className="px-5 py-4"><Skeleton className="h-6 w-20 rounded-full"/></td>
        <td className="px-5 py-4"><Skeleton className="h-3.5 w-24"/></td>
        <td className="px-5 py-4"><Skeleton className="h-8 w-16 rounded-lg"/></td>
      </tr>));
}

const LAST_VISIT_RANGES = [
    { id: 'all', label: 'All Time', days: null },
    { id: '7', label: 'Last 7 Days', days: 7 },
    { id: '30', label: 'Last 30 Days', days: 30 },
    { id: '90', label: 'Last 3 Months', days: 90 },
];

// Badge colours per billed item type; anything else gets the neutral style.
const TYPE_BADGE = {
    Vaccination: 'border-amber-300 bg-amber-50 text-amber-500',
    Surgery: 'border-violet-500 bg-violet-100 text-violet-800',
    Consultation: 'border-sky-300 bg-sky-50 text-sky-700',
    Grooming: 'border-teal-300 bg-teal-50 text-teal-700',
};

const STATUS_TEXT = {
    Unpaid: 'text-red-500',
    'Partially Paid': 'text-amber-600',
    Paid: 'text-green-600',
};

const peso = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });

const uniqueSorted = (values) => [...new Set(values.filter(Boolean))].sort();

// YYYY-MM-DD for "n days ago", in local time to match the lastVisit dates.
function daysAgo(days) {
    const date = new Date();
    date.setDate(date.getDate() - days);
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

function SelectField({ label, value, onChange, children }) {
    return (<label className="flex flex-col gap-1.5">
      <span className="text-xs text-gray-500">{label}</span>
      <div className="relative">
        <select value={value} onChange={(event) => onChange(event.target.value)} className="h-10 w-full min-w-[150px] appearance-none rounded-lg border border-gray-300 bg-white pl-3 pr-9 text-sm text-[#1a0a3c] focus:border-paw-blue focus:outline-none">
          {children}
        </select>
        <svg className="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <path d="M6 9l6 6 6-6" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>
      </div>
    </label>);
}

// Outlined "View" button: opens the billing details in one click.
function ViewButton({ bill, onView }) {
    return (<button type="button" onClick={onView} aria-label={`View ${bill.pet}'s billing`} className="rounded-lg border border-paw-blue px-3 py-1.5 text-xs font-semibold text-paw-blue transition-colors hover:bg-paw-blue-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-paw-blue/40 focus-visible:ring-offset-2">View</button>);
}

/**
 * Upcoming billed items for pets, from the database: a bill is created automatically
 * when a vet marks a visit as completed, priced from the services and supplies used.
 * "Mark as Paid" on the receipt settles it; the row then shows Paid.
 */
export function ClerkBillings({ billings = [] }) {
    const [search, setSearch] = useState('');
    const [species, setSpecies] = useState('All');
    const [status, setStatus] = useState('All');
    const [lastVisit, setLastVisit] = useState('all');
    const [type, setType] = useState('All');
    const [showMore, setShowMore] = useState(false);
    const [page, setPage] = useState(1);
    const [selectedId, setSelectedId] = useState(null);
    const [refreshing, setRefreshing] = useState(false);
    const [updatedAt, setUpdatedAt] = useState(() => new Date());

    // Background refresh so newly completed visits show up without reloading the page.
    // Paused while a receipt is open so the clerk's edits on it aren't disturbed.
    const { start, stop } = usePoll(POLL_MS, { ...REFRESH, onSuccess: () => setUpdatedAt(new Date()) });
    useEffect(() => {
        if (selectedId == null) start();
        else stop();
    }, [selectedId, start, stop]);

    // Manual refresh: shows skeleton rows until the new list arrives.
    const refresh = () => {
        if (refreshing) return;
        router.reload({
            ...REFRESH,
            onStart: () => setRefreshing(true),
            onSuccess: () => setUpdatedAt(new Date()),
            onFinish: () => setRefreshing(false),
        });
    };

    const speciesOptions = useMemo(() => uniqueSorted(billings.map((b) => b.species)), [billings]);
    const statusOptions = useMemo(() => uniqueSorted(billings.map((b) => b.status)), [billings]);
    const typeOptions = useMemo(() => uniqueSorted(billings.map((b) => b.type)), [billings]);

    const query = search.trim().toLowerCase();
    const rangeDays = LAST_VISIT_RANGES.find((r) => r.id === lastVisit)?.days;
    const since = rangeDays ? daysAgo(rangeDays) : null;

    const filtered = billings.filter((b) => {
        const matchSearch = !query || [b.pet, b.owner, b.email, b.phone, b.type, b.veterinarian, b.species, b.breed]
            .some((field) => String(field ?? '').toLowerCase().includes(query));
        return matchSearch
            && (species === 'All' || b.species === species)
            && (status === 'All' || b.status === status)
            && (type === 'All' || b.type === type)
            && (!since || (b.lastVisit && b.lastVisit >= since));
    });

    const { currentPage, pageCount, rows } = paginate(filtered, page, PAGE_SIZE);

    // Any filter change sends the user back to the first page.
    const withReset = (setter) => (value) => {
        setter(value);
        setPage(1);
    };

    const resetFilters = () => {
        setSearch('');
        setSpecies('All');
        setStatus('All');
        setLastVisit('all');
        setType('All');
        setPage(1);
    };

    const selected = billings.find((b) => b.id === selectedId) ?? null;
    const closeReceipt = useCallback(() => setSelectedId(null), []);

    return (<div className="paw-billings-view paw-appointments-view flex flex-col gap-6">
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 className="text-3xl font-extrabold text-[#1a0a3c]">Upcoming Billings</h1>
          <p className="mt-1 text-sm text-gray-500">A list of all upcoming billed items for pets.</p>
        </div>
        <div className="flex items-center gap-2">
          <RefreshButton onClick={refresh} refreshing={refreshing} updatedAt={updatedAt} label="Refresh billings"/>
        </div>
      </div>

      <div className="rounded-2xl bg-white px-6 py-5 shadow-sm">
        <div className="flex flex-wrap items-end gap-4">
          <label className="flex min-w-[240px] flex-1 flex-col gap-1.5">
            <span className="text-xs text-gray-500">Search</span>
            <SearchField value={search} onChange={withReset(setSearch)} placeholder="Search by pet name, owner, services, veterinarian..." className="h-10 w-full rounded-lg border border-gray-300 pl-3 pr-9 text-sm focus:border-paw-blue focus:outline-none"/>
          </label>
          <SelectField label="Species" value={species} onChange={withReset(setSpecies)}>
            <option value="All">All Species</option>
            {speciesOptions.map((s) => <option key={s} value={s}>{s}</option>)}
          </SelectField>
          <SelectField label="Status" value={status} onChange={withReset(setStatus)}>
            <option value="All">All Status</option>
            {statusOptions.map((s) => <option key={s} value={s}>{s}</option>)}
          </SelectField>
          <SelectField label="Last Visit" value={lastVisit} onChange={withReset(setLastVisit)}>
            {LAST_VISIT_RANGES.map((r) => <option key={r.id} value={r.id}>{r.label}</option>)}
          </SelectField>
          <button type="button" onClick={() => setShowMore((open) => !open)} aria-expanded={showMore} className={`flex h-10 items-center gap-2 rounded-lg border px-4 text-sm transition ${showMore ? 'border-paw-blue bg-paw-blue-soft text-paw-blue' : 'border-gray-300 text-[#1a0a3c] hover:bg-gray-50'}`}>
            <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12" strokeLinecap="round"/>
              <circle cx="16" cy="6" r="2"/>
              <circle cx="10" cy="12" r="2"/>
              <circle cx="18" cy="18" r="2"/>
            </svg>
            Filters
          </button>
          <button type="button" onClick={resetFilters} className="flex h-10 items-center gap-1.5 px-2 text-sm font-medium text-paw-blue transition hover:text-paw-blue-dark">
            <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <path d="M21 12a9 9 0 1 1-3-6.7L21 8" strokeLinecap="round" strokeLinejoin="round"/>
              <path d="M21 3v5h-5" strokeLinecap="round" strokeLinejoin="round"/>
            </svg>
            Reset
          </button>
        </div>
        {showMore && (<div className="paw-reveal mt-4 flex flex-wrap gap-4 border-t border-gray-100 pt-4">
            <SelectField label="Type" value={type} onChange={withReset(setType)}>
              <option value="All">All Types</option>
              {typeOptions.map((t) => <option key={t} value={t}>{t}</option>)}
            </SelectField>
          </div>)}
      </div>

      <div className="paw-list-card bg-white rounded-xl shadow-sm overflow-visible">
        <DataTable className="w-full text-sm">
          <thead>
            <tr className="border-b border-gray-100">
              {['Pet Info', 'Owner', 'Species/Breed', 'Amount', 'Type', 'Veterinarian', 'Actions'].map((h) => (<th key={h} className="px-5 py-4 text-left font-bold text-[#1a0a3c]">
                  {h}
                </th>))}
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-100" aria-busy={refreshing}>
            {refreshing && <SkeletonRows/>}
            {!refreshing && rows.length === 0 && (<tr>
                <td colSpan={7} className="px-5 py-12 text-center text-sm text-gray-400">
                  {billings.length === 0 ? 'No upcoming billings yet.' : 'No billings match these filters.'}
                </td>
              </tr>)}
            {!refreshing && rows.map((b) => (<tr key={b.id} className="hover:bg-gray-50 transition-colors">
                <td className="px-5 py-4">
                  <div className="flex items-center gap-3">
                    <PetAvatar name={b.pet} photo={b.photo} size="sm"/>
                    <div>
                      <p className="font-bold text-[#1a0a3c]">{b.pet}</p>
                      <p className="text-gray-400 text-xs">ID-{String(b.petId).padStart(4, '0')}</p>
                    </div>
                  </div>
                </td>
                <td className="px-5 py-4">
                  <p className="font-semibold text-[#1a0a3c] text-sm">{b.owner}</p>
                  {b.email && <p className="text-gray-400 text-xs">{b.email}</p>}
                  {b.phone && <p className="text-gray-400 text-xs">{b.phone}</p>}
                </td>
                <td className="px-5 py-4 text-gray-600">
                  <p>{b.species ?? '—'}</p>
                  {b.breed && <p className="text-gray-400 text-xs">{b.breed}</p>}
                </td>
                <td className="px-5 py-4">
                  <p className="font-semibold text-[#1a0a3c]">{peso.format(billingTotals(b).total)}</p>
                  {b.status && <p className={`text-xs font-semibold ${STATUS_TEXT[b.status] ?? 'text-gray-400'}`}>{b.status}</p>}
                </td>
                <td className="px-5 py-4">
                  <StatusBadge className={`px-3 py-1 rounded-full text-xs font-semibold border ${TYPE_BADGE[b.type] ?? 'border-gray-300 bg-gray-50 text-gray-600'}`}>
                    {b.type}
                  </StatusBadge>
                </td>
                <td className="px-5 py-4 text-gray-600">{vetDisplayName(b.veterinarian)}</td>
                <td className="px-5 py-4">
                  <ViewButton bill={b} onView={() => setSelectedId(b.id)}/>
                </td>
              </tr>))}
          </tbody>
        </DataTable>
        <TablePagination page={currentPage} pageCount={pageCount} pageSize={PAGE_SIZE} total={filtered.length} onPageChange={setPage}/>
      </div>

      {selected && (<BillingReceiptModal key={selected.id} bill={selected} onClose={closeReceipt}/>)}
    </div>);
}

export default ClerkBillings;
