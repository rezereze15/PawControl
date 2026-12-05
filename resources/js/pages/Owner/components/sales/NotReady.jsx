/** "Not enough history yet": what a forecast still needs, and when it will be ready. */
export default function NotReady({ title, children }) {
    return (<div className="flex items-start gap-3 rounded-xl border border-dashed border-[#cfc6e6] bg-[#faf9fd] p-4">
      <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-paw-blue-soft text-paw-blue-dark">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
      </span>
      <div className="min-w-0">
        <p className="text-sm font-bold text-[#1a0a3c]">{title}</p>
        <p className="mt-1 text-sm text-gray-600">{children}</p>
      </div>
    </div>);
}
