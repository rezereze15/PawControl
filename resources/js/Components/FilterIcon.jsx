/** "Sliders" icon used on every Filters button (first designed for the clerk's Upcoming Billings). */
export default function FilterIcon({ className = 'h-4 w-4' }) {
    return (<svg className={className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
      <path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12" strokeLinecap="round"/>
      <circle cx="16" cy="6" r="2"/>
      <circle cx="10" cy="12" r="2"/>
      <circle cx="18" cy="18" r="2"/>
    </svg>);
}
