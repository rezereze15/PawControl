import Skeleton from "@/Components/Skeleton";
import BusyHours from "./BusyHours";
import RankedBars from "./RankedBars";
import ShareBar from "./ShareBar";
import { CARD, doctor, peso, share } from "./salesFormat";

// Fixed colour order (checked for colour-blind readers); "Other animals" is gray.
const COLORS = ["#6250d6", "#eb6834", "#1baf7a", "#f2a600", "#ee7fac"];
const OTHER_COLOR = "#a39db3";
// Colours follow the animal, not its rank: dogs stay purple and cats orange in every period.
const SPECIES_COLOR = { Dog: 0, Cat: 1 };
const OTHER_SPECIES = "Other animals";

const visitsLabel = (count) => `${count} ${count === 1 ? "visit" : "visits"}`;
const petsLabel = (count) => `${count} ${count === 1 ? "pet" : "pets"}`;

function speciesParts(species) {
    const taken = new Set(species.map((row) => SPECIES_COLOR[row.name]));
    const free = COLORS.map((_, slot) => slot).filter((slot) => !taken.has(slot));

    return species.map((row) => {
        const slot = row.name === OTHER_SPECIES ? null : (SPECIES_COLOR[row.name] ?? free.shift());
        return { key: row.name, label: row.name, value: row.visits, color: slot == null ? OTHER_COLOR : COLORS[slot] };
    });
}

function vetDetail(vet) {
    if (vet.visits === 0 && vet.revenue === 0) return "No visits";
    return [visitsLabel(vet.visits), vet.averageBill > 0 && `avg ${peso(vet.averageBill)} a bill`].filter(Boolean).join(" · ");
}

/** Clinic insights tab of the Sales Reports (App\Support\SalesInsights). */
export default function InsightsTab({ report }) {
    const { visits, busyHours, vets, species, patients } = report.insights;

    return (<>
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div className="min-w-0 lg:col-span-2"><BusyHours busyHours={busyHours} visits={visits} rangeLabel={report.rangeLabel}/></div>
        <RankedBars title="Vet performance" subtitle="Visits completed and money collected in this period" rows={vets.map((vet) => ({ key: vet.id, name: doctor(vet.name), value: vet.revenue, label: peso(vet.revenue), detail: vetDetail(vet) }))} emptyText="No veterinarian accounts yet."/>
      </div>

      <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
        <ShareBar title="Patients by species" subtitle={`${visitsLabel(visits)} completed in this period`} parts={speciesParts(species)} emptyText="No completed visits in this period yet."/>
        <ShareBar title="New vs returning patients" subtitle={`${petsLabel(patients.pets)} seen in this period`} parts={[
            { key: "returning", label: "Returning (visited before)", value: patients.returning, color: COLORS[0] },
            { key: "new", label: "New (first visit)", value: patients.new, color: COLORS[1] },
        ]} note={patients.pets > 0 && `${patients.returning} of ${petsLabel(patients.pets)} had visited before (${share(patients.returning, patients.pets)}%).`} emptyText="No pets seen in this period yet."/>
      </div>
    </>);
}

/** Placeholder in the tab's shape while another period loads. */
export function InsightsSkeleton() {
    return (<>
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div className={`${CARD} flex min-w-0 flex-col gap-4 lg:col-span-2`}>
          <Skeleton className="h-4 w-44"/>
          <Skeleton className="h-60 w-full rounded-xl"/>
        </div>
        <div className={`${CARD} flex flex-col gap-4`}>
          <Skeleton className="h-4 w-32"/>
          {["w-4/5", "w-3/5", "w-2/5"].map((width) => (<div key={width} className="flex flex-col gap-1.5">
              <Skeleton className="h-3 w-32"/>
              <Skeleton className={`h-3.5 ${width}`}/>
            </div>))}
        </div>
      </div>
      <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
        {[0, 1].map((box) => (<div key={box} className={`${CARD} flex flex-col gap-3.5`}>
            <Skeleton className="h-4 w-40"/>
            <Skeleton className="h-2 w-full"/>
            {[0, 1, 2].map((row) => <Skeleton key={row} className="h-3.5 w-full"/>)}
          </div>))}
      </div>
    </>);
}
