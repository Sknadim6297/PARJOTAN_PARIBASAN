import { zodResolver } from '@hookform/resolvers/zod'
import { Eye, EyeOff, Plus } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { Link, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { getMasterFranchiseData, saveMasterFranchise, statusOf } from './api'
import type { MasterFranchise, MasterFranchiseFields, MasterFranchiseList } from './api'
import { masterFranchiseSchema } from './formSchemas'
import { masterFranchiseLink } from './navigation'
import { Breadcrumbs, EmptyState, ErrorState, LoadingState, PageContainer, Toast } from './ui'
import { useInlineForm, ValidatedField } from './ValidatedField'

const base = masterFranchiseLink.path
const dateFormat = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeZone: 'UTC' })
const dateTimeFormat = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'UTC' })

type SessionProps = { onSessionExpired: () => void }
type Result<T> = { data: T } | { error: number | undefined }

function useMasterQuery<T>(suffix: string | null, onSessionExpired: () => void) {
  const [attempt, setAttempt] = useState(0)
  const [settled, setSettled] = useState<{ key: string; result: Result<T> } | null>(null)
  const key = suffix + ':' + attempt

  useEffect(() => {
    if (suffix === null) return
    const controller = new AbortController()
    getMasterFranchiseData<T>(suffix, controller.signal).then((data) => {
      if (!controller.signal.aborted) setSettled({ key, result: { data } })
    }).catch((error: unknown) => {
      if (controller.signal.aborted) return
      const status = statusOf(error)
      if (status === 401 || status === 403) onSessionExpired()
      else setSettled({ key, result: { error: status } })
    })
    return () => controller.abort()
  }, [suffix, key, onSessionExpired])

  return {
    result: settled?.key === key ? settled.result : null,
    retry: () => setAttempt((previous) => previous + 1),
  }
}

function MasterPage({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
  return (
    <PageContainer>
      <Breadcrumbs title={title} group="Network Management" />
      <div className="master-heading">
        <h1>{title}</h1>
        {actions}
      </div>
      {children}
    </PageContainer>
  )
}

export function MasterFranchiseListPage({ onSessionExpired }: SessionProps) {
  const [params, setParams] = useSearchParams()
  const search = (params.get('search') ?? '').slice(0, 120)
  const requestedPage = Number(params.get('page') ?? 1)
  const page = Number.isInteger(requestedPage) && requestedPage >= 1 && requestedPage <= 1_000_000 ? requestedPage : 1
  const { result, retry } = useMasterQuery<MasterFranchiseList>(
    '?' + new URLSearchParams({ search, page: String(page) }).toString(),
    onSessionExpired,
  )

  function submitSearch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const term = String(new FormData(event.currentTarget).get('search') ?? '').trim()
    setParams(term ? { search: term } : {})
  }

  function pageLink(number: number) {
    return '?' + new URLSearchParams({ ...(search ? { search } : {}), page: String(number) }).toString()
  }

  return (
    <MasterPage title="Master Franchises" actions={
      <Link className="btn primary" to={base + '/new'}><Plus size={17} aria-hidden="true" />Add Master Franchise</Link>
    }>
      <section className="panel master-panel" aria-label="Master Franchise listing">
        <form key={search} className="master-search" onSubmit={submitSearch}>
          <div className="field">
            <label htmlFor="master-search">Search Master Franchises</label>
            <input id="master-search" name="search" type="search" defaultValue={search} maxLength={120}
              placeholder="Name, ID, email or mobile" />
          </div>
          <button className="btn secondary">Search</button>
          {search && <Link to={base} className="btn secondary">Clear</Link>}
        </form>
        {!result && <LoadingState message="Loading Master Franchises…" />}
        {result && 'error' in result && <ErrorState message="Could not load Master Franchises." retry={retry} />}
        {result && 'data' in result && (
          <>
            {result.data.data.length === 0 ? (
              <EmptyState title={search ? 'No matching Master Franchises' : 'No Master Franchises on this page'}>
                {page > 1 ? <Link to={pageLink(1)}>Go to the first page</Link>
                  : search ? 'Try a different search.' : 'Add a Master Franchise to get started.'}
              </EmptyState>
            ) : (
              <div className="master-table-scroll" tabIndex={0} role="region" aria-label="Master Franchise table">
                <table className="master-table" aria-label="Master Franchises">
                  <thead><tr>
                    <th scope="col">ID</th><th scope="col">Name</th><th scope="col">Email</th>
                    <th scope="col">Mobile</th><th scope="col">Registered</th><th scope="col">Status</th>
                  </tr></thead>
                  <tbody>{result.data.data.map((profile) => (
                    <tr key={profile.id}>
                      <td><Link to={base + '/' + profile.id}>{profile.id}</Link></td>
                      <td>{profile.name}</td><td>{profile.email}</td><td>{profile.mobile}</td>
                      <td>{dateFormat.format(new Date(profile.registration_date))}</td>
                      <td><span className="badge master-status">{profile.status}</span></td>
                    </tr>
                  ))}</tbody>
                </table>
              </div>
            )}
            {result.data.meta.total > 0 && (
              <nav className="master-pagination" aria-label="Master Franchise pagination">
                <span>{result.data.meta.total} results</span>
                <div>
                  {page > 1 && <Link className="btn secondary" to={pageLink(page - 1)}>Previous</Link>}
                  <span>Page {page} of {result.data.meta.last_page}</span>
                  {page < result.data.meta.last_page && <Link className="btn secondary" to={pageLink(page + 1)}>Next</Link>}
                </div>
              </nav>
            )}
          </>
        )}
      </section>
    </MasterPage>
  )
}

const fields = [
  { name: 'name', label: 'Full name', autoComplete: 'name' },
  { name: 'email', label: 'Email', inputMode: 'email', autoComplete: 'email' },
  { name: 'mobile', label: 'Mobile number', inputMode: 'tel', autoComplete: 'tel' },
  { name: 'address', label: 'Address', autoComplete: 'street-address' },
  { name: 'city', label: 'City', autoComplete: 'address-level2' },
  { name: 'state', label: 'State', autoComplete: 'address-level1' },
  { name: 'pin_code', label: 'PIN code', inputMode: 'numeric', autoComplete: 'postal-code' },
] as const satisfies readonly {
  name: keyof MasterFranchiseFields; label: string; inputMode?: 'email' | 'tel' | 'numeric'; autoComplete: string
}[]

const credentialFields = [
  { name: 'password', label: 'Password' },
  { name: 'password_confirmation', label: 'Confirm password' },
] as const

const contactFieldOrder = fields.map(({ name }) => name)
const creationFieldOrder = [...contactFieldOrder, ...credentialFields.map(({ name }) => name)]
const createSchema = masterFranchiseSchema(true)
const editSchema = masterFranchiseSchema(false)

function ProfileForm({ profile, onSessionExpired }: SessionProps & { profile?: MasterFranchise }) {
  const navigate = useNavigate()
  const submitting = useRef(false)
  const [visible, setVisible] = useState(false)
  const [error, setError] = useState('')
  const validation = useInlineForm({
    resolver: zodResolver(profile ? editSchema : createSchema),
    defaultValues: {
      name: profile?.name ?? '',
      email: profile?.email ?? '',
      mobile: profile?.mobile ?? '',
      address: profile?.address ?? '',
      city: profile?.city ?? '',
      state: profile?.state ?? '',
      pin_code: profile?.pin_code ?? '',
      password: '',
      password_confirmation: '',
    },
  }, profile ? contactFieldOrder : creationFieldOrder)
  const { handleSubmit, getFieldState, trigger, formState: { isSubmitting: pending, isSubmitted } } = validation.form
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (submitting.current) return
    submitting.current = true
    try {
      await handleSubmit(async ({ password, password_confirmation, ...contact }) => {
        setError('')
        try {
          const values = profile ? contact : { ...contact, password, password_confirmation }
          const saved = await saveMasterFranchise(values, profile?.id)
          navigate(base + '/' + saved.id, {
            replace: true,
            state: { notice: profile ? 'Master Franchise updated.' : 'Master Franchise registered.' },
          })
        } catch (failure) {
          const status = statusOf(failure)
          if (status === 401 || status === 403) {
            onSessionExpired()
            return
          }
          validation.applyServerErrors(failure)
          if (status === 422) setError('Check the highlighted fields and try again.')
          else if (status === 409) setError('No more IDs are available. The account was not created.')
          else if (status === 419) setError('Your session could not be verified. Try again.')
          else if (status === 404) setError('This Master Franchise could not be found.')
          else setError('The save could not be confirmed. Check the listing before trying again.')
        }
      }, () => setError(''))(event)
    } finally {
      submitting.current = false
    }
  }

  function revalidateConfirmation() {
    const confirmation = getFieldState('password_confirmation')
    if (isSubmitted || confirmation.isDirty || confirmation.isTouched) void trigger('password_confirmation')
  }

  return (
    <form className="panel master-panel master-form" noValidate onSubmit={submit} aria-busy={pending}>
      {error && <p className="form-error" role="alert">{error}</p>}
      <fieldset className="master-fields">
        <legend>Contact details</legend>
        {fields.map((field) => (
          <ValidatedField key={field.name} {...field} validation={validation} readOnly={pending} />
        ))}
      </fieldset>
      {!profile && (
        <fieldset className="master-fields master-credentials">
          <legend>Login credentials</legend>
          {credentialFields.map(({ name, label }) => (
            <ValidatedField key={name} name={name} label={label} validation={validation}
              type={visible ? 'text' : 'password'} autoComplete="new-password" readOnly={pending}
              hintId="master-password-hint" onValueChange={name === 'password' ? revalidateConfirmation : undefined}
              action={name === 'password' && (
                <button className="icon-btn" type="button"
                  aria-label={visible ? 'Hide passwords' : 'Show passwords'} aria-controls="password password_confirmation"
                  onClick={() => setVisible(!visible)}>{visible ? <EyeOff size={18} /> : <Eye size={18} />}</button>
              )} />
          ))}
          <p className="master-hint" id="master-password-hint">Use at least 12 characters and no more than 72 bytes.</p>
        </fieldset>
      )}
      <div className="master-actions">
        <button className="btn primary" disabled={pending}>{pending ? 'Saving…' : profile ? 'Save changes' : 'Register Master Franchise'}</button>
        <Link className="btn secondary" to={profile ? base + '/' + profile.id : base}>Cancel</Link>
      </div>
    </form>
  )
}

export function MasterFranchiseProfilePage({ mode, onSessionExpired }: SessionProps & { mode: 'new' | 'view' | 'edit' }) {
  const { id } = useParams()
  const location = useLocation()
  const navigate = useNavigate()
  const { result, retry } = useMasterQuery<{ data: MasterFranchise }>(
    mode === 'new' ? null : '/' + encodeURIComponent(id ?? ''),
    onSessionExpired,
  )
  const profile = result && 'data' in result ? result.data.data : undefined
  const notice = typeof location.state?.notice === 'string' ? location.state.notice : null
  const title = mode === 'new' ? 'Add Master Franchise' : mode === 'edit' ? 'Edit Master Franchise' : 'Master Franchise details'
  return (
    <MasterPage title={title} actions={<Link className="btn secondary" to={base}>Back to list</Link>}>
      {mode !== 'new' && !result && <LoadingState message="Loading Master Franchise…" />}
      {mode !== 'new' && result && 'error' in result && (
        result.error === 404
          ? <EmptyState title="Master Franchise not found">Check the ID or return to the listing.</EmptyState>
          : <ErrorState message="Could not load the Master Franchise." retry={retry} />
      )}
      {(mode === 'new' || (mode === 'edit' && profile)) &&
        <ProfileForm key={profile?.id ?? 'new'} profile={profile} onSessionExpired={onSessionExpired} />}
      {mode === 'view' && profile && (
        <>
        <section className="panel master-panel master-profile" aria-label="Profile details">
          <div className="master-heading">
            <div><h2>{profile.name}</h2><p className="master-hint">{profile.id}</p></div>
            <Link className="btn primary" to={base + '/' + profile.id + '/edit'}>Edit details</Link>
          </div>
          <dl className="master-fields">
            {fields.filter(({ name }) => name !== 'name').map(({ name, label }) => (
              <div key={name}><dt>{label}</dt><dd>{profile[name]}</dd></div>
            ))}
            <div><dt>Account status</dt><dd><span className="badge master-status">{profile.status}</span></dd></div>
            <div><dt>Registration date</dt><dd>{dateFormat.format(new Date(profile.registration_date))}</dd></div>
            <div><dt>Created by</dt><dd>{profile.created_by.name} ({profile.created_by.id})</dd></div>
            <div><dt>Created (UTC)</dt><dd>{dateTimeFormat.format(new Date(profile.created_at))}</dd></div>
            <div><dt>Last updated (UTC)</dt><dd>{dateTimeFormat.format(new Date(profile.updated_at))}</dd></div>
          </dl>
        </section>
        <section className="panel master-panel" aria-labelledby="associated-franchises-title">
          <h2 id="associated-franchises-title">Associated Franchises</h2>
          {!profile.franchises?.length ? <EmptyState title="No associated Franchises">This Master Franchise has not registered any Franchises.</EmptyState> :
            <div className="master-table-scroll" tabIndex={0} role="region" aria-label="Associated Franchises table"><table className="master-table"><thead><tr><th>ID</th><th>Name</th><th>Registered</th><th>Status</th></tr></thead><tbody>{profile.franchises.map((franchise) => <tr key={franchise.id}><td><Link to={'/network/franchises/' + franchise.id}>{franchise.id}</Link></td><td>{franchise.name}</td><td>{dateFormat.format(new Date(franchise.registration_date))}</td><td><span className="badge master-status">{franchise.status}</span></td></tr>)}</tbody></table></div>}
        </section>
        </>
      )}
      <Toast variant="success" message={notice} dismiss={() => navigate(location.pathname, { replace: true, state: null })} />
    </MasterPage>
  )
}
