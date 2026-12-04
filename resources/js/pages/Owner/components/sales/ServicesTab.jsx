import Skeleton from "@/Components/Skeleton";
import RankedBars from "./RankedBars";
import SuppliesUsedTable from "./SuppliesUsedTable";
import { CARD, peso } from "./salesFormat";

const visitsLabel = (visits) => `${visits} ${visits === 1 ? "visit" : "visits"}`;

/** One sentence comparing the most used service with the one that earns the most. */
function insight(mostUsed, revenue) {
    const used = mostUsed[0];
    const earner = revenue[0];
    if (!used || !earner) return null;
    if (used.name === earner.name) {
        return <><strong>{used.name}</strong> is both the most used service ({visitsLabel(used.visits)}) and the one that earns the most ({peso(earner.amount)}).</>;
    }
    return <><strong>{used.name}</strong> is used the most ({visitsLabel(used.visits)}), but <strong>{earner.name}</strong> earns the most ({peso(earner.amount)}).</>;
}

/** Services & supplies tab of the Sales Reports. */
export default function ServicesTab({ report }) {
    const { mostUsed, revenue } = report.services;
    const note = insight(mostUsed, revenue);

    return (<>
      {note && (<p className="flex items-start gap-3 rounded-2xl bg-paw-blue-soft px-4 py-3.5 text-sm text-paw-blue-dark">
          <svg className="mt-0.5 h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M9 18h6"/><path d="M10 22h4"/><path d="M12 2a7 7 0 0 0-4 12.7V16h8v-1.3A7 7 0 0 0 12 2z"/>
          </svg>
          <span>{note}</span>
        </p>)}

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <RankedBars title="Most used services" subtitle="Visits completed in this period, per service the vet gave" rows={mostUsed.map((row) => ({ name: row.name, value: row.visits, label: visitsLabel(row.visits) }))} emptyText="No visits completed in this period yet."/>
        <RankedBars title="Revenue by service" subtitle="Service lines on bills paid in this period. Discounts and down payments apply to whole bills, so these can add up to more than Revenue." rows={revenue.map((row) => ({ name: row.name, value: row.amount, label: peso(row.amount) }))} emptyText="No service lines on paid bills in this period yet."/>
      </div>

      <SuppliesUsedTable supplies={report.supplies}/>
    </>);
}

/** Placeholder in the tab's shape while another period loads. */
export function ServicesSkeleton() {
    return (<>
      <Skeleton className="h-12 w-full rounded-2xl"/>
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
        {[0, 1].map((box) => (<div key={box} className={`${CARD} flex flex-col gap-4`}>
            <Skeleton className="h-4 w-40"/>
            {["w-4/5", "w-3/5", "w-2/5", "w-1/4"].map((width) => (<div key={width} className="flex flex-col gap-1.5">
                <Skeleton className="h-3 w-32"/>
                <Skeleton className={`h-3.5 ${width}`}/>
              </div>))}
          </div>))}
      </div>
      <div className={`${CARD} flex flex-col gap-3`}>
        <Skeleton className="h-4 w-32"/>
        {[0, 1, 2, 3].map((row) => <Skeleton key={row} className="h-4 w-full"/>)}
      </div>
    </>);
}
