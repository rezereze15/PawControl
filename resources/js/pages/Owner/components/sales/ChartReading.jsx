/** A light bulb, in the same violet chip style as the Smart suggestions icons. */
const BULB = (<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d="M9 18h6M10 21h4"/>
    <path d="M12 3a6 6 0 0 0-3.6 10.8c.7.5 1.1 1.3 1.1 2.2h5c0-.9.4-1.7 1.1-2.2A6 6 0 0 0 12 3z"/>
  </svg>);

/**
 * "What this tells you" at the bottom of a Sales Reports chart: the sentences the server's
 * rules wrote from the numbers (App\Support\SalesReadings), then one line on how to read
 * the chart. Shows nothing when the rules have nothing to say (e.g. the first day of a period).
 */
export default function ChartReading({ readings = [], how, className = "" }) {
    if (readings.length === 0) return null;

    return (<div className={`flex flex-col gap-2 border-t border-[#efecf5] pt-3.5 ${className}`}>
      <h3 className="flex items-center gap-2 text-[13.5px] font-bold text-[#1a0a3c]">
        <span className="flex size-7 flex-none items-center justify-center rounded-lg bg-[#efeafc] text-[#4b2bb0]">{BULB}</span>
        What this tells you
      </h3>
      <ul className="flex flex-col gap-1.5 text-[13px] text-[#3d3553]">
        {readings.map((text) => (<li key={text} className="flex gap-2">
            <span className="mt-[0.55em] size-[5px] flex-none rounded-full bg-[#6250d6]" aria-hidden="true"/>
            <span>{text}</span>
          </li>))}
      </ul>
      <p className="text-xs text-gray-500"><span className="font-semibold text-gray-600">How to read it:</span> {how}</p>
    </div>);
}
