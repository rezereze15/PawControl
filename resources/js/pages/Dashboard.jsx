import { useState } from 'react';
import { clearBookingDraft, readBookingDraft } from './Customer/hooks/bookingDraft';
import { PersonIcon } from './shared/dashboard/Icons';
import { router, usePage } from '@inertiajs/react';
import FlashToast from '@/Components/FlashToast';
import { customerNotifications, ownerNotifications } from './shared/dashboard/notifications';
import CompleteProfileModal from '@/Components/CompleteProfileModal';
import UserSettings from './Customer/modules/UserSettings';
import VeterinarianDashboard from './Veterinarian/Dashboard';
import { AppointmentWizard } from './Customer/modules/MakeAppointment';
import AdminDashboard from './Admin/Dashboard';
import SalesReports from './Owner/modules/SalesReports';
import StaffActivity from './Owner/modules/StaffActivity';
import ClerkDashboard from './Clerk/Dashboard';
import PetMedicalRecords from './Owner/modules/PetMedicalRecords';
import CustomerDashboardLayout from '../Layouts/CustomerDashboardLayout';
import StaffDashboardLayout from '../Layouts/StaffDashboardLayout';
import CustomerHomeSection from './Customer/components/CustomerHomeSection';
import CustomerAppointments from './Customer/modules/Appointments';
import CustomerPetMedicalRecords from './Customer/modules/PetMedicalRecords';
import OwnerHomeSection from './Owner/components/OwnerHomeSection';
import bigpawLogo from '../imports/Bigpaw_logoname-removebg-preview.png';
import '../../css/Dashboard.css';
function CustomerDashboard({ username, onLogout, owner, profile, pets, customerAppointments = [], medicalRecords = [], incomingAppointment, upcomingAppointmentCount, flash }) {
    const [section, setSection] = useState("home");
    const userId = usePage().props.auth?.user?.id;
    // Reopen the booking wizard if this tab was in the middle of a booking before a reload.
    // A draft flagged `submitting` whose reference number is already in this customer's
    // appointments means the booking was saved before the reload: don't reopen the wizard.
    const [booking, setBookingState] = useState(() => {
        const draft = readBookingDraft(userId);
        const ref = draft?.data?.reference_number?.trim();
        if (draft?.submitting && ref && customerAppointments.some((appointment) => String(appointment.referenceNumber) === ref)) {
            clearBookingDraft(userId);
            return false;
        }
        return Boolean(draft?.open);
    });
    const setBooking = (open) => {
        if (!open) clearBookingDraft(userId);
        setBookingState(open);
    };
    const [sidebarOpen, setSidebarOpen] = useState(true);
    const success = flash?.success
        ? `${flash.success}${flash.referenceNumber ? ` Reference number: ${flash.referenceNumber}.` : ''}`
        : '';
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
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="3" y="4" width="18" height="18" rx="2"/>
          <path d="M16 2v4M8 2v4M3 10h18" strokeLinecap="round"/>
        </svg>),
        },
        {
            id: "settings",
            label: "User Settings",
            icon: <PersonIcon className="w-5 h-5" color="currentColor"/>,
        },
    ];
    return (<CustomerDashboardLayout username={username} onLogout={onLogout} logoSrc={bigpawLogo} avatarSrc={profile?.photoUrl} navItems={navItems} section={section} booking={booking} sidebarOpen={sidebarOpen} onNavigate={(nextSection) => { setSection(nextSection); setBooking(false); }} onToggleSidebar={() => setSidebarOpen((open) => !open)} notifications={customerNotifications(customerAppointments)} notificationKey={`paw-notifications-read:${profile?.id ?? username}`}>
        {booking ? (<AppointmentWizard owner={owner} pets={pets} onBack={() => setBooking(false)} onSuccess={() => setBooking(false)}/>) : (<>
              <FlashToast message={success}/>
              {section === "home" && (<CustomerHomeSection username={username} pets={pets} incomingAppointment={incomingAppointment} upcomingAppointmentCount={upcomingAppointmentCount} appointmentHistoryCount={customerAppointments.length} onBookAppointment={() => setBooking(true)} onViewRecords={() => setSection("records")} onViewAppointments={() => setSection("appointments")}/>)}
              {section === "records" && <CustomerPetMedicalRecords records={medicalRecords} onBookAppointment={() => setBooking(true)}/>}
              {section === "appointments" && <CustomerAppointments appointments={customerAppointments} onBookAppointment={() => setBooking(true)}/>}
              {section === "settings" && <UserSettings profile={profile}/>}
            </>)}
    </CustomerDashboardLayout>);
}
function OwnerDashboard({ username, onLogout, profile, petRecords = [], salesReport = null, staffActivity = {}, flash }) {
    const [section, setSection] = useState("home");
    const [sidebarOpen, setSidebarOpen] = useState(true);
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
            id: "sales",
            label: "Sales Reports",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="2" y="3" width="20" height="14" rx="2"/>
          <path d="M8 21h8M12 17v4" strokeLinecap="round"/>
          <path d="M6 10l3 3 3-3 4 4" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>),
        },
        {
            id: "activity",
            label: "Staff Activity",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" strokeLinecap="round"/>
          <rect x="9" y="3" width="6" height="4" rx="1"/>
          <path d="m9 14 2 2 4-4" strokeLinecap="round" strokeLinejoin="round"/>
        </svg>),
        },
        {
            id: "settings",
            label: "User Settings",
            icon: <PersonIcon className="w-5 h-5" color="currentColor"/>,
        },
    ];
    return (<StaffDashboardLayout username={username} onLogout={onLogout} roleLabel="Owner" dashboardClassName="paw-owner-dashboard" logoSrc={bigpawLogo} logoAlt="BigPaw" avatarSrc={profile?.photoUrl} navItems={navItems} section={section} onSectionChange={setSection} sidebarOpen={sidebarOpen} onToggleSidebar={() => setSidebarOpen((open) => !open)} notifications={ownerNotifications(petRecords)} notificationKey={`paw-notifications-read:${profile?.id ?? username}`}>
          <FlashToast message={flash?.success}/>
    {section === "home" && <OwnerHomeSection username={username}/>}
          {section === "records" && <PetMedicalRecords records={petRecords}/>}
          {section === "sales" && <SalesReports report={salesReport}/>}
          {section === "activity" && <StaffActivity activity={staffActivity}/>}
          {section === "settings" && <UserSettings profile={profile}/>}
    </StaffDashboardLayout>);
}
export default function Dashboard({ profileCompletion = null, ...props }) {
    const dashboard = <RoleDashboard {...props}/>;
    if (!profileCompletion)
        return dashboard;
    // Google sign-up with missing details: show the dashboard shell (the server sent no
    // data for it) made inert behind the blocking "complete your profile" modal.
    return (<>
      <div inert style={{ display: 'contents' }}>{dashboard}</div>
      <CompleteProfileModal email={profileCompletion.email} firstName={profileCompletion.first_name} middleName={profileCompletion.middle_name} lastName={profileCompletion.last_name} photoUrl={props.profile?.photoUrl}/>
    </>);
}
function RoleDashboard({ role = 'customer', username: authenticatedUsername, owner, profile, pets = [], upcomingAppointments = [], confirmedAppointments = [], todaysAppointments = [], clinicToday, patientRecords = [], recordOptions = {}, vetHome = {}, petRecords = [], customerAppointments = [], medicalRecords = [], incomingAppointment = null, upcomingAppointmentCount = 0, adminStats = {}, usersByRole = [], recentUsers = [], lowStockSupplies = [], services = [], supplies = [], supplyOptions = {}, managedUsers = [], roles = [], staffActivity = {}, clerkHome = {}, billings = [], salesReport = null, flash }) {
    const { errors = {} } = usePage().props;
    const profiles = {
        customer: 'Karina',
        clerk: 'Maloi',
        admin: 'Chaewon',
        veterinarian: 'Haerin',
        owner: 'Asa',
    };
    const username = authenticatedUsername || profiles[role] || profiles.customer;
    const logout = () => router.post('/logout');
    if (role === 'admin')
        return <AdminDashboard username={username} onLogout={logout} profile={profile} stats={adminStats} usersByRole={usersByRole} recentUsers={recentUsers} lowStockSupplies={lowStockSupplies} services={services} supplies={supplies} supplyOptions={supplyOptions} managedUsers={managedUsers} roles={roles} staffActivity={staffActivity} flash={flash}/>;
    if (role === 'clerk')
        return <ClerkDashboard username={username} onLogout={logout} profile={profile} upcomingAppointments={upcomingAppointments} clerkHome={clerkHome} patientRecords={patientRecords} billings={billings} flash={flash} errors={errors}/>;
    if (role === 'veterinarian')
        return <VeterinarianDashboard username={username} onLogout={logout} profile={profile} confirmedAppointments={confirmedAppointments} todaysAppointments={todaysAppointments} clinicToday={clinicToday} patientRecords={patientRecords} recordOptions={recordOptions} vetHome={vetHome} flash={flash}/>;
    if (role === 'owner')
        return <OwnerDashboard username={username} onLogout={logout} profile={profile} petRecords={petRecords} salesReport={salesReport} staffActivity={staffActivity} flash={flash}/>;
    return <DashboardHome username={username} onLogout={logout} owner={owner} profile={profile} pets={pets} customerAppointments={customerAppointments} medicalRecords={medicalRecords} incomingAppointment={incomingAppointment} upcomingAppointmentCount={upcomingAppointmentCount} flash={flash}/>;
}
function DashboardHome({ username, onLogout, owner, profile, pets, customerAppointments, medicalRecords, incomingAppointment, upcomingAppointmentCount, flash }) {
    return <CustomerDashboard username={username} onLogout={onLogout} owner={owner} profile={profile} pets={pets} customerAppointments={customerAppointments} medicalRecords={medicalRecords} incomingAppointment={incomingAppointment} upcomingAppointmentCount={upcomingAppointmentCount} flash={flash}/>;
}
