import { useCallback, useEffect, useState } from 'react'
import { BrowserRouter, Navigate, Route, Routes, matchPath, useLocation } from 'react-router-dom'
import { AdminLayout } from './AdminLayout'
import { getAdmin, statusOf } from './api'
import type { Admin } from './api'
import { Dashboard, UnavailableModule } from './Dashboard'
import { Login } from './Login'
import { MasterFranchiseListPage, MasterFranchiseProfilePage } from './MasterFranchisePages'
import { FranchiseListPage, FranchiseProfilePage } from './FranchisePages'
import { PaymentApprovalPage } from './PaymentPages'
import { TourPackageListPage, TourPackageProfilePage } from './TourPackagePages'
import { dashboardLink, masterFranchiseLink, navigation } from './navigation'
import { ErrorState, LoadingState } from './ui'

type Session = Admin | 'loading' | 'unavailable' | null
const openablePaths = new Set([dashboardLink.path, ...navigation.flatMap((section) => section.links.map((link) => link.path))])
const masterPath = masterFranchiseLink.path
const masterDetailPath = masterPath + '/:id'
const masterEditPath = masterDetailPath + '/edit'
const franchisePath = '/network/franchises'
const franchiseDetailPath = franchisePath + '/:id'
const franchiseEditPath = franchiseDetailPath + '/edit'
const paymentPath = '/business/payments'
const tourPackagePath = '/packages/tour'

function isOpenablePath(path: string) {
  return openablePaths.has(path) || !!matchPath(masterDetailPath, path) || !!matchPath(masterEditPath, path) || !!matchPath(franchiseDetailPath, path) || !!matchPath(franchiseEditPath, path)
}

function Panel() {
  const location = useLocation()
  const [session, setSession] = useState<Session>('loading')
  const [attempt, setAttempt] = useState(0)
  const signOut = useCallback(() => setSession(null), [])

  useEffect(() => {
    const controller = new AbortController()
    getAdmin(controller.signal).then(setSession).catch((error: unknown) => {
      if (controller.signal.aborted) return
      const status = statusOf(error)
      setSession(status === 401 || status === 403 ? null : 'unavailable')
    })
    return () => { controller.abort() }
  }, [attempt])

  if (session === 'loading') return <main className="session-screen"><LoadingState message="Checking your session…" /></main>
  if (session === 'unavailable') {
    return <main className="session-screen">
      <ErrorState message="Could not check your session." retry={() => {
        setSession('loading')
        setAttempt(attempt + 1)
      }} />
    </main>
  }

  if (!session) {
    if (location.pathname === '/login') return <Login onLogin={setSession} />
    return <Navigate to="/login" state={{ from: location.pathname }} replace />
  }

  const requestedPath: unknown = location.state?.from
  const afterLogin = typeof requestedPath === 'string' && isOpenablePath(requestedPath)
    ? requestedPath : dashboardLink.path
  return (
    <Routes>
      <Route path="/login" element={<Navigate to={afterLogin} replace />} />
      <Route element={<AdminLayout admin={session} onSignOut={signOut} />}>
        <Route path={dashboardLink.path} element={<Dashboard onSessionExpired={signOut} />} />
        <Route path={masterPath} element={<MasterFranchiseListPage onSessionExpired={signOut} />} />
        <Route path={masterPath + '/new'} element={<MasterFranchiseProfilePage key="new" mode="new" onSessionExpired={signOut} />} />
        <Route path={masterDetailPath} element={<MasterFranchiseProfilePage key="view" mode="view" onSessionExpired={signOut} />} />
        <Route path={masterEditPath} element={<MasterFranchiseProfilePage key="edit" mode="edit" onSessionExpired={signOut} />} />
        <Route path={franchisePath} element={<FranchiseListPage onSessionExpired={signOut} />} />
        <Route path={franchisePath + '/new'} element={<FranchiseProfilePage key="new" mode="new" onSessionExpired={signOut} />} />
        <Route path={franchiseDetailPath} element={<FranchiseProfilePage key="view" mode="view" onSessionExpired={signOut} />} />
        <Route path={franchiseEditPath} element={<FranchiseProfilePage key="edit" mode="edit" onSessionExpired={signOut} />} />
        <Route path={paymentPath} element={<PaymentApprovalPage onSessionExpired={signOut} />} />
        <Route path={tourPackagePath} element={<TourPackageListPage onSessionExpired={signOut} />} />
        <Route path={tourPackagePath + '/new'} element={<TourPackageProfilePage key="new" mode="new" onSessionExpired={signOut} />} />
        <Route path={tourPackagePath + '/:id'} element={<TourPackageProfilePage key="view" mode="view" onSessionExpired={signOut} />} />
        <Route path={tourPackagePath + '/:id/edit'} element={<TourPackageProfilePage key="edit" mode="edit" onSessionExpired={signOut} />} />
        {navigation.flatMap((group) => group.links.filter((link) => link !== masterFranchiseLink && link.path !== paymentPath && link.path !== tourPackagePath).map((link) => (
          <Route key={link.path} path={link.path} element={<UnavailableModule title={link.title} group={group.title} />} />
        )))}
      </Route>
      <Route path="*" element={<Navigate to={dashboardLink.path} replace />} />
    </Routes>
  )
}

export function Application() {
  return <BrowserRouter><Panel /></BrowserRouter>
}
