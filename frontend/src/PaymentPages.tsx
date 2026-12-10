import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { approvePayment, getPendingPayments, rejectPayment, statusOf } from './api'
import type { PaymentList } from './api'
import { ErrorState, EmptyState, LoadingState, PageContainer, Breadcrumbs } from './ui'

type Props = { onSessionExpired: () => void }
const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' })
const displayMoney = (paise: number) => money.format(paise / 100)

export function PaymentApprovalPage({ onSessionExpired }: Props) {
  const [result, setResult] = useState<PaymentList | null>(null)
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState<string | null>(null)
  const [notice, setNotice] = useState('')

  async function load() {
    try { setError(false); setResult(await getPendingPayments()) }
    catch (failure) { if ([401, 403].includes(statusOf(failure) ?? 0)) onSessionExpired(); else setError(true) }
  }
  // The loader synchronizes this page with the payment approval API.
  // eslint-disable-next-line react-hooks/set-state-in-effect, react-hooks/exhaustive-deps
  useEffect(() => { void load() }, [])

  async function approve(id: string) {
    setBusy(id); setNotice('')
    try { await approvePayment(id); setNotice('Payment approved successfully. The registration balance was updated.'); await load() }
    catch (failure) { if ([401, 403].includes(statusOf(failure) ?? 0)) onSessionExpired(); else setNotice('The payment could not be approved. Refresh and try again.') }
    finally { setBusy(null) }
  }
  async function reject(id: string) {
    const reason = window.prompt('Enter a rejection reason (required):')?.trim()
    if (!reason) return
    setBusy(id); setNotice('')
    try { await rejectPayment(id, reason); setNotice('Payment rejected.'); await load() }
    catch (failure) { if ([401, 403].includes(statusOf(failure) ?? 0)) onSessionExpired(); else setNotice('The payment could not be rejected. Refresh and try again.') }
    finally { setBusy(null) }
  }

  return <PageContainer><Breadcrumbs title="Payment approvals" group="Business Management" /><div className="master-heading"><div><h1>Payment approvals</h1><p className="master-hint">Review Master Franchise-submitted registration payments before membership activation.</p></div></div>
    <section className="panel master-panel" aria-label="Pending payment approvals">
      {notice && <p className="form-success" role="status">{notice}</p>}
      {error && <ErrorState message="Could not load pending payments." retry={() => { void load() }} />}
      {!error && !result && <LoadingState message="Loading pending payments…" />}
      {result && result.data.length === 0 && <EmptyState title="No pending payments">All submitted payments have been reviewed.</EmptyState>}
      {result && result.data.length > 0 && <div className="master-table-scroll" tabIndex={0} role="region" aria-label="Pending payment table"><table className="master-table"><thead><tr><th>Payment</th><th>Franchise</th><th>Submitted by</th><th>Amount</th><th>Method</th><th>Date</th><th>Actions</th></tr></thead><tbody>{result.data.map((payment) => <tr key={payment.payment_id}><td><code>{payment.payment_id.slice(0, 8)}</code></td><td><Link to={`/network/franchises/${payment.franchise_id}`}>{payment.franchise_id}</Link></td><td>{payment.submitted_by?.name ?? '—'}</td><td>{displayMoney(payment.amount_paise)}</td><td>{payment.payment_method}</td><td>{payment.payment_date}</td><td><div className="table-actions"><button className="btn primary" type="button" disabled={busy === payment.payment_id} onClick={() => void approve(payment.payment_id)}>{busy === payment.payment_id ? 'Saving…' : 'Approve'}</button><button className="btn secondary" type="button" disabled={busy === payment.payment_id} onClick={() => void reject(payment.payment_id)}>Reject</button></div></td></tr>)}</tbody></table></div>}
    </section>
  </PageContainer>
}
