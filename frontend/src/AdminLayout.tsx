import { ChevronDown, LogOut, Menu, PanelLeftClose, PanelLeftOpen, X } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet } from 'react-router-dom'
import type { Admin } from './api'
import { logout, statusOf } from './api'
import { dashboardLink, franchiseLink, masterFranchiseLink, navigation } from './navigation'
import { ConfirmationDialog, Toast } from './ui'

function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
  function item(link: typeof dashboardLink, future = false) {
    const Icon = link.icon
    const label = future ? link.title + ' (not implemented)' : link.title
    return (
      <li key={link.path}>
        <NavLink to={link.path} title={label} aria-label={label} onClick={onNavigate} end={link !== masterFranchiseLink}>
          <Icon size={17} aria-hidden="true" />
          <span className="nav-label">{link.title}</span>
          {future && <span className="nav-future" aria-hidden="true">Soon</span>}
        </NavLink>
      </li>
    )
  }

  return (
    <>
      <Link className="sidebar-brand" to="/dashboard" aria-label="PARJOTAN PARIBASAN dashboard" onClick={onNavigate}>
        <img className="brand-logo sidebar-logo" src="/brand-logo.jpeg" alt="" />
        <span className="brand-name">PARJOTAN PARIBASAN</span>
        <span className="brand-caption">Administration</span>
      </Link>
      <nav className="sidebar-nav" aria-label="Admin navigation">
        <ul>{item(dashboardLink)}</ul>
        {navigation.map((group) => (
          <section className="nav-group" key={group.title} aria-label={group.title}>
            <h2>{group.title}</h2>
          <ul>{group.links.map((link) => item(link, link !== masterFranchiseLink && link !== franchiseLink && link.path !== '/business/payments' && link.path !== '/packages/tour'))}</ul>
          </section>
        ))}
      </nav>
      <div className="sidebar-note">“Soon” indicates an unavailable module.</div>
    </>
  )
}

function Profile({ admin, onSignOut, pending }: { admin: Admin; onSignOut: () => void; pending: boolean }) {
  const [open, setOpen] = useState(false)
  const trigger = useRef<HTMLButtonElement>(null)
  const initial = Array.from(admin.name.trim())[0]?.toUpperCase() || 'A'
  return (
    <div className="profile" onBlur={(event) => {
      if (!event.currentTarget.contains(event.relatedTarget)) setOpen(false)
    }} onKeyDown={(event) => {
      if (event.key === 'Escape' && open) {
        setOpen(false)
        trigger.current?.focus()
      }
    }}>
      <button ref={trigger} className="profile-trigger" type="button" onClick={() => setOpen(!open)}
        aria-expanded={open} aria-controls="profile-details" aria-label="Administrator profile">
        <span className="avatar" aria-hidden="true">{initial}</span>
        <span className="profile-label">{admin.name}</span>
        <ChevronDown size={15} aria-hidden="true" />
      </button>
      <div className="profile-popover" id="profile-details" hidden={!open}>
        <strong>{admin.name}</strong>
        <span>{admin.email}</span>
        <span>{admin.id} · Administrator</span>
        <button type="button" className="btn secondary" disabled={pending} onClick={() => {
          trigger.current?.focus()
          setOpen(false)
          onSignOut()
        }}>
          <LogOut size={16} aria-hidden="true" />{pending ? 'Signing out…' : 'Sign out'}
        </button>
      </div>
    </div>
  )
}

export function AdminLayout({ admin, onSignOut }: { admin: Admin; onSignOut: () => void }) {
  const [collapsed, setCollapsed] = useState(false)
  const [drawerOpen, setDrawerOpen] = useState(false)
  const [confirming, setConfirming] = useState(false)
  const [pending, setPending] = useState(false)
  const [toast, setToast] = useState<string | null>(null)
  const drawer = useRef<HTMLDialogElement>(null)

  useEffect(() => {
    const query = window.matchMedia('(min-width: 901px)')
    function closeOnDesktop(event: MediaQueryListEvent) {
      if (event.matches) drawer.current?.close()
    }
    query.addEventListener('change', closeOnDesktop)
    return () => query.removeEventListener('change', closeOnDesktop)
  }, [])

  async function signOut() {
    setConfirming(false)
    setPending(true)
    setToast(null)
    try {
      await logout()
      onSignOut()
    } catch (error) {
      if (statusOf(error) === 401) onSignOut()
      else setToast('Sign-out could not be confirmed. Please try again.')
    } finally {
      setPending(false)
    }
  }

  return (
    <div className={collapsed ? 'layout is-collapsed' : 'layout'}>
      <a className="skip-link" href="#main-content">Skip to content</a>
      <aside className="sidebar desktop-sidebar" id="desktop-navigation"><Sidebar /></aside>
      <dialog className="drawer sidebar" ref={drawer} id="mobile-navigation" aria-label="Admin navigation"
        onClose={() => setDrawerOpen(false)}>
        <button className="icon-btn drawer-close" type="button" aria-label="Close navigation"
          onClick={() => drawer.current?.close()}><X size={21} /></button>
        <Sidebar onNavigate={() => drawer.current?.close()} />
      </dialog>
      <div className="workspace">
        <header className="header">
          <button className="icon-btn desktop-toggle" type="button" aria-controls="desktop-navigation"
            aria-expanded={!collapsed} aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
            onClick={() => setCollapsed(!collapsed)}>
            {collapsed ? <PanelLeftOpen size={20} /> : <PanelLeftClose size={20} />}
          </button>
          <button className="icon-btn mobile-toggle" type="button" aria-controls="mobile-navigation"
            aria-expanded={drawerOpen} aria-label="Open navigation"
            onClick={() => { drawer.current?.showModal(); setDrawerOpen(true) }}><Menu size={22} /></button>
          <span className="header-label">Admin Panel</span>
          <Profile admin={admin} onSignOut={() => setConfirming(true)} pending={pending} />
        </header>
        <Outlet />
      </div>
      {confirming && <ConfirmationDialog onClose={() => setConfirming(false)} onConfirm={() => void signOut()} />}
      <Toast message={toast} dismiss={() => setToast(null)} />
    </div>
  )
}
