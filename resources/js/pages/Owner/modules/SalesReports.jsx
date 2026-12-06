import { useState } from "react";
import { router } from "@inertiajs/react";
import KpiCards from "../components/sales/KpiCards";
import RevenueChart from "../components/sales/RevenueChart";
import MoneyMix from "../components/sales/MoneyMix";
import LatestPayments from "../components/sales/LatestPayments";
import { CARD } from "../components/sales/salesFormat";
import Skeleton from "@/Components/Skeleton";
import ServicesTab, { ServicesSkeleton } from "../components/sales/ServicesTab";
import ForecastsTab from "../components/sales/ForecastsTab";
import InsightsTab, { InsightsSkeleton } from "../components/sales/InsightsTab";
import SmartSuggestions from "../components/sales/SmartSuggestions";

const PERIODS = [
    { id: "week", label: "This week" },
    { id: "month", label: "This month" },
    { id: "year", label: "This year" },
];

const TABS = [
    { id: "overview", label: "Overview" },
    { id: "services", label: "Services & supplies" },
    { id: "forecasts", label: "Forecasts" },
    { id: "insights", label: "Clinic insights" },
];

/** Placeholder in the overview's shape while another period loads. */
function OverviewSkeleton() {
    return (<>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {[0, 1, 2, 3].map((i) => (<div key={i} className={`${CARD} flex flex-col gap-3`}>
            <Skeleton className="h-3.5 w-24"/>
            <Skeleton className="h-7 w-32"/>
            <Skeleton className="h-3 w-20"/>
          </div>))}
      </div>
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div className={`${CARD} flex min-w-0 flex-col gap-4 lg:col-span-2`}>
          <Skeleton className="h-4 w-36"/>
          <Skeleton className="h-56 w-full rounded-xl"/>
        </div>
        <div className={`${CARD} flex flex-col items-center gap-4`}>
          <Skeleton className="h-4 w-28 self-start"/>
          <Skeleton className="size-40 rounded-full"/>
          <div className="flex w-full flex-col gap-2">
            {[0, 1, 2].map((i) => <Skeleton key={i} className="h-3 w-full"/>)}
          </div>
        </div>
      </div>
      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div className={`${CARD} flex flex-col gap-4 lg:col-span-2`}>
          <Skeleton className="h-4 w-40"/>
          {[0, 1, 2].map((i) => (<div key={i} className="flex items-start gap-3">
              <Skeleton className="size-9 flex-none rounded-[10px]"/>
              <div className="flex flex-1 flex-col gap-1.5">
                <Skeleton className="h-3.5 w-4/5"/>
                <Skeleton className="h-3 w-3/5"/>
              </div>
            </div>))}
        </div>
        <div className={`${CARD} flex flex-col gap-4`}>
          <Skeleton className="h-4 w-32"/>
          {[0, 1, 2, 3].map((i) => (<div key={i} className="flex items-start justify-between gap-3">
              <div className="flex flex-1 flex-col gap-1.5">
                <Skeleton className="h-3.5 w-1/2"/>
                <Skeleton className="h-3 w-3/4"/>
              </div>
              <Skeleton className="h-4 w-14"/>
            </div>))}
        </div>
      </div>
    </>);
}

/**
 * Clinic owner: Sales Reports, built from the real bills (DashboardController →
 * App\Support\SalesReport). Switching the period asks the server for only the new
 * salesReport prop (an Inertia partial reload); the rest of the page stays as it is.
 */
export default function SalesReports({ report }) {
    const [tab, setTab] = useState("overview");
    const [loadingPeriod, setLoadingPeriod] = useState(null);

    if (!report) {
        return <p className="text-sm text-gray-500">The sales report could not be loaded. Refresh the page to try again.</p>;
    }

    const shownPeriod = loadingPeriod ?? report.period;
    const changePeriod = (period) => {
        if (period === report.period || loadingPeriod) return;
        router.reload({
            only: ["salesReport"],
            data: { period },
            onStart: () => setLoadingPeriod(period),
            onFinish: () => setLoadingPeriod(null),
        });
    };

    return (<div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-4">
        <div className="min-w-0">
          <h1 className="text-3xl font-extrabold text-[#1a0a3c]">Sales Reports</h1>
          <p className="mt-1 text-sm text-gray-500">
            {report.rangeLabel}
            {report.change.revenue !== null && ` · compared with ${report.compareLabel}`}
          </p>
        </div>
        <div role="group" aria-label="Report period" className="flex flex-wrap gap-1 rounded-2xl border border-[#e3ddf2] bg-white p-1">
          {PERIODS.map((item) => {
              const pressed = shownPeriod === item.id;
              return (<button key={item.id} type="button" aria-pressed={pressed} onClick={() => changePeriod(item.id)} disabled={Boolean(loadingPeriod)} className={`min-h-10 rounded-xl px-4 text-[13px] font-bold transition-colors disabled:cursor-wait ${pressed ? "bg-paw-blue text-white" : "text-[#3d3553] hover:bg-paw-blue-soft"}`}>
                  {item.label}
                </button>);
          })}
        </div>
      </div>

      <div role="group" aria-label="Report sections" className="flex flex-wrap gap-1 border-b border-[#e3ddf2]">
        {TABS.map((item) => {
            const pressed = tab === item.id;
            return (<button key={item.id} type="button" aria-pressed={pressed} onClick={() => setTab(item.id)} className={`-mb-px min-h-11 border-b-[3px] px-3.5 text-sm transition-colors ${pressed ? "border-paw-blue font-bold text-paw-blue" : "border-transparent font-semibold text-gray-500 hover:text-paw-blue"}`}>
                {item.label}
              </button>);
        })}
      </div>

      <div aria-busy={Boolean(loadingPeriod)} className="flex flex-col gap-5">
        {loadingPeriod && <p className="sr-only" role="status">Loading the report…</p>}
        {tab === "overview" && loadingPeriod && <OverviewSkeleton/>}
        {tab === "overview" && !loadingPeriod && (<>
            <KpiCards report={report}/>
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
              <div className="min-w-0 lg:col-span-2"><RevenueChart report={report}/></div>
              <MoneyMix report={report}/>
            </div>
            {/* Same 2 + 1 split as the charts above, so Latest payments lines up under the money mix. */}
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
              <div className="grid min-w-0 lg:col-span-2"><SmartSuggestions suggestions={report.suggestions} hasData={report.totals.bills > 0 || report.insights.visits > 0}/></div>
              <LatestPayments payments={report.latestPayments}/>
            </div>
          </>)}

        {tab === "services" && (loadingPeriod ? <ServicesSkeleton/> : <ServicesTab report={report}/>)}
        {/* Forecasts don't depend on the period, so they stay on screen while it reloads. */}
        {tab === "forecasts" && <ForecastsTab forecast={report.forecast}/>}
        {tab === "insights" && (loadingPeriod ? <InsightsSkeleton/> : <InsightsTab report={report}/>)}
      </div>
    </div>);
}
