import { zodResolver } from '@hookform/resolvers/zod'
import { Check, ChevronDown, Eye, EyeOff, Plus } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import type { FormEvent, KeyboardEvent, ReactNode } from 'react'
import { useController } from 'react-hook-form'
import type { FieldPath, FieldValues } from 'react-hook-form'
import { Link, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { getFranchiseData, getFranchiseFinancialSummary, getMasterFranchiseOptions, saveFranchise, statusOf } from './api'
import type { FinancialSummary, Franchise, FranchiseFields, FranchiseList, MasterFranchise, PaymentList } from './api'
import { franchiseSchema } from './formSchemas'
import { franchiseLink } from './navigation'
import { ListingPagination, ResponsiveListing } from './ResponsiveListing'
import { Breadcrumbs, EmptyState, ErrorState, LoadingState, PageContainer, Toast } from './ui'
import { useInlineForm, ValidatedField } from './ValidatedField'

const base = franchiseLink.path
const dateFormat = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeZone: 'UTC' })
const dateTimeFormat = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' })
type SessionProps = { onSessionExpired: () => void }
type Result<T> = { data: T } | { error: number | undefined }

function useQuery<T>(suffix: string | null, load: (suffix: string, signal: AbortSignal) => Promise<T>, onSessionExpired: () => void) {
  const [attempt, setAttempt] = useState(0)
  const [result, setResult] = useState<Result<T> | null>(null)
  useEffect(() => {
    if (suffix === null) return
    const controller = new AbortController()
    load(suffix, controller.signal).then((data) => setResult({ data })).catch((error: unknown) => {
      if (controller.signal.aborted) return
      const status = statusOf(error)
      if (status === 401 || status === 403) onSessionExpired()
      else setResult({ error: status })
    })
    return () => controller.abort()
  }, [suffix, attempt, load, onSessionExpired])
  return { result, retry: () => { setResult(null); setAttempt((value) => value + 1) } }
}

const loadFranchiseList = (path: string, signal: AbortSignal) => getFranchiseData<FranchiseList>(path, signal)
const loadFranchiseProfile = (path: string, signal: AbortSignal) => getFranchiseData<{ data: Franchise }>(path, signal)

function Page({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
  return <PageContainer><Breadcrumbs title={title} group="Network Management" /><div className="master-heading"><h1>{title}</h1>{actions}</div>{children}</PageContainer>
}

export function FranchiseListPage({ onSessionExpired }: SessionProps) {
  const [params, setParams] = useSearchParams()
  const search = (params.get('search') ?? '').slice(0, 120)
  const sponsor = (params.get('sponsor') ?? '').slice(0, 16)
  const requestedPage = Number(params.get('page') ?? 1)
  const page = Number.isInteger(requestedPage) && requestedPage >= 1 ? requestedPage : 1
  const suffix = '?' + new URLSearchParams({ ...(search ? { search } : {}), ...(sponsor ? { sponsor } : {}), page: String(page) }).toString()
  const { result, retry } = useQuery(suffix, loadFranchiseList, onSessionExpired)
  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    const next = { ...(String(data.get('search') ?? '').trim() ? { search: String(data.get('search')).trim() } : {}), ...(String(data.get('sponsor') ?? '').trim() ? { sponsor: String(data.get('sponsor')).trim() } : {}) }
    setParams(next)
  }
  const pageLink = (number: number) => '?' + new URLSearchParams({ ...(search ? { search } : {}), ...(sponsor ? { sponsor } : {}), page: String(number) }).toString()
  return <Page title="Franchises" actions={<Link className="btn primary" to={base + '/new'}><Plus size={17} aria-hidden="true" />Add Franchise</Link>}>
    <section className="panel master-panel" aria-label="Franchise listing">
      <form key={suffix} className="master-search" onSubmit={submitSearch}>
        <div className="field"><label htmlFor="franchise-search">Search Franchises</label><input id="franchise-search" name="search" type="search" defaultValue={search} maxLength={120} placeholder="Name, ID, email or mobile" /></div>
        <div className="field"><label htmlFor="franchise-sponsor">Sponsor ID</label><input id="franchise-sponsor" name="sponsor" defaultValue={sponsor} maxLength={16} placeholder="PPMF100001" /></div>
        <button className="btn secondary">Search</button>{(search || sponsor) && <Link to={base} className="btn secondary">Clear</Link>}
      </form>
      {!result && <LoadingState message="Loading Franchises…" />}
      {result && 'error' in result && <ErrorState message="Could not load Franchises." retry={retry} />}
      {result && 'data' in result && <>
        {result.data.data.length === 0 ? (
          <EmptyState title={search || sponsor ? 'No matching Franchises' : 'No Franchises on this page'}>
            {page > 1 ? <Link to={pageLink(1)}>Go to the first page</Link> : 'Add a Franchise to get started.'}
          </EmptyState>
        ) : (
          <ResponsiveListing label="Franchise records" items={result.data.data} rowKey={(profile) => profile.id} columns={[
            { label: 'ID', card: 'identity', render: (profile) => <Link to={base + '/' + profile.id}>{profile.id}</Link> },
            { label: 'Name', card: 'title', render: (profile) => profile.name },
            { label: 'Email', render: (profile) => profile.email },
            { label: 'Sponsor', render: (profile) => <Link to="/network/master-franchises">{profile.sponsor.name}<br /><small>{profile.sponsor.id}</small></Link> },
            { label: 'Registered', render: (profile) => dateFormat.format(new Date(profile.registration_date)) },
            { label: 'Status', card: 'status', render: (profile) => <span className="badge master-status">{profile.status}</span> },
            { label: 'Actions', card: 'actions', render: (profile) => <div className="table-actions">
              <Link className="btn secondary" to={base + '/' + profile.id}>View</Link>
              <Link className="btn secondary" to={base + '/' + profile.id + '/edit'}>Edit</Link>
            </div> },
          ]} />
        )}
        <ListingPagination label="Franchise pagination" page={page} lastPage={result.data.meta.last_page} total={result.data.meta.total} pageLink={pageLink} />
      </>}
    </section>
  </Page>
}

const fields = [
  { name: 'name', label: 'Full name', autoComplete: 'name' }, { name: 'email', label: 'Email', inputMode: 'email', autoComplete: 'email' },
  { name: 'mobile', label: 'Mobile number', inputMode: 'tel', autoComplete: 'tel' }, { name: 'address', label: 'Address', autoComplete: 'street-address' },
  { name: 'city', label: 'City', autoComplete: 'address-level2' }, { name: 'state', label: 'State', autoComplete: 'address-level1' }, { name: 'pin_code', label: 'PIN code', inputMode: 'numeric', autoComplete: 'postal-code' },
] as const

function initials(name: string) {
  return name.trim().split(/\s+/).slice(0, 2).map((part) => Array.from(part)[0] ?? '').join('').toUpperCase()
}

type SponsorFieldProps<T extends FieldValues> = {
  validation: ReturnType<typeof useInlineForm<T>>
  name: FieldPath<T>
  options: MasterFranchise[]
  state: 'loading' | 'ready' | 'error'
  retry: () => void
  readOnly?: boolean
}

function SponsorField<T extends FieldValues>({ validation, name, options, state, retry, readOnly }: SponsorFieldProps<T>) {
  const { field, fieldState, formState } = useController({ name, control: validation.form.control })
  const [query, setQuery] = useState('')
  const [open, setOpen] = useState(false)
  const [interacted, setInteracted] = useState(false)
  const [highlight, setHighlight] = useState(0)
  const container = useRef<HTMLDivElement>(null)
  const selected = options.find((option) => option.id === field.value)
  const normalizedQuery = query.trim().toLocaleLowerCase()
  const filtered = options.filter((option) => !normalizedQuery || option.name.toLocaleLowerCase().includes(normalizedQuery) || option.id.toLocaleLowerCase().includes(normalizedQuery))
  const showFeedback = interacted || formState.isSubmitted
  const message = validation.serverErrors[name] ?? (showFeedback ? fieldState.error?.message : undefined)
  const valid = showFeedback && !message && Boolean(selected)
  const errorId = String(name) + '-error'

  useEffect(() => {
    function close(event: MouseEvent) {
      if (!container.current?.contains(event.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', close)
    return () => document.removeEventListener('mousedown', close)
  }, [])

  function choose(option: MasterFranchise) {
    field.onChange(option.id)
    validation.clearServerError(name)
    setQuery(`${option.name} (${option.id})`)
    setInteracted(true)
    setOpen(false)
  }

  function handleKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === 'ArrowDown') {
      event.preventDefault()
      setOpen(true)
      setHighlight((value) => Math.min(value + 1, Math.max(filtered.length - 1, 0)))
    } else if (event.key === 'ArrowUp') {
      event.preventDefault()
      setHighlight((value) => Math.max(value - 1, 0))
    } else if (event.key === 'Enter' && open && filtered[highlight]) {
      event.preventDefault()
      choose(filtered[highlight])
    } else if (event.key === 'Escape') {
      setOpen(false)
    }
  }

  return <div className="field sponsor-field" ref={container}>
    <label htmlFor={String(name)}>Master Franchise sponsor<span className="field-required" aria-hidden="true"> *</span></label>
    <div className="sponsor-combobox-wrap">
      <input id={String(name)} role="combobox" aria-autocomplete="list" aria-expanded={open} aria-controls="master-franchise-sponsor-list" aria-invalid={Boolean(message)} aria-describedby={message ? errorId : undefined} data-valid={valid || undefined} value={query} placeholder="Search by name or ID" autoComplete="off" readOnly={readOnly} onFocus={() => !readOnly && setOpen(true)} onKeyDown={handleKeyDown} onChange={(event) => {
        const value = event.target.value
        setQuery(value)
        setOpen(true)
        setHighlight(0)
        setInteracted(true)
        validation.clearServerError(name)
        if (value !== (selected ? `${selected.name} (${selected.id})` : '')) field.onChange('')
      }} onBlur={() => { setInteracted(true); field.onBlur() }} />
      {valid && <Check className="field-check" size={15} aria-hidden="true" />}
      <ChevronDown className="sponsor-chevron" size={17} aria-hidden="true" />
      {open && !readOnly && <div className="sponsor-menu" id="master-franchise-sponsor-list" role="listbox" aria-label="Master Franchise sponsors">
        {state === 'loading' && <div className="sponsor-state">Loading Master Franchises…</div>}
        {state === 'error' && <div className="sponsor-state sponsor-error">Could not load sponsors.<button type="button" className="btn secondary" onMouseDown={(event) => event.preventDefault()} onClick={retry}>Try again</button></div>}
        {state === 'ready' && options.length === 0 && <div className="sponsor-state">No Master Franchises are available.</div>}
        {state === 'ready' && options.length > 0 && filtered.length === 0 && <div className="sponsor-state">No sponsors match “{query}”.</div>}
        {state === 'ready' && filtered.map((option, index) => <button type="button" role="option" aria-selected={option.id === field.value} className={`sponsor-option${index === highlight ? ' is-highlighted' : ''}`} key={option.id} onMouseDown={(event) => event.preventDefault()} onClick={() => choose(option)} onMouseEnter={() => setHighlight(index)}>
          <span className="sponsor-avatar" aria-hidden="true">{initials(option.name)}</span><span className="sponsor-option-info"><strong>{option.name}</strong><small>{option.id}</small></span><span className="badge master-status">{option.status}</span>
        </button>)}
      </div>}
    </div>
    <div className="field-feedback" aria-live="polite">{message && <span id={errorId} className="field-error">{message}</span>}</div>
  </div>
}

function FranchiseForm({ profile, onSessionExpired }: SessionProps & { profile?: Franchise }) {
  const navigate = useNavigate(); const submitting = useRef(false); const [visible, setVisible] = useState(false); const [error, setError] = useState(''); const [sponsors, setSponsors] = useState<MasterFranchise[]>([]); const [sponsorState, setSponsorState] = useState<'loading' | 'ready' | 'error'>(profile ? 'ready' : 'loading'); const [sponsorAttempt, setSponsorAttempt] = useState(0)
  useEffect(() => { if (profile) return; const controller = new AbortController(); getMasterFranchiseOptions(controller.signal).then((response) => { setSponsors(response.data); setSponsorState('ready') }).catch(() => { if (!controller.signal.aborted) setSponsorState('error') }); return () => controller.abort() }, [profile, sponsorAttempt])
  const validation = useInlineForm({ resolver: zodResolver(franchiseSchema(!profile)), defaultValues: { name: profile?.name ?? '', email: profile?.email ?? '', mobile: profile?.mobile ?? '', address: profile?.address ?? '', city: profile?.city ?? '', state: profile?.state ?? '', pin_code: profile?.pin_code ?? '', master_franchise_id: profile?.sponsor.id ?? '', password: '', password_confirmation: '', initial_payment_method: 'cash' as const, initial_transaction_reference: '', initial_payment_date: today(), initial_payment_remarks: '', initial_payment_proof: undefined, initial_payment_confirm_received: false } }, [...fields.map((field) => field.name), 'master_franchise_id', 'password', 'password_confirmation', 'initial_payment_method', 'initial_transaction_reference', 'initial_payment_date', 'initial_payment_remarks', 'initial_payment_proof', 'initial_payment_confirm_received'] as const)
  const { handleSubmit, watch, setValue, clearErrors, register, formState: { isSubmitting: pending, errors: formErrors } } = validation.form
  const paymentMethod = watch('initial_payment_method')
  useEffect(() => { if (paymentMethod === 'cash') { setValue('initial_transaction_reference', ''); clearErrors('initial_transaction_reference') } }, [paymentMethod, setValue, clearErrors])
  async function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); if (submitting.current) return; submitting.current = true; try { await handleSubmit(async (formValues) => { try { const { password, password_confirmation, master_franchise_id, initial_payment_method, initial_transaction_reference, initial_payment_date, initial_payment_remarks, initial_payment_proof, initial_payment_confirm_received, ...contact } = formValues; const values = profile ? contact : { ...contact, master_franchise_id, password, password_confirmation, initial_payment_amount_paise: 5900000, initial_payment_method, initial_transaction_reference: initial_payment_method === 'cash' ? undefined : initial_transaction_reference, initial_payment_date, initial_payment_remarks, initial_payment_proof, initial_payment_confirm_received }; const saved = await saveFranchise(values as FranchiseFields & { password?: string; password_confirmation?: string }, profile?.id); navigate(base + '/' + saved.id, { replace: true, state: { notice: profile ? 'Franchise updated.' : 'Franchise registered with full payment.' } }) } catch (failure) { const status = statusOf(failure); if (status === 401 || status === 403) return onSessionExpired(); validation.applyServerErrors(failure); setError(status === 422 ? 'Check the highlighted fields and try again.' : 'The save could not be confirmed. Please try again.') } }, () => setError(''))(event) } finally { submitting.current = false } }
  return <form className="panel master-panel master-form" noValidate onSubmit={submit} aria-busy={pending}>{error && <p className="form-error" role="alert">{error}</p>}{!profile && <section className="fee-summary" aria-labelledby="fee-summary-title"><div><h2 id="fee-summary-title">Franchise registration fee</h2><p className="master-hint">The initial payment is fixed at ₹59,000.00 and must be confirmed during registration.</p></div><dl><div><dt>Base fee</dt><dd>₹50,000.00</dd></div><div><dt>GST (18%)</dt><dd>₹9,000.00</dd></div><div className="fee-total"><dt>Total payable</dt><dd>₹59,000.00</dd></div></dl></section>}<fieldset className="master-fields"><legend>Contact details</legend>{fields.map((field) => <ValidatedField key={field.name} {...field} validation={validation} readOnly={pending} />)}{profile ? <div className="field"><label>Master Franchise sponsor</label><div className="sponsor-selected-static"><span className="sponsor-avatar" aria-hidden="true">{initials(profile.sponsor.name)}</span><span><strong>{profile.sponsor.name}</strong><small>{profile.sponsor.id}</small></span><span className="badge master-status">{profile.status}</span></div></div> : <SponsorField validation={validation} name="master_franchise_id" options={sponsors} state={sponsorState} retry={() => { setSponsorState('loading'); setSponsorAttempt((value) => value + 1) }} readOnly={pending} />}</fieldset>{!profile && <><fieldset className="master-fields"><legend>Payment details</legend><ValidatedField validation={validation} name="initial_payment_method" label="Payment method" as="select" options={[{ value: 'cash', label: 'Cash' }, { value: 'upi', label: 'UPI' }, { value: 'bank_transfer', label: 'Bank transfer' }, { value: 'cheque', label: 'Cheque' }]} readOnly={pending} />{paymentMethod !== 'cash' && <ValidatedField validation={validation} name="initial_transaction_reference" label={paymentMethod === 'upi' ? 'UPI Transaction ID' : paymentMethod === 'bank_transfer' ? 'Bank Transaction / UTR Number' : 'Cheque Number'} readOnly={pending} />}<ValidatedField validation={validation} name="initial_payment_date" label="Payment date" type="date" readOnly={pending} /><div className="field"><label htmlFor="initial-payment-proof">Payment proof <span className="master-hint">(optional)</span></label><input id="initial-payment-proof" type="file" accept="application/pdf,image/jpeg,image/png" disabled={pending} {...register('initial_payment_proof')} />{(formErrors.initial_payment_proof?.message || validation.serverErrors.initial_payment_proof) && <span className="field-error">{String(formErrors.initial_payment_proof?.message || validation.serverErrors.initial_payment_proof)}</span>}</div><ValidatedField validation={validation} name="initial_payment_remarks" label="Remarks" required={false} readOnly={pending} /><label className="checkbox-field"><input type="checkbox" {...register('initial_payment_confirm_received')} disabled={pending} /> <span>I confirm that the full ₹59,000.00 payment has been received.</span></label>{formErrors.initial_payment_confirm_received?.message && <span className="field-error">{String(formErrors.initial_payment_confirm_received.message)}</span>}</fieldset><fieldset className="master-fields master-credentials"><legend>Login credentials</legend><ValidatedField validation={validation} name="password" label="Password" type={visible ? 'text' : 'password'} autoComplete="new-password" readOnly={pending} action={<button className="icon-btn" type="button" onClick={() => setVisible(!visible)} aria-label={visible ? 'Hide password' : 'Show password'}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button>} /><ValidatedField validation={validation} name="password_confirmation" label="Confirm password" type={visible ? 'text' : 'password'} autoComplete="new-password" readOnly={pending} /><p className="master-hint">Use at least 12 characters and no more than 72 bytes.</p></fieldset></>}{<div className="master-actions"><button className="btn primary" disabled={pending}>{pending ? 'Saving…' : profile ? 'Save changes' : 'Register Franchise'}</button><Link className="btn secondary" to={profile ? base + '/' + profile.id : base}>Cancel</Link></div>}</form>
}

const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' })
const moneyValue = (paise: number) => money.format(paise / 100)
const today = () => new Date().toISOString().slice(0, 10)
const paymentStatusLabel: Record<string, string> = { payment_pending: 'Payment Pending', partially_paid: 'Partially Paid', success: 'Success', pending_approval: 'Pending Approval', rejected: 'Rejected' }

function FinancialSection({ profile, onSessionExpired }: SessionProps & { profile: Franchise }) {
  const [summary, setSummary] = useState<FinancialSummary | null>(null)
  const [payments] = useState<PaymentList | null>(null)
  const [loadError, setLoadError] = useState(false)

  async function load() {
    try {
      setLoadError(false)
      setSummary(await getFranchiseFinancialSummary(profile.id))
    } catch (failure) {
      if (statusOf(failure) === 401 || statusOf(failure) === 403) onSessionExpired()
      else setLoadError(true)
    }
  }
  // The loader synchronizes this view with the API whenever the profile changes.
  // eslint-disable-next-line react-hooks/set-state-in-effect, react-hooks/exhaustive-deps
  useEffect(() => { void load() }, [profile.id])

  return <section className="panel master-panel financial-section" aria-labelledby="financial-title">
    <div className="master-heading"><h2 id="financial-title">Registration Fee & Membership</h2></div>
    {loadError && <ErrorState message="Could not load financial details." retry={() => { void load() }} />}
    {!loadError && !summary && <LoadingState message="Loading financial details…" />}
    {summary && <>
      <dl className="financial-summary-grid"><div><dt>Total Registration Fee</dt><dd>{moneyValue(summary.total_amount_paise)}</dd></div><div><dt>Payment Status</dt><dd><span className="badge payment-status">{paymentStatusLabel[summary.payment_status]}</span></dd></div><div><dt>Membership Status</dt><dd><span className="badge membership-status">{summary.membership.status}</span></dd></div><div><dt>Membership Duration</dt><dd>{summary.membership.validity_duration_months} months</dd></div></dl>
      <h3 className="financial-history-title">Payment history</h3>{!payments?.data.length ? <EmptyState title="No payments recorded">No approved or pending registration payments exist.</EmptyState> : <div className="master-table-scroll" tabIndex={0} role="region" aria-label="Payment history"><table className="master-table"><thead><tr><th>Payment</th><th>Amount</th><th>Method</th><th>Date</th><th>Status</th><th>Receipt</th></tr></thead><tbody>{payments.data.map((payment) => <tr key={payment.payment_id}><td>{payment.payment_id.slice(0, 8)}</td><td>{moneyValue(payment.amount_paise)}</td><td>{payment.payment_method}</td><td>{payment.payment_date}</td><td><span className="badge payment-status">{paymentStatusLabel[payment.status]}</span></td><td>{payment.receipt_number ?? '—'}</td></tr>)}</tbody></table></div>}
    </>}
  </section>
}

export function FranchiseProfilePage({ mode, onSessionExpired }: SessionProps & { mode: 'new' | 'view' | 'edit' }) {
  const { id } = useParams(); const location = useLocation(); const navigate = useNavigate(); const { result, retry } = useQuery(mode === 'new' ? null : '/' + encodeURIComponent(id ?? ''), loadFranchiseProfile, onSessionExpired); const profile = result && 'data' in result ? result.data.data : undefined; const notice = typeof location.state?.notice === 'string' ? location.state.notice : null; const title = mode === 'new' ? 'Add Franchise' : mode === 'edit' ? 'Edit Franchise' : 'Franchise details'
  return <Page title={title} actions={<Link className="btn secondary" to={base}>Back to list</Link>}>{mode !== 'new' && !result && <LoadingState message="Loading Franchise…" />}{mode !== 'new' && result && 'error' in result && (result.error === 404 ? <EmptyState title="Franchise not found">Check the ID or return to the listing.</EmptyState> : <ErrorState message="Could not load the Franchise." retry={retry} />)}{(mode === 'new' || (mode === 'edit' && profile)) && <FranchiseForm key={profile?.id ?? 'new'} profile={profile} onSessionExpired={onSessionExpired} />}{mode === 'view' && profile && <><section className="panel master-panel master-profile"><div className="master-heading"><div><h2>{profile.name}</h2><p className="master-hint">{profile.id}</p></div><Link className="btn primary" to={base + '/' + profile.id + '/edit'}>Edit details</Link></div><dl className="master-fields">{fields.filter(({ name }) => name !== 'name').map(({ name, label }) => <div key={name}><dt>{label}</dt><dd>{profile[name]}</dd></div>)}<div><dt>Master Franchise sponsor</dt><dd>{profile.sponsor.name} ({profile.sponsor.id})</dd></div><div><dt>Account status</dt><dd><span className="badge master-status">{profile.status}</span></dd></div><div><dt>Registration date</dt><dd>{dateFormat.format(new Date(profile.registration_date))}</dd></div><div><dt>Created by</dt><dd>{profile.created_by.name} ({profile.created_by.id})</dd></div><div><dt>Created (UTC)</dt><dd>{dateTimeFormat.format(new Date(profile.created_at))}</dd></div></dl></section><FinancialSection profile={profile} onSessionExpired={onSessionExpired} /></> }<Toast variant="success" message={notice} dismiss={() => navigate(location.pathname, { replace: true, state: null })} /></Page>
}
