import FilterIcon from '@/Components/FilterIcon';

/**
 * The "Filters" toggle used on every list page (same look as the clerk's Upcoming Billings):
 * 40px tall, 8px corners, light blue while its panel is open, and an optional badge showing
 * how many extra filters are active. `className` is for layout only (e.g. width).
 */
export default function FilterButton({ open, onClick, count = 0, className = '' }) {
    return (<button type="button" onClick={onClick} aria-expanded={open} className={`flex h-10 items-center justify-center gap-2 rounded-lg border px-4 text-sm transition ${open ? 'border-paw-blue bg-paw-blue-soft text-paw-blue' : 'border-gray-300 bg-white text-[#1a0a3c] hover:bg-gray-50'} ${className}`}>
      <FilterIcon/>
      Filters
      {count > 0 && <span className="grid h-5 min-w-5 place-items-center rounded-full bg-paw-blue px-1.5 text-[10px] font-bold text-white">{count}</span>}
    </button>);
}
