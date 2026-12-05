const timeLabel = (date) => date.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' });

/** "Updated 3:45 PM" + Refresh button used on the clerk's live lists (Appointments, Billings). */
export default function RefreshButton({ onClick, refreshing, updatedAt, label = 'Refresh' }) {
    return (<>
      <span className="mr-1 hidden text-xs text-gray-400 sm:inline" aria-live="polite">
        {refreshing ? 'Refreshing…' : `Updated ${timeLabel(updatedAt)}`}
      </span>
      <button type="button" onClick={onClick} disabled={refreshing} aria-label={label} title={`Refresh (updated ${timeLabel(updatedAt)})`} className="inline-flex items-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-paw-blue shadow-sm transition hover:border-paw-blue hover:bg-paw-blue-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-300 disabled:cursor-wait disabled:opacity-70">
        <svg className={`h-4 w-4 ${refreshing ? 'animate-spin motion-reduce:animate-none' : ''}`} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true">
          <path d="M20 11a8 8 0 0 0-14.7-4.4M4 4v4h4M4 13a8 8 0 0 0 14.7 4.4M20 20v-4h-4" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>
        Refresh
      </button>
    </>);
}
