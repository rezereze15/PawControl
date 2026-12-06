// One look for every search bar (same as the clerk Billings filters): 40px tall, 8px corners,
// grey border, blue focus. Pages pass only layout classes (width) through `className`.
// Placeholders follow one pattern: "Search by …".
const SEARCH_INPUT = 'h-10 rounded-lg border border-gray-300 bg-white pl-4 pr-9 text-sm text-[#1a0a3c] placeholder:text-gray-400 focus:border-paw-blue focus:outline-none';

export default function SearchField({ value, placeholder, className = 'w-full', onChange }) {
    return (<div className="relative">
      <svg className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
        <circle cx="11" cy="11" r="8"/>
        <path d="M21 21l-4.35-4.35" strokeLinecap="round"/>
      </svg>
      <input type="text" placeholder={placeholder} value={value} onChange={(event) => onChange(event.target.value)} className={`${SEARCH_INPUT} ${className}`}/>
    </div>);
}
