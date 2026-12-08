import { useCallback, useState } from 'react';
import { clearBookingDraft, readBookingDraft } from './Customer/hooks/bookingDraft';
import { PersonIcon } from './shared/dashboard/Icons';
import { Deferred, router, usePage } from '@inertiajs/react';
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
import ConfirmDialog from './Veterinarian/components/ConfirmDialog';
import PetMedicalRecords from './Owner/modules/PetMedicalRecords';
import RecordAmendments from './Owner/modules/RecordAmendments';
import CustomerDashboardLayout from '../Layouts/CustomerDashboardLayout';
import StaffDashboardLayout from '../Layouts/StaffDashboardLayout';
import CustomerHomeSection from './Customer/components/CustomerHomeSection';
import CustomerAppointments from './Customer/modules/Appointments';
import CustomerPetMedicalRecords from './Customer/modules/PetMedicalRecords';
import CustomerPaymentHistory from './Customer/modules/PaymentHistory';
import OwnerHomeSection from './Owner/components/OwnerHomeSection';
import AiChat from './Owner/components/AiChat';
import FaqChat from './Customer/components/FaqChat';
import bigpawLogo from '../imports/Bigpaw_logoname-removebg-preview.png';
import '../../css/Dashboard.css';
function CustomerDashboard({ username, onLogout, owner, profile, pets, customerAppointments = [], medicalRecords = [], incomingAppointment, upcomingAppointmentCount, paymentHistory = [], flash }) {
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
            id: "payments",
            label: "Payment History",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="2" y="5" width="20" height="14" rx="2"/>
          <path d="M2 10h20M6 15h4" strokeLinecap="round"/>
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
              {section === "payments" && <CustomerPaymentHistory payments={paymentHistory}/>}
              {section === "settings" && <UserSettings profile={profile}/>}
            </>)}
        {/* FAQ chat: common questions about the clinic and booking, on every Customer page. */}
        <FaqChat/>
    </CustomerDashboardLayout>);
}
/** Shown while a deferred section (loaded after the page appears) is still on its way. */
function SectionLoading({ label }) {
    return (<div role="status" className="flex items-center gap-3 rounded-xl bg-white px-6 py-10 text-sm text-gray-500 shadow-sm">
      <span className="h-4 w-4 animate-spin rounded-full border-2 border-paw-blue border-t-transparent" aria-hidden="true"/>
      {label}
    </div>);
}
function OwnerDashboard({ username, onLogout, profile, ownerHome = null, petRecords = [], recordAmendments = [], salesReport = null, staffActivity = {}, flash }) {
    const [section, setSection] = useState("home");
    const [sidebarOpen, setSidebarOpen] = useState(true);
    const pendingAmendments = recordAmendments.filter((a) => a.status === "Pending").length;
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
            id: "amendments",
            label: "Record Amendments",
            badge: pendingAmendments,
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h4" strokeLinecap="round"/>
          <path d="M14 3v5h5M19 8v2" strokeLinecap="round"/>
          <path d="M18.4 13.6a1.9 1.9 0 0 1 2.7 2.7L16 21.4l-3.5.9.9-3.5z" strokeLinejoin="round"/>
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
    return (<StaffDashboardLayout username={username} onLogout={onLogout} roleLabel="Owner" dashboardClassName="paw-owner-dashboard" logoSrc={bigpawLogo} logoAlt="BigPaw" avatarSrc={profile?.photoUrl} navItems={navItems} section={section} onSectionChange={setSection} sidebarOpen={sidebarOpen} onToggleSidebar={() => setSidebarOpen((open) => !open)} notifications={ownerNotifications(petRecords, recordAmendments)} notificationKey={`paw-notifications-read:${profile?.id ?? username}`}>
          <FlashToast message={flash?.success}/>
          {/* Home's numbers come from the server (App\Support\OwnerHome); its links open the other sections. */}
          {section === "home" && <OwnerHomeSection username={username} home={ownerHome} onNavigate={setSection}/>}
          {section === "records" && <PetMedicalRecords records={petRecords}/>}
          {section === "amendments" && <RecordAmendments amendments={recordAmendments}/>}
          {/* Deferred on the server: they load in the background right after the page appears. */}
          {section === "sales" && (<Deferred data="salesReport" fallback={<SectionLoading label="Loading sales report…"/>}>
              <SalesReports report={salesReport}/>
            </Deferred>)}
          {section === "activity" && (<Deferred data="staffActivity" fallback={<SectionLoading label="Loading staff activity…"/>}>
              <StaffActivity activity={staffActivity}/>
            </Deferred>)}
          {section === "settings" && <UserSettings profile={profile}/>}
          {/* "Ask AI": floating chat about the clinic's business, on every Owner page. */}
          <AiChat/>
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
function RoleDashboard({ role = 'customer', username: authenticatedUsername, owner, profile, pets = [], upcomingAppointments = [], confirmedAppointments = [], vetAppointments = [], clinicToday, patientRecords = [], recordOptions = {}, vetHome = {}, ownerHome = null, petRecords = [], recordAmendments = [], customerAppointments = [], medicalRecords = [], incomingAppointment = null, upcomingAppointmentCount = 0, paymentHistory = [], adminStats = {}, usersByRole = [], recentUsers = [], lowStockSupplies = [], services = [], supplies = [], supplyOptions = {}, managedUsers = [], roles = [], staffActivity = {}, clerkHome = {}, billings = [], salesReport = null, flash }) {
    const { errors = {} } = usePage().props;
    const profiles = {
        customer: 'Karina',
        clerk: 'Maloi',
        admin: 'Chaewon',
        veterinarian: 'Haerin',
        owner: 'Asa',
    };
    const username = authenticatedUsername || profiles[role] || profiles.customer;
    const [confirmingLogout, setConfirmingLogout] = useState(false);
    const [loggingOut, setLoggingOut] = useState(false);
    // LOGOUT in the sidebar asks first; "Yes, log out" does the real logout.
    const logout = () => setConfirmingLogout(true);
    const confirmLogout = () => router.post('/logout', {}, {
        onStart: () => setLoggingOut(true),
        onFinish: () => setLoggingOut(false),
    });
    const cancelLogout = useCallback(() => setConfirmingLogout(false), []);

    let dashboard;
    if (role === 'admin')
        dashboard = <AdminDashboard username={username} onLogout={logout} profile={profile} stats={adminStats} usersByRole={usersByRole} recentUsers={recentUsers} lowStockSupplies={lowStockSupplies} services={services} supplies={supplies} supplyOptions={supplyOptions} managedUsers={managedUsers} roles={roles} flash={flash}/>;
    else if (role === 'clerk')
        dashboard = <ClerkDashboard username={username} onLogout={logout} profile={profile} upcomingAppointments={upcomingAppointments} clerkHome={clerkHome} patientRecords={patientRecords} billings={billings} flash={flash} errors={errors}/>;
    else if (role === 'veterinarian')
        dashboard = <VeterinarianDashboard username={username} onLogout={logout} profile={profile} confirmedAppointments={confirmedAppointments} vetAppointments={vetAppointments} clinicToday={clinicToday} patientRecords={patientRecords} recordOptions={recordOptions} vetHome={vetHome} flash={flash}/>;
    else if (role === 'owner')
        dashboard = <OwnerDashboard username={username} onLogout={logout} profile={profile} ownerHome={ownerHome} petRecords={petRecords} recordAmendments={recordAmendments} salesReport={salesReport} staffActivity={staffActivity} flash={flash}/>;
    else
        dashboard = <DashboardHome username={username} onLogout={logout} owner={owner} profile={profile} pets={pets} customerAppointments={customerAppointments} medicalRecords={medicalRecords} incomingAppointment={incomingAppointment} upcomingAppointmentCount={upcomingAppointmentCount} paymentHistory={paymentHistory} flash={flash}/>;

    return (<>
        {dashboard}
        {confirmingLogout && (<ConfirmDialog title="Log out?" icon="lock" confirmLabel="Yes, log out" busyLabel="Logging out…" busy={loggingOut} onConfirm={confirmLogout} onCancel={cancelLogout}>
            Are you sure you want to log out?
          </ConfirmDialog>)}
    </>);
}
function DashboardHome({ username, onLogout, owner, profile, pets, customerAppointments, medicalRecords, incomingAppointment, upcomingAppointmentCount, paymentHistory, flash }) {
    return <CustomerDashboard username={username} onLogout={onLogout} owner={owner} profile={profile} pets={pets} customerAppointments={customerAppointments} medicalRecords={medicalRecords} incomingAppointment={incomingAppointment} upcomingAppointmentCount={upcomingAppointmentCount} paymentHistory={paymentHistory} flash={flash}/>;
}
