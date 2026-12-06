/** A small text button that opens another page of the dashboard: "Open Staff Activity →". */
export default function HomeLink({ onClick, className = "", children }) {
    return (<button type="button" onClick={onClick} className={`min-h-10 rounded-[10px] px-3 text-[13px] font-bold text-paw-blue transition-colors hover:bg-paw-blue-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-violet-300 ${className}`}>
      {children} <span aria-hidden="true">→</span>
    </button>);
}
