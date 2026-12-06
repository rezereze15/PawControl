import { useState } from "react";
import { router, usePoll } from "@inertiajs/react";
import RefreshButton from "../../Clerk/components/RefreshButton";
import { ChangePill, KpiCard } from "./sales/KpiCards";
import RankedBars from "./sales/RankedBars";
import { peso } from "./sales/salesFormat";
import AttentionList from "./home/AttentionList";
import MoneyChart from "./home/MoneyChart";
import TodayAtClinic from "./home/TodayAtClinic";
import TeamToday from "./home/TeamToday";
import RecentPayments from "./home/RecentPayments";
import { greeting, longDate, plural } from "./home/homeFormat";

/** How often Home quietly fetches fresh numbers while it is open. */
const POLL_MS = 30_000;
/** Only Home's numbers, plus the amendments behind the sidebar badge so both stay in step. */
const REFRESH = { only: ["ownerHome", "recordAmendments"], preserveScroll: true, preserveState: true };

/**
 * Clinic owner → Home: today's picture of the clinic, from the real data
 * (DashboardController::ownerProps → App\Support\OwnerHome). Problems first, then the
 * money, today's visits and who did what. It refreshes itself every 30 seconds.
 *
 * `home` is the ownerHome prop; `onNavigate(section)` opens another page of the dashboard.
 */
export default function OwnerHomeSection({ username, home, onNavigate }) {
    const [refreshing, setRefreshing] = useState(false);
    const [updatedAt, setUpdatedAt] = useState(() => new Date());

    // Silent background refresh; Inertia pauses it while the browser tab is hidden.
    usePoll(POLL_MS, { ...REFRESH, onSuccess: () => setUpdatedAt(new Date()) }, { autoStart: Boolean(home) });

    // The Refresh button: spins until the new numbers arrive.
    const refresh = () => {
        if (refreshing) return;
        router.reload({
            ...REFRESH,
            onStart: () => setRefreshing(true),
            onSuccess: () => setUpdatedAt(new Date()),
            onFinish: () => setRefreshing(false),
        });
    };

    if (!home) {
        return <p className="text-sm text-gray-500">Home could not be loaded. Refresh the page to try again.</p>;
    }

    const open = (section) => () => onNavigate?.(section);
    const { collectedToday, month, visits, unpaid } = home;

    return (<div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="min-w-0">
          <p className="text-sm font-semibold text-gray-500">{longDate(home.today)}</p>
          <h1 className="mt-1 text-3xl font-extrabold text-[#1a0a3c]">{greeting(home.updatedAt)}, {username}!</h1>
          <p className="mt-1 text-sm text-gray-500">Here&apos;s how the clinic is doing today.</p>
        </div>
        <div className="flex items-center gap-2">
          <RefreshButton onClick={refresh} refreshing={refreshing} updatedAt={updatedAt} label="Refresh home"/>
        </div>
      </div>

      <AttentionList home={home} onOpenAmendments={open("amendments")}/>

      {/* The four figures. Money follows the Sales Reports rules, so both pages always agree. */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard label="Collected today" value={peso(collectedToday.revenue)}>
          <span>{collectedToday.bills > 0 ? `${plural(collectedToday.bills, "payment")} so far` : "No payments yet today"}</span>
        </KpiCard>
        <KpiCard label="This month so far" value={peso(month.revenue)}>
          {month.change === null
            ? <span>No bills last month to compare with</span>
            : <><ChangePill value={month.change}/><span>vs {month.compareLabel}</span></>}
        </KpiCard>
        <KpiCard label="Visits today" value={visits.total.toLocaleString()}>
          <span>{visits.total === 0 ? "None booked today" : `${visits.byStatus.Completed ?? 0} Completed so far`}</span>
        </KpiCard>
        <KpiCard label="Unpaid balance" value={peso(unpaid.amount)} note="Right now">
          {unpaid.bills === 0 ? (<span className="font-semibold text-[#0a6b2c]">Every bill is paid</span>) : (<>
              {unpaid.olderThanWeek > 0 && (<span className="rounded-full bg-[#fff4e0] px-2 py-0.5 font-bold text-[#8a4b00]">{unpaid.olderThanWeek} need a follow-up</span>)}
              <span>{plural(unpaid.bills, "bill")} in all</span>
            </>)}
        </KpiCard>
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div className="min-w-0 lg:col-span-2"><MoneyChart days={home.chart} onOpenSales={open("sales")}/></div>
        <TodayAtClinic visits={visits} onOpenRecords={open("records")}/>
      </div>

      <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <RankedBars title="Top services this month" subtitle={`Money earned per service, ${month.rangeLabel}`} rows={home.topServices.map((row) => ({ name: row.name, value: row.amount, label: peso(row.amount) }))} emptyText="No services on paid bills this month yet."/>
        <TeamToday team={home.team} onOpenActivity={open("activity")}/>
        <RecentPayments payments={home.latestPayments} today={home.today}/>
      </div>
    </div>);
}
