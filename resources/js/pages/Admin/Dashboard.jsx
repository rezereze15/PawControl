import { useState } from 'react';
import StaffDashboardLayout from '@/Layouts/StaffDashboardLayout';
import { PersonIcon } from '../shared/dashboard/Icons';
import { bigpawLogo } from '../shared/dashboard/assets';
import AdminHomeSection from './components/AdminHomeSection';
import AdminManageUsers from './modules/ManageUsers';
import AdminManageServices from './modules/ManageServices';
import AdminManageSupplies from './modules/ManageSupplies';
import AdminStaffActivity from '../Owner/modules/StaffActivity';
import DashboardPlaceholder from '../shared/dashboard/Placeholder';
import UserSettings from '../Customer/modules/UserSettings';
import FlashToast from '@/Components/FlashToast';
import { adminNotifications } from '../shared/dashboard/notifications';
export { DashboardPlaceholder as AdminPlaceholder };
export default function AdminDashboard({ username, onLogout, profile, stats, usersByRole, recentUsers, lowStockSupplies, services = [], supplies = [], supplyOptions = {}, managedUsers = [], roles = [], staffActivity = {}, flash }) {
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
            id: "services",
            label: "Manage Services",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="4" y="2" width="16" height="20" rx="2"/>
          <path d="M8 6h8M8 10h8M8 14h5" strokeLinecap="round"/>
        </svg>),
        },
        {
            id: "supplies",
            label: "Manage Medical Supplies",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <path d="M9 3h6v4l3 3v10H6V10l3-3V3Z" strokeLinejoin="round"/>
          <path d="M9 7h6M12 11v6M9 14h6" strokeLinecap="round"/>
        </svg>),
        },
        {
            id: "users",
            label: "Manage Users",
            icon: (<svg className="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <circle cx="9" cy="7" r="4"/>
          <path d="M3 21v-2a4 4 0 014-4h4a4 4 0 014 4v2" strokeLinecap="round"/>
          <path d="M16 3.13a4 4 0 010 7.75" strokeLinecap="round"/>
          <path d="M21 21v-2a4 4 0 00-3-3.87" strokeLinecap="round"/>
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
    return (<StaffDashboardLayout username={username} roleLabel="Admin" dashboardClassName="paw-admin-dashboard" logoSrc={bigpawLogo} logoAlt="BigPaw" avatarSrc={profile?.photoUrl} navItems={navItems} section={section} onSectionChange={setSection} sidebarOpen={sidebarOpen} onToggleSidebar={() => setSidebarOpen((open) => !open)} onLogout={onLogout} notifications={adminNotifications(lowStockSupplies)} notificationKey={`paw-notifications-read:${profile?.id ?? username}`}>
          <FlashToast message={flash?.success}/>
    {section === "home" && <AdminHomeSection username={username} stats={stats} roles={roles} usersByRole={usersByRole} recentUsers={recentUsers} lowStockSupplies={lowStockSupplies} onNavigate={setSection}/>}
          {section === "services" && <AdminManageServices services={services} supplies={supplies}/>}
          {section === "supplies" && <AdminManageSupplies supplies={supplies} options={supplyOptions}/>}
          {section === "users" && <AdminManageUsers users={managedUsers} roles={roles} currentUserId={profile?.id}/>}
          {section === "activity" && <AdminStaffActivity activity={staffActivity}/>}
          {section === "settings" && <UserSettings profile={profile}/>}
    </StaffDashboardLayout>);
}
// ─── Clerk Dashboard ──────────────────────────────────────────────────────────
