import { useState } from 'react';
import { usePoll } from '@inertiajs/react';
import useNewItemsDot from '../shared/dashboard/useNewItemsDot';
import StaffDashboardLayout from '@/Layouts/StaffDashboardLayout';
import ClerkHomeSection from './components/ClerkHomeSection';
import { PersonIcon } from '../shared/dashboard/Icons';
import { bigpawLogo } from '../shared/dashboard/assets';
import PatientRecords from '../Veterinarian/modules/PatientRecords';
import { ClerkAppointments } from './modules/Appointments';
import { ClerkBillings } from './modules/Billings';
import FlashToast from '@/Components/FlashToast';
import { clerkNotifications } from '../shared/dashboard/notifications';
import UserSettings from '../Customer/modules/UserSettings';
import EmergencyWalkInModal from './components/EmergencyWalkInModal';
import NewAccountCredentialsModal from './components/NewAccountCredentialsModal';
export default function ClerkDashboard({ username, onLogout, profile, upcomingAppointments = [], clerkHome = {}, patientRecords = [], billings = [], flash, errors = {} }) {
    const [section, setSection] = useState("home");
    const [sidebarOpen, setSidebarOpen] = useState(true);
    const [emergencyOpen, setEmergencyOpen] = useState(false);
    const openEmergency = () => setEmergencyOpen(true);
    // Login details of an account just created for a walk-in owner: shown once, until closed.
    const newAccount = flash?.newAccount;
    const [dismissedAccount, setDismissedAccount] = useState(null);

    // Red dot on a tab when something new arrives (a booking, a bill) until the clerk opens it.
    const seenKey = (tab) => `paw-tab-seen:${profile?.id ?? username}:${tab}`;
    const newAppointments = useNewItemsDot(seenKey("appointments"), upcomingAppointments.map((a) => a.id), section === "appointments");
    const newBillings = useNewItemsDot(seenKey("billings"), billings.map((b) => b.id), section === "billings");

    // Keep those lists fresh on every tab so the dots can appear. The open Appointments or
    // Billings page already polls its own list (and pauses while a receipt is open), so skip it here.
    usePoll(30_000, () => ({
        only: ["upcomingAppointments", "clerkHome", "billings"].filter((prop) => section === "appointments"
            ? !["upcomingAppointments", "clerkHome"].includes(prop)
            : !(section === "billings" && prop === "billings")),
        preserveScroll: true,
        preserveState: true,
    }));
    const navItems = [
        {
            id: "home",
            label: "Home",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
          <path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/>
        </svg>),
        },
        {
            id: "records",
            label: "Pet Medical Records",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="4" y="2" width="16" height="20" rx="2"/>
          <path d="M8 6h8M8 10h8M8 14h5" strokeLinecap="round"/>
        </svg>),
        },
        {
            id: "appointments",
            label: "Appointments",
            dot: newAppointments,
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="3" y="4" width="18" height="18" rx="2"/>
          <path d="M16 2v4M8 2v4M3 10h18" strokeLinecap="round"/>
        </svg>),
        },
        {
            id: "billings",
            label: "Billings",
            dot: newBillings,
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="4" y="2" width="16" height="20" rx="2"/>
          <path d="M8 8h8M8 12h8M8 16h5" strokeLinecap="round"/>
          <path d="M16 16l2 2 4-4" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>),
        },
        {
            id: "settings",
            label: "User Settings",
            icon: <PersonIcon className="w-5 h-5" color="currentColor"/>,
        },
    ];
    return (<StaffDashboardLayout username={username} roleLabel="Clerk" dashboardClassName="paw-clerk-dashboard" logoSrc={bigpawLogo} logoAlt="BigPaw" avatarSrc={profile?.photoUrl} navItems={navItems} section={section} onSectionChange={setSection} sidebarOpen={sidebarOpen} onToggleSidebar={() => setSidebarOpen((open) => !open)} onLogout={onLogout} notifications={clerkNotifications(upcomingAppointments, clerkHome.today)} notificationKey={`paw-notifications-read:${profile?.id ?? username}`}>
        <FlashToast message={flash?.success}/>
        <FlashToast message={errors.appointment} tone="error" title="Could not update appointment"/>
        {emergencyOpen && <EmergencyWalkInModal onClose={() => setEmergencyOpen(false)}/>}
        {newAccount && newAccount.username !== dismissedAccount && <NewAccountCredentialsModal account={newAccount} onClose={() => setDismissedAccount(newAccount.username)}/>}
        {section === "home" && (<ClerkHomeSection username={username} appointments={upcomingAppointments} stats={clerkHome} onNavigate={setSection} onEmergency={openEmergency}/>)}
          {section === "records" && <PatientRecords patients={patientRecords} compact/>}
          {section === "appointments" && <ClerkAppointments appointments={upcomingAppointments} onEmergency={openEmergency}/>}
          {section === "billings" && <ClerkBillings billings={billings}/>}
          {section === "settings" && <UserSettings profile={profile}/>}
    </StaffDashboardLayout>);
}
