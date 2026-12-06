import { useEffect, useState } from "react";
import { usePage } from "@inertiajs/react";
import { useAppointmentSchedule } from "../hooks/useAppointmentSchedule";
import { ALL_TIMES } from "./appointmentConstants";
import AppointmentWizardNav from "./AppointmentWizardNav";
import HintIcon from "./HintIcon";
import Skeleton from "@/Components/Skeleton";

// Formats "1500.00" as "₱1,500.00".
const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP" });

function toTimeValue(label) {
    const [time, meridiem] = label.split(" ");
    let hour = Number(time.split(":")[0]);
    if (meridiem === "PM" && hour !== 12) hour += 12;
    if (meridiem === "AM" && hour === 12) hour = 0;
    return `${String(hour).padStart(2, "0")}:00`;
}

function toDateValue(year, monthIndex, day) {
    return `${year}-${String(monthIndex + 1).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
}

const TIME_GROUPS = [
    ["Morning", ALL_TIMES.filter((t) => t.endsWith("AM"))],
    ["Afternoon", ALL_TIMES.filter((t) => t.endsWith("PM"))],
];

/** Numbered badge for the order to fill this step in (same look as the payment step). */
function StepBadge({ n }) {
    return <span className="grid size-5 flex-none place-items-center rounded-full bg-paw-blue text-[11px] font-bold text-white" aria-hidden="true">{n}</span>;
}

/** Numbered heading for the date and time panels. */
function PanelTitle({ n, children, aside }) {
    return (<div className="mb-3 flex items-center justify-between gap-3">
      <p className="flex items-center gap-2 text-sm font-bold text-[#1a0a3c]">
        <StepBadge n={n}/>
        <span><span className="sr-only">Step {n}: </span>{children}</span>
      </p>
      {aside}
    </div>);
}

const Icon = {
    calendar: <svg className="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18" strokeLinecap="round"/></svg>,
};

function AppointmentStep3({ data, setData, errors, onNext, onBack }) {
    const { year, monthIndex, monthLabel, weeks, previousMonth, nextMonth } = useAppointmentSchedule();
    // Active services from the server (the admin decides what can be booked).
    const { bookableServices = [] } = usePage().props;
    const [today] = useState(() => new Date());
    const [confirmedSlots, setConfirmedSlots] = useState([]);
    const [availabilityLoading, setAvailabilityLoading] = useState(true);
    const [availabilityError, setAvailabilityError] = useState(false);
    const monthValue = `${year}-${String(monthIndex + 1).padStart(2, "0")}`;
    const todayValue = toDateValue(today.getFullYear(), today.getMonth(), today.getDate());
    const scheduleError = errors.app_date_time && <p className="mt-2 text-sm text-red-600" role="alert">{errors.app_date_time}</p>;

    useEffect(() => {
        const controller = new AbortController();
        setAvailabilityLoading(true);
        setAvailabilityError(false);

        fetch(`/appointments/availability?month=${monthValue}`, {
            headers: { Accept: "application/json" },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) throw new Error("Availability request failed.");
                return response.json();
            })
            .then((result) => setConfirmedSlots(result.confirmedSlots ?? []))
            .catch((error) => {
                if (error.name !== "AbortError") setAvailabilityError(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setAvailabilityLoading(false);
            });

        return () => controller.abort();
    }, [monthValue]);

    const isSlotUnavailable = (date, time) =>
        confirmedSlots.includes(`${date}T${toTimeValue(time)}`);

    const chosen = data.selected_date ? new Date(`${data.selected_date}T${data.selected_time || "00:00"}`) : null;
    const chosenDate = chosen?.toLocaleDateString(undefined, { weekday: "long", month: "long", day: "numeric" });
    const chosenTime = data.selected_time && chosen?.toLocaleTimeString(undefined, { hour: "numeric", minute: "2-digit" });

    return (<div className="flex flex-col gap-6">
      {/* Service + concern: side by side from tablet width up, stacked on phones */}
      <section className="grid grid-cols-1 items-start gap-4 md:grid-cols-2 md:gap-5">
        <div className="min-w-0">
          <label htmlFor="appointment-service" className="mb-2 flex items-center gap-2 text-sm font-bold text-[#1a0a3c]">
            <StepBadge n={1}/>
            <span><span className="sr-only">Step 1: </span>Pick a service type <span className="text-red-500">*</span></span>
          </label>
          <div className="relative">
            <select id="appointment-service" value={data.service_type} onChange={(event) => setData("service_type", event.target.value)} required className={`w-full cursor-pointer appearance-none rounded-lg border bg-white py-2.5 pr-10 pl-4 text-sm transition-colors focus:border-paw-blue focus:ring-2 focus:ring-paw-blue/15 focus:outline-none ${data.service_type ? "font-semibold text-[#1a0a3c]" : "text-gray-400"} ${errors.service_type ? "border-red-400" : "border-gray-300 hover:border-gray-400"}`}>
              <option value="" disabled>{bookableServices.length ? "Select a service" : "No services available right now"}</option>
              {bookableServices.map((service) => <option key={service.name} value={service.name} className="font-normal text-[#1a0a3c]">{service.name} — {peso.format(Number(service.price))}</option>)}
            </select>
            <svg className="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-paw-blue" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true"><path d="M6 9l6 6 6-6" strokeLinecap="round" strokeLinejoin="round"/></svg>
          </div>
          {errors.service_type && <p className="mt-1.5 text-sm text-red-600" role="alert">{errors.service_type}</p>}
        </div>
        <div>
          <label htmlFor="appointment-notes" className="mb-2 block text-sm font-bold text-[#1a0a3c]">Pet concern or details <span className="font-normal text-gray-400">(optional)</span></label>
          <textarea id="appointment-notes" maxLength={500} value={data.notes} onChange={(event) => setData("notes", event.target.value)} placeholder="Tell us what your pet needs — symptoms, behaviour, anything we should know" rows={1} className="field-sizing-content max-h-40 w-full resize-none rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm text-[#1a0a3c] placeholder:text-gray-400 transition-colors focus:border-paw-blue focus:ring-2 focus:ring-paw-blue/15 focus:outline-none"/>
          <div className="mt-1 flex justify-between gap-3 text-xs">
            <span className="text-red-600" role={errors.notes ? "alert" : undefined}>{errors.notes}</span>
            <span className="flex-none tabular-nums text-gray-400">{(data.notes ?? "").length}/500</span>
          </div>
        </div>
      </section>

      {/* Date + time */}
      <section className="flex flex-col gap-4 border-t border-gray-100 pt-6">
        <div className="grid grid-cols-1 items-start gap-4 md:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)] md:gap-5">
          {/* Calendar */}
          <div className="relative min-w-0 rounded-xl border border-gray-200 p-3 sm:p-4">
            <PanelTitle n={2} aside={availabilityLoading && <span className="text-xs text-gray-400" role="status">Checking availability…</span>}>
              Pick a date <span className="text-red-500">*</span>
              <HintIcon id="date-hint" text="Same-day bookings aren't available. Please book at least 1 day ahead: the earliest date you can pick is tomorrow."/>
            </PanelTitle>
            <div className="mb-2 flex items-center justify-between">
              <button type="button" onClick={previousMonth} aria-label="Previous month" disabled={year === today.getFullYear() && monthIndex <= today.getMonth()} className="grid size-9 cursor-pointer place-items-center rounded-full text-paw-blue transition-colors hover:bg-paw-blue-soft disabled:cursor-not-allowed disabled:opacity-30 disabled:hover:bg-transparent">
                <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true"><path d="M15 18l-6-6 6-6" strokeLinecap="round" strokeLinejoin="round"/></svg>
              </button>
              <p className="text-center font-bold text-[#1a0a3c]" aria-live="polite">{monthLabel}</p>
              <button type="button" onClick={nextMonth} aria-label="Next month" className="grid size-9 cursor-pointer place-items-center rounded-full text-paw-blue transition-colors hover:bg-paw-blue-soft">
                <svg className="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" aria-hidden="true"><path d="M9 18l6-6-6-6" strokeLinecap="round" strokeLinejoin="round"/></svg>
              </button>
            </div>
            <div className="grid grid-cols-7 gap-y-1 text-center" aria-busy={availabilityLoading}>
              {["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].map((d) => (<div key={d} className="py-1 text-[11px] font-semibold uppercase tracking-wide text-gray-400">
                  <span className="sm:hidden">{d[0]}</span><span className="hidden sm:inline">{d}</span>
                </div>))}
              {weeks.map((week, wi) => week.map((day, di) => {
                const dateValue = day ? toDateValue(year, monthIndex, day) : "";
                const dateUnavailable = day && ALL_TIMES.every((time) => isSlotUnavailable(dateValue, time));
                // Today and earlier can't be booked: the first selectable day is tomorrow.
                const disabled = !day || dateValue <= todayValue || availabilityLoading || availabilityError || dateUnavailable;
                const selected = day && dateValue === data.selected_date;
                const isToday = dateValue === todayValue;
                if (!day) return <span key={`${wi}-${di}`} aria-hidden="true"/>;
                if (availabilityLoading) return <Skeleton key={`${wi}-${di}`} className="mx-auto aspect-square w-full max-w-10 rounded-full"/>;
                return (<button key={`${wi}-${di}`} type="button" disabled={disabled} aria-pressed={selected} aria-label={dateUnavailable ? `${dateValue}, fully booked` : isToday ? `${dateValue}, today` : dateValue} onClick={() => setData("selected_date", dateValue)} className={`relative mx-auto grid aspect-square w-full max-w-10 place-items-center rounded-full text-sm tabular-nums transition-[background-color,color,scale] duration-150 active:enabled:scale-90 motion-reduce:active:enabled:scale-100 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#ffbb50] ${selected
                    ? "bg-paw-blue font-bold text-white shadow-[0_6px_14px_-6px_rgb(25_4_63/0.7)]"
                    : disabled
                        ? `cursor-not-allowed text-gray-300 ${dateUnavailable && dateValue > todayValue ? "line-through" : ""}`
                        : "cursor-pointer font-medium text-[#1a0a3c] hover:bg-paw-blue-soft"}`}>
                    {day}
                    {isToday && <span className="absolute bottom-1 size-1 rounded-full bg-[#ff9a00]" aria-hidden="true"/>}
                  </button>);
            }))}
            </div>
            {availabilityError && <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs text-red-700" role="alert">Availability could not be loaded. Please refresh and try again.</p>}
          </div>

          {/* Time slots */}
          <div className="min-w-0 rounded-xl border border-gray-200 p-3 sm:p-4">
            <PanelTitle n={3}>Pick a time <span className="text-red-500">*</span></PanelTitle>
            {!data.selected_date && <p className="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-500">Choose a date first to see which times are open.</p>}
            <div className="flex flex-col gap-4">
              {TIME_GROUPS.map(([group, times]) => (<div key={group} role="group" aria-label={`${group} times`}>
                  <p className="mb-2 text-[11px] font-semibold uppercase tracking-[0.06em] text-gray-400">{group}</p>
                  <div className="grid grid-cols-3 gap-2" aria-busy={availabilityLoading}>
                    {times.map((t) => {
                        if (availabilityLoading) return <Skeleton key={t} className="h-10 rounded-lg"/>;
                        const active = data.selected_time === toTimeValue(t);
                        const unavailable = data.selected_date && isSlotUnavailable(data.selected_date, t);
                        return (<button key={t} type="button" disabled={availabilityLoading || availabilityError || unavailable} aria-pressed={active && !unavailable} aria-label={unavailable ? `${t}, unavailable` : t} onClick={() => setData("selected_time", toTimeValue(t))} className={`min-h-10 rounded-lg border-2 px-2 text-sm font-semibold tabular-nums transition-[background-color,border-color,color,scale] duration-150 active:enabled:scale-95 motion-reduce:active:enabled:scale-100 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#ffbb50] ${unavailable
                            ? "cursor-not-allowed border-gray-100 bg-gray-50 text-gray-300 line-through"
                            : active
                                ? "border-paw-blue bg-paw-blue text-white shadow-[0_6px_14px_-8px_rgb(25_4_63/0.8)]"
                                : "cursor-pointer border-gray-200 bg-white text-paw-blue hover:border-paw-blue hover:bg-paw-blue-soft disabled:cursor-not-allowed disabled:opacity-50"}`}>
                          {t}
                        </button>);
                    })}
                  </div>
                </div>))}
            </div>
            <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-gray-100 pt-3 text-xs text-gray-500">
              <span className="flex items-center gap-1.5"><span className="size-3 rounded border-2 border-gray-300 bg-white" aria-hidden="true"/>Open</span>
              <span className="flex items-center gap-1.5"><span className="size-3 rounded bg-paw-blue" aria-hidden="true"/>Selected</span>
              <span className="flex items-center gap-1.5"><span className="size-3 rounded bg-gray-200" aria-hidden="true"/>Booked</span>
            </div>
          </div>
        </div>

        {/* What's been picked so far */}
        <div className={`flex items-center gap-3 rounded-xl px-4 py-3 text-sm transition-colors ${chosenDate && chosenTime ? "bg-paw-blue text-white" : "bg-gray-50 text-gray-500"}`} aria-live="polite">
          <span className={`grid size-8 flex-none place-items-center rounded-full ${chosenDate && chosenTime ? "bg-white/10 text-[#ffbb50]" : "bg-white text-gray-400"}`} aria-hidden="true">{Icon.calendar}</span>
          {chosenDate ? (<p className="min-w-0">
              <span className="font-semibold">{chosenDate}</span>
              {chosenTime ? <span> · {chosenTime}</span> : <span className="opacity-80"> · pick a time</span>}
            </p>) : <p>No date or time selected yet.</p>}
        </div>
        {scheduleError}
      </section>

      <AppointmentWizardNav onBack={onBack} onNext={onNext} nextDisabled={availabilityLoading || availabilityError}/>
    </div>);
}
export default AppointmentStep3;
