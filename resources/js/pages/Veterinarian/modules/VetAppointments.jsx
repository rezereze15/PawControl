import { useState } from "react";
import AppointmentHeader from "../../Clerk/components/AppointmentHeader";
import AppointmentTable from "../../Clerk/components/AppointmentTable";
import PatientRecordModal, { formatDate } from "../components/PatientRecordModal";
import TablePagination, { paginate } from "@/Components/TablePagination";
import { SELECT_ACTIONS } from "../../shared/dashboard/recordStatus";

const PAGE_SIZE = 10;

/** YYYY-MM-DD plus a number of days, without time-zone drift. */
function addDays(day, days) {
    const date = new Date(`${day}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

/** "Today", "Tomorrow", then the weekday; earlier days still waiting to be selected are "Overdue". */
function dayLabel(day, today) {
    if (!today || !day) return null;
    if (day < today) return "Overdue";
    if (day === today) return "Today";
    if (day === addDays(today, 1)) return "Tomorrow";
    return formatDate(`${day}T00:00:00`, { weekday: "long" });
}

/**
 * Every clerk-accepted appointment (emergency walk-ins included), soonest first: today,
 * tomorrow, then later dates. This is where a vet takes a new case: View → Select →
 * "Select this record?" makes the linked medical record Selected. Start / Continue
 * Diagnosis stay in Pet Medical Records and Home.
 */
export default function VetAppointments({ appointments = [], today, patients = [], onSelectRecord, selectingId, currentVetId }) {
    const [search, setSearch] = useState("");
    const [page, setPage] = useState(1);
    const [selected, setSelected] = useState(null);
    const query = search.trim().toLowerCase();

    const accepted = appointments
        .filter((a) => a.status === "Confirmed")
        // The server already sends them in this order; sorting again keeps it if rows change.
        .sort((a, b) => a.startsAt.localeCompare(b.startsAt) || a.id - b.id)
        .map((a) => ({
            ...a,
            dayLabel: dayLabel(a.day, today),
            overdue: Boolean(today && a.day < today),
            handler: !a.visitVeterinarianId ? null : a.visitVeterinarianId === currentVetId ? "You" : `Dr. ${a.visitVeterinarian}`,
        }));
    const filtered = accepted.filter((a) => !query || [a.owner, a.pet, a.type, a.date, a.time, a.dayLabel, a.visitStatus, a.isEmergency ? "emergency walk-in" : ""]
        .some((f) => String(f ?? "").toLowerCase().includes(query)));
    const { currentPage, pageCount, rows } = paginate(filtered, page, PAGE_SIZE);
    const patient = selected ? patients.find((p) => p.id === selected.petId) : null;
    const todayLabel = today ? formatDate(`${today}T00:00:00`, { weekday: "long", month: "long", day: "numeric", year: "numeric" }) : "today";

    return (<div className="paw-appointments-view vet-view flex flex-col gap-6">
      <AppointmentHeader search={search} onSearchChange={(value) => { setSearch(value); setPage(1); }} subtitle={`All appointments accepted by the clerk, soonest first. Today is ${todayLabel}. View an appointment to select its record.`}/>
      <div className="paw-list-card bg-white rounded-xl shadow-sm overflow-visible">
        <AppointmentTable appointments={rows} veterinarianView onView={setSelected} emptyMessage={accepted.length === 0 ? "No data: no accepted appointments yet." : "No appointments match your search."}/>
        <TablePagination page={currentPage} pageCount={pageCount} pageSize={PAGE_SIZE} total={filtered.length} onPageChange={setPage} label="appointments"/>
      </div>
      {/* Select asks "Are you sure?" over this popup and keeps it open to show the new status. */}
      {selected && patient && <PatientRecordModal patient={patient} appointment={patient.visits.find((v) => v.appointmentId === selected.id)} onClose={() => setSelected(null)} onSelect={onSelectRecord} selectingId={selectingId} currentVetId={currentVetId} actions={SELECT_ACTIONS}/>}
    </div>);
}
