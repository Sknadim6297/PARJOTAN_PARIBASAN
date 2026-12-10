import { ChartNoAxesCombined, CircleDollarSign, Clock3, Network, Package, Store, UserRoundCheck, Users, Wallet } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getDashboard, statusOf } from './api'
import type { DashboardData, Metric } from './api'
import { masterFranchiseLink } from './navigation'
import { Breadcrumbs, EmptyState, ErrorState, LoadingState, PageContainer } from './ui'

const metrics = [
  { key: 'master_franchises', title: 'Total Master Franchises', icon: Network },
  { key: 'franchises', title: 'Total Franchises', icon: Store },
  { key: 'active_franchises', title: 'Active Memberships', icon: UserRoundCheck },
  { key: 'inactive_franchises', title: 'Inactive Memberships', icon: Clock3 },
  { key: 'expired_franchises', title: 'Expired Franchises', icon: Clock3 },
  { key: 'fully_paid_franchises', title: 'Fully Paid Franchises', icon: CircleDollarSign },
  { key: 'partially_paid_franchises', title: 'Partially Paid Franchises', icon: CircleDollarSign },
  { key: 'unpaid_franchises', title: 'Unpaid Franchises', icon: Wallet },
  { key: 'pending_payment_approvals', title: 'Pending Payment Approvals', icon: Clock3 },
  { key: 'customers', title: 'Total Customers', icon: Users },
  { key: 'packages', title: 'Total Packages', icon: Package },
  { key: 'registration_fee_collections_paise', title: 'Registration Fee Collections', icon: Wallet },
  { key: 'outstanding_registration_fees_paise', title: 'Outstanding Registration Fees', icon: CircleDollarSign },
] as const

const count = new Intl.NumberFormat('en-IN')
const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' })

function formatMetric(key: Metric, value: number) {
  return key.endsWith('_paise') ? currency.format(value / 100) : count.format(value)
}

export function Dashboard({ onSessionExpired }: { onSessionExpired: () => void }) {
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState<DashboardData | 'error' | null>(null)

  useEffect(() => {
    const controller = new AbortController()
    getDashboard(controller.signal).then(setResult).catch((error: unknown) => {
      if (controller.signal.aborted) return
      if (statusOf(error) === 401 || statusOf(error) === 403) onSessionExpired()
      else setResult('error')
    })
    return () => { controller.abort() }
  }, [attempt, onSessionExpired])

  return (
    <PageContainer>
      <Breadcrumbs title="Dashboard" />
      <h1>Dashboard</h1>
      <p className="page-intro">Monitor your network, packages and registration fees.</p>
      {result === null && <LoadingState message="Loading dashboard…" />}
      {result === 'error' && <ErrorState message="Could not load the dashboard." retry={() => {
        setResult(null)
        setAttempt(attempt + 1)
      }} />}
      {result && result !== 'error' && (
        <>
          <div className="notice"><span aria-hidden="true" />Master Franchise and Franchise counts are live. Financial, customer and expiry metrics remain unavailable until their approved modules are implemented.</div>
          <section aria-label="Business metrics" className="metrics">
            {metrics.map(({ key, title, icon: Icon }) => (
              <article className="metric" key={key}>
                <span className="metric-icon"><Icon size={19} aria-hidden="true" /></span>
                <h2>{title}</h2>
                <strong>{formatMetric(key, result.metrics[key])}</strong>
              </article>
            ))}
          </section>
          <div className="dashboard-panels">
            <section className="panel" aria-labelledby="revenue-title">
              <h2 id="revenue-title"><ChartNoAxesCombined size={18} aria-hidden="true" />Revenue Overview</h2>
              <EmptyState title="No revenue data">Revenue will appear here once payments are available.</EmptyState>
            </section>
            <section className="panel" aria-labelledby="registrations-title">
              <h2 id="registrations-title">Recent Registrations</h2>
              {!result.recent_registrations.length ? <EmptyState title="No registrations to show">Network registrations will appear here when available.</EmptyState> : <ul className="recent-list">{result.recent_registrations.map((item) => <li key={item.type + item.id}><Link to={item.type === 'franchise' ? '/network/franchises/' + item.id : masterFranchiseLink.path + '/' + item.id}>{item.name}</Link><span>{item.id} · {item.type === 'franchise' ? 'Franchise' : 'Master Franchise'} · {item.registration_date}</span></li>)}</ul>}
            </section>
          </div>
          <section className="panel quick-actions" aria-labelledby="actions-title">
            <h2 id="actions-title">Quick Actions</h2>
            <p><Link to={masterFranchiseLink.path + '/new'}>Add Master Franchise</Link> <span aria-hidden="true">·</span> <Link to="/network/franchises/new">Add Franchise</Link></p>
          </section>
        </>
      )}
    </PageContainer>
  )
}

export function UnavailableModule({ title, group }: { title: string; group: string }) {
  return (
    <PageContainer>
      <Breadcrumbs title={title} group={group} />
      <h1>{title}</h1>
      <span className="badge">Not implemented</span>
      <div className="panel placeholder">
        <EmptyState title="This module isn’t available yet">There are no actions to take in this module.</EmptyState>
        <Link className="btn secondary" to="/dashboard">Back to dashboard</Link>
      </div>
    </PageContainer>
  )
}
