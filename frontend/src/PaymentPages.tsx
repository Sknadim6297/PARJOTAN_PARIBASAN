import { useCallback, useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { approvePayment, getPendingPayments, rejectPayment, statusOf } from './api'
import type { PaymentList } from './api'
import { ListingPagination, ResponsiveListing } from './ResponsiveListing'
import { ErrorState, EmptyState, LoadingState, PageContainer, Breadcrumbs } from './ui'

type Props = { onSessionExpired: () => void }
const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' })
const displayMoney = (paise: number) => money.format(paise / 100)

export function PaymentApprovalPage({ onSessionExpired }: Props) {
  const [params] = useSearchParams()
  const requestedPage = Number(params.get('page') ?? 1)
  const page = Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1
  const [result, setResult] = useState<PaymentList | null>(null)
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState<string | null>(null)
  const [notice, setNotice] = useState('')

  const load = useCallback((signal?: AbortSignal) => {
    return getPendingPayments(signal, page).then((data) => {
      if (!signal?.aborted) { setResult(data); setError(false) }
    }).catch((failure: unknown) => {
      if (signal?.aborted) return
      if ([401, 403].includes(statusOf(failure) ?? 0)) onSessionExpired()
      else setError(true)
    })
  }, [onSessionExpired, page])

  useEffect(() => {
    const controller = new AbortController()
    void load(controller.signal)
    return () => controller.abort()
  }, [load])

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

  const current = result?.meta.current_page === page ? result : null
  return <PageContainer><Breadcrumbs title="Payment approvals" group="Business Management" /><div className="master-heading"><div><h1>Payment approvals</h1><p className="master-hint">Review Master Franchise-submitted registration payments before membership activation.</p></div></div>
    <section className="panel master-panel" aria-label="Pending payment approvals">
      {notice && <p className="form-success" role="status">{notice}</p>}
      {error && <ErrorState message="Could not load pending payments." retry={() => { void load() }} />}
      {!error && !current && <LoadingState message="Loading pending payments…" />}
      {current && current.data.length === 0 && <EmptyState title={page > 1 ? 'No pending payments on this page' : 'No pending payments'}>
        {page > 1 ? <Link to="?page=1">Go to the first page</Link> : 'All submitted payments have been reviewed.'}
      </EmptyState>}
      {current && current.data.length > 0 && (
        <ResponsiveListing label="Pending payment records" items={current.data} rowKey={(payment) => payment.payment_id} columns={[
          { label: 'Payment', card: 'identity', render: (payment) => <code>{payment.payment_id.slice(0, 8)}</code> },
          { label: 'Franchise', render: (payment) => <Link to={`/network/franchises/${payment.franchise_id}`}>{payment.franchise_id}</Link> },
          { label: 'Submitted by', render: (payment) => payment.submitted_by?.name ?? '—' },
          { label: 'Amount', card: 'title', render: (payment) => displayMoney(payment.amount_paise) },
          { label: 'Method', render: (payment) => payment.payment_method },
          { label: 'Date', render: (payment) => payment.payment_date },
          { label: 'Actions', card: 'actions', render: (payment) => <div className="table-actions">
            <button className="btn primary" type="button" disabled={busy === payment.payment_id} onClick={() => void approve(payment.payment_id)}>
              {busy === payment.payment_id ? 'Saving…' : 'Approve'}
            </button>
            <button className="btn secondary" type="button" disabled={busy === payment.payment_id} onClick={() => void reject(payment.payment_id)}>Reject</button>
          </div> },
        ]} />
      )}
      {current && <ListingPagination label="Payments pagination" page={page} lastPage={current.meta.last_page}
        total={current.meta.total} pageLink={(number) => '?page=' + number} />}
    </section>
  </PageContainer>
}
