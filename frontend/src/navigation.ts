import {
  Activity, BarChart3, CalendarDays, CalendarCheck, CircleDollarSign, FileText, LayoutDashboard,
  Map, Network, Settings, ShieldCheck, Store, Users, Utensils,
} from 'lucide-react'

export const dashboardLink = { title: 'Dashboard', path: '/dashboard', icon: LayoutDashboard }
export const masterFranchiseLink = { title: 'Master Franchise', path: '/network/master-franchises', icon: Network }
export const franchiseLink = { title: 'Franchise', path: '/network/franchises', icon: Store }

export const navigation = [
  {
    title: 'Network Management',
    links: [
      masterFranchiseLink,
      franchiseLink,
      { title: 'Customers', path: '/network/customers', icon: Users },
    ],
  },
  {
    title: 'Package Management',
    links: [
      { title: 'Tour Packages', path: '/packages/tour', icon: Map },
      { title: 'Catering Packages', path: '/packages/catering', icon: Utensils },
      { title: 'Event Packages', path: '/packages/events', icon: CalendarDays },
    ],
  },
  {
    title: 'Business Management',
    links: [
      { title: 'Bookings', path: '/business/bookings', icon: CalendarCheck },
      { title: 'Payments', path: '/business/payments', icon: CircleDollarSign },
      { title: 'GST and Invoices', path: '/business/invoices', icon: FileText },
    ],
  },
  {
    title: 'Administration',
    links: [
      { title: 'Reports and Analytics', path: '/administration/reports', icon: BarChart3 },
      { title: 'Roles and Permissions', path: '/administration/roles', icon: ShieldCheck },
      { title: 'Activity Logs', path: '/administration/activity', icon: Activity },
      { title: 'Settings', path: '/administration/settings', icon: Settings },
    ],
  },
]
