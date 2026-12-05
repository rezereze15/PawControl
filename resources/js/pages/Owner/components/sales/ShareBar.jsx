import { CARD, share } from "./salesFormat";

/**
 * One whole split into parts: a thin bar, then a list with each part's name, count and
 * share. The list carries every number, so the colours are never the only clue.
 *
 * parts: [{ key, label, value, color }]
 */
export default function ShareBar({ title, subtitle, parts, note, emptyText }) {
    const total = parts.reduce((sum, part) => sum + part.value, 0);
    const describe = (part) => `${part.label}: ${part.value} (${share(part.value, total)}%)`;

    return (<section className={`${CARD} flex min-w-0 flex-col gap-3.5`}>
      <div>
        <h2 className="text-base font-bold text-[#1a0a3c]">{title}</h2>
        <p className="mt-1 text-xs text-gray-500">{subtitle}</p>
      </div>

      {total === 0 ? (<p className="rounded-xl bg-[#f7f5fc] px-4 py-6 text-center text-sm text-gray-500">{emptyText}</p>) : (<>
          {/* Parts at zero draw nothing; a 2px gap separates the others. */}
          <div role="img" aria-label={parts.map(describe).join(", ")} className="flex h-2 gap-[2px]">
            {parts.filter((part) => part.value > 0).map((part) => (<div key={part.key} title={describe(part)} className="rounded-full" style={{ flex: `${part.value} 1 0`, background: part.color }}/>))}
          </div>

          <ul className="flex flex-col gap-2 text-[13px]">
            {parts.map((part) => (<li key={part.key} className="flex items-center gap-2.5">
                <span className="size-2.5 shrink-0 rounded-[3px]" style={{ background: part.color }} aria-hidden="true"/>
                <span className="min-w-0 flex-1 text-gray-700">{part.label}</span>
                <span className="font-bold text-[#1a0a3c] tabular-nums">{part.value}</span>
                <span className="w-10 text-right text-gray-500 tabular-nums">{share(part.value, total)}%</span>
              </li>))}
          </ul>

          {note && <p className="text-[13px] text-gray-700">{note}</p>}
        </>)}
    </section>);
}
