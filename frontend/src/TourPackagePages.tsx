import { zodResolver } from '@hookform/resolvers/zod'
import {
  ArrowLeft, BedDouble, Bus, Calendar, CalendarCheck, Camera, CircleCheck, CircleMinus,
  Coffee, Compass, Globe, ImageIcon, MapPin, Maximize2, Pencil, Plus, Power, Trash2,
  Users, Utensils, UtensilsCrossed, X,
} from 'lucide-react'
import type { LucideIcon } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import type { z } from 'zod'
import { Link, useLocation, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { changeTourPackageStatus, formErrors, getTourPackageData, saveTourPackage, statusOf } from './api'
import type { TourPackage, TourPackageImage, TourPackageInput, TourPackageList } from './api'
import { tourPackageSchema } from './formSchemas'
import { ListingPagination, ResponsiveListing } from './ResponsiveListing'
import { calculateTourPackagePricing } from './tourPackagePricing'
import { useInlineForm, ValidatedField } from './ValidatedField'
import { Breadcrumbs, EmptyState, ErrorState, LoadingState, PageContainer, Toast } from './ui'

type Props = { onSessionExpired: () => void }
type GalleryImage = Pick<TourPackageImage, 'url' | 'original_name' | 'is_cover'> & { id: number | string }
type DraftImage = TourPackageImage | (GalleryImage & { file: File })
const base = '/packages/tour'
const dateFormat = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeZone: 'UTC' })
const money = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' })
const moneyValue = (paise: number) => money.format(paise / 100)
const facilities = [['hotel_accommodation', 'Hotel Accommodation'], ['transportation', 'Transportation'], ['breakfast', 'Breakfast'], ['lunch', 'Lunch'], ['dinner', 'Dinner'], ['sightseeing', 'Sightseeing'], ['tour_guide', 'Tour Guide']] as const
const initialValues = { name: '', destination: '', category: 'domestic' as const, description: '', days: '', nights: '', departure_date: '', return_date: '', price_per_person_rupees: '', gst_percentage: '0', seat_capacity: '', facilities: [] as string[], accommodation_details: '', transportation_details: '', inclusions: '', exclusions: '', itinerary: [] as Array<{ day_number: number; title: string; description: string }>, images: undefined }

function Page({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) { return <PageContainer><Breadcrumbs title={title} group="Package Management" /><div className="master-heading"><h1>{title}</h1>{actions}</div>{children}</PageContainer> }
function usePackageQuery<T>(suffix: string | null, onSessionExpired: () => void) {
  const [result, setResult] = useState<{ data: T } | { error: number | undefined } | null>(null); const [attempt, setAttempt] = useState(0)
  useEffect(() => { if (suffix === null) return; const controller = new AbortController(); getTourPackageData<T>(suffix, controller.signal).then((data) => setResult({ data })).catch((failure: unknown) => { if (controller.signal.aborted) return; const status = statusOf(failure); if (status === 401 || status === 403) onSessionExpired(); else setResult({ error: status }) }); return () => controller.abort() }, [suffix, attempt, onSessionExpired])
  return { result, retry: () => { setResult(null); setAttempt((value) => value + 1) } }
}

export function TourPackageListPage({ onSessionExpired }: Props) {
  const [params, setParams] = useSearchParams(); const search = params.get('search') ?? ''; const category = params.get('category') ?? ''; const status = params.get('status') ?? ''; const page = Math.max(1, Number(params.get('page') ?? 1) || 1)
  const suffix = '?' + new URLSearchParams({ ...(search ? { search } : {}), ...(category ? { category } : {}), ...(status ? { status } : {}), page: String(page) }).toString(); const { result, retry } = usePackageQuery<TourPackageList>(suffix, onSessionExpired)
  function submit(event: FormEvent<HTMLFormElement>) { event.preventDefault(); const data = new FormData(event.currentTarget); setParams({ ...(String(data.get('search') ?? '').trim() ? { search: String(data.get('search')).trim() } : {}), ...(String(data.get('category') ?? '') ? { category: String(data.get('category')) } : {}), ...(String(data.get('status') ?? '') ? { status: String(data.get('status')) } : {}) }) }
  function pageLink(number: number) {
    const query = new URLSearchParams(params)
    query.set('page', String(number))
    return '?' + query.toString()
  }

  return (
    <Page title="Tour Packages" actions={<Link className="btn primary" to={base + '/new'}><Plus size={17} />Add Tour Package</Link>}>
      <section className="panel master-panel" aria-label="Tour package listing">
        <form key={suffix} className="master-search" onSubmit={submit}>
          <div className="field"><label htmlFor="tour-search">Search</label><input id="tour-search" name="search" type="search" defaultValue={search} placeholder="Name, ID or destination" /></div>
          <div className="field"><label htmlFor="tour-category">Category</label><select id="tour-category" name="category" defaultValue={category}><option value="">All categories</option><option value="domestic">Domestic</option><option value="international">International</option></select></div>
          <div className="field"><label htmlFor="tour-status">Status</label><select id="tour-status" name="status" defaultValue={status}><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></div>
          <button className="btn secondary">Search</button>
          {(search || category || status) && <Link className="btn secondary" to={base}>Clear</Link>}
        </form>
        {!result && <LoadingState message="Loading Tour Packages…" />}
        {result && 'error' in result && <ErrorState message="Could not load Tour Packages." retry={retry} />}
        {result && 'data' in result && <>
          {result.data.data.length === 0 ? <EmptyState title="No Tour Packages">Create a package to get started.</EmptyState> : (
            <ResponsiveListing label="Tour package records" items={result.data.data} rowKey={(item) => item.id} wide columns={[
              { label: 'Image', card: 'image', render: (item) => <TourThumbnail item={item} /> },
              { label: 'ID', card: 'identity', render: (item) => <Link to={base + '/' + item.id}>{item.id}</Link> },
              { label: 'Package', card: 'title', render: (item) => item.name },
              { label: 'Destination', render: (item) => item.destination },
              { label: 'Duration', render: (item) => `${item.days}d / ${item.nights}n` },
              { label: 'Price per person', render: (item) => moneyValue(item.price_per_person_paise) },
              { label: 'Departure', render: (item) => dateFormat.format(new Date(item.departure_date)) },
              { label: 'Seats', render: (item) => item.seat_capacity },
              { label: 'Status', card: 'status', render: (item) => <span className={`badge master-status ${item.status === 'active' ? 'membership-status' : 'payment-status'}`}>{item.status}</span> },
              { label: 'Actions', card: 'actions', render: (item) => <TourRowActions item={item} onSessionExpired={onSessionExpired} /> },
            ]} />
          )}
          <ListingPagination label="Tour Packages pagination" page={page} lastPage={result.data.meta.last_page} total={result.data.meta.total} pageLink={pageLink} />
        </>}
      </section>
    </Page>
  )
}

function TourThumbnail({ item }: { item: TourPackage }) {
  const image = item.images?.find((entry) => entry.is_cover) ?? item.images?.[0]
  return image ? <img className="package-thumb" src={image.url} alt="" /> : <span className="package-thumb empty"><ImageIcon size={18} aria-hidden="true" /></span>
}

function TourRowActions({ item, onSessionExpired }: { item: TourPackage; onSessionExpired: () => void }) {
  const [busy, setBusy] = useState(false)
  async function toggle() { if (!window.confirm(`${item.status === 'active' ? 'Deactivate' : 'Activate'} ${item.name}?`)) return; setBusy(true); try { await changeTourPackageStatus(item.id, item.status === 'active' ? 'inactive' : 'active'); window.location.reload() } catch (failure) { if ([401, 403].includes(statusOf(failure) ?? 0)) onSessionExpired() } finally { setBusy(false) } }
  return <div className="table-actions">
    <Link className="btn secondary" to={base + '/' + item.id}>View</Link>
    <Link className="btn secondary" to={base + '/' + item.id + '/edit'}>Edit</Link>
    <button className="btn secondary" type="button" disabled={busy} onClick={() => void toggle()}>{item.status === 'active' ? 'Deactivate' : 'Activate'}</button>
  </div>
}

function TourPackageForm({ packageData, onSessionExpired }: Props & { packageData?: TourPackage }) {
  const navigate = useNavigate()
  const [gallery, setGallery] = useState<DraftImage[]>(() => packageData?.images ?? [])
  const [chosenCover, setChosenCover] = useState<GalleryImage['id']>()
  const [imageError, setImageError] = useState('')
  const [error, setError] = useState('')
  const [itinerary, setItinerary] = useState((packageData?.itinerary ?? []).map((item) => ({ ...item, description: item.description ?? '' })))
  const objectUrls = useRef(new Set<string>())
  const coverId = (gallery.find((image) => image.id === chosenCover) ?? gallery.find((image) => image.is_cover) ?? gallery[0])?.id

  useEffect(() => {
    const urls = objectUrls.current
    return () => { urls.forEach((url) => URL.revokeObjectURL(url)); urls.clear() }
  }, [])
  const values: z.input<typeof tourPackageSchema> = packageData ? { name: packageData.name, destination: packageData.destination, category: packageData.category, description: packageData.description ?? '', days: String(packageData.days), nights: String(packageData.nights), departure_date: packageData.departure_date, return_date: packageData.return_date, price_per_person_rupees: (packageData.price_per_person_paise / 100).toFixed(2), gst_percentage: packageData.gst_percentage, seat_capacity: String(packageData.seat_capacity), facilities: packageData.facilities, accommodation_details: packageData.accommodation_details ?? '', transportation_details: packageData.transportation_details ?? '', inclusions: packageData.inclusions ?? '', exclusions: packageData.exclusions ?? '', itinerary: (packageData.itinerary ?? []).map((item) => ({ ...item, description: item.description ?? '' })), images: undefined } : initialValues
  const validation = useInlineForm<z.input<typeof tourPackageSchema>>({ resolver: zodResolver(tourPackageSchema), defaultValues: values }, ['name', 'destination', 'category', 'description', 'days', 'nights', 'departure_date', 'return_date', 'price_per_person_rupees', 'gst_percentage', 'seat_capacity', 'facilities', 'accommodation_details', 'transportation_details', 'inclusions', 'exclusions', 'itinerary', 'images'] as const)
  const { handleSubmit, watch, setValue, formState: { isSubmitting: pending } } = validation.form
  const watched = watch()
  const { gstAmount, total } = calculateTourPackagePricing(watched.price_per_person_rupees, watched.gst_percentage)
  function addFiles(event: React.ChangeEvent<HTMLInputElement>) {
    const selected = Array.from(event.target.files ?? [], (file) => {
      const url = URL.createObjectURL(file)
      objectUrls.current.add(url)
      return { id: url, url, file, original_name: file.name, is_cover: false }
    })
    setGallery((current) => [...current, ...selected])
    setImageError('')
    event.target.value = ''
  }

  function removeImage(id: GalleryImage['id']) {
    if (typeof id === 'string' && objectUrls.current.delete(id)) URL.revokeObjectURL(id)
    setGallery((current) => current.filter((image) => image.id !== id))
    if (chosenCover === id) setChosenCover(undefined)
    setImageError('')
  }
  function addDay() { setItinerary((current) => [...current, { day_number: current.length + 1, title: '', description: '' }]) }
  async function submit(formValues: typeof values) {
    setError('')
    setImageError('')
    const uploads = gallery.filter((image) => 'file' in image)
    const retainedIds = new Set(gallery.map((image) => image.id))
    const removeIds = packageData?.images?.filter((image) => !retainedIds.has(image.id)).map((image) => image.id)
    const payload: TourPackageInput = {
      ...formValues,
      days: Number(formValues.days),
      nights: Number(formValues.nights),
      seat_capacity: Number(formValues.seat_capacity),
      itinerary,
      images: uploads.map((image) => image.file),
      remove_image_ids: removeIds,
      cover_image_id: typeof coverId === 'number' ? coverId : undefined,
      cover_image_index: typeof coverId === 'string' ? uploads.findIndex((image) => image.id === coverId) : undefined,
    }
    try {
      const saved = await saveTourPackage(payload, packageData?.id)
      navigate(base + '/' + saved.id, { replace: true, state: { notice: packageData ? 'Tour Package updated.' : 'Tour Package created.' } })
    } catch (failure) {
      const code = statusOf(failure)
      if (code === 401 || code === 403) {
        onSessionExpired()
        return
      }

      validation.applyServerErrors(failure)
      const imageIssue = Object.entries(formErrors(failure)).find(([field]) => /^(images|remove_image_ids|cover_image_id|cover_image_index)(\.|$)/.test(field))
      setImageError(imageIssue?.[1]?.[0] ?? '')
      setError(code === 422 ? 'Check the highlighted fields and try again.' : 'The package could not be saved.')
    }
  }
  const section = (title: string, children: ReactNode) => <fieldset className="master-fields package-form-section"><legend>{title}</legend>{children}</fieldset>
  return <form className="panel master-panel master-form" noValidate onSubmit={handleSubmit(submit, () => setError('Check the highlighted fields and try again.'))}>{error && <p className="form-error">{error}</p>}
    {section('A. Basic Information', <><ValidatedField validation={validation} name="name" label="Package name" readOnly={pending} /><ValidatedField validation={validation} name="destination" label="Destination" readOnly={pending} /><ValidatedField validation={validation} name="category" label="Tour category" as="select" options={[{ value: 'domestic', label: 'Domestic' }, { value: 'international', label: 'International' }]} readOnly={pending} /><ValidatedField validation={validation} name="description" label="Package description" required={false} readOnly={pending} /></>)}
    {section('B. Tour Duration', <><ValidatedField validation={validation} name="days" label="Number of days" inputMode="numeric" readOnly={pending} /><ValidatedField validation={validation} name="nights" label="Number of nights" inputMode="numeric" readOnly={pending} /><ValidatedField validation={validation} name="departure_date" label="Departure date" type="date" readOnly={pending} /><ValidatedField validation={validation} name="return_date" label="Return date" type="date" readOnly={pending} /></>)}
    {section('C. Pricing and Capacity', <><ValidatedField validation={validation} name="price_per_person_rupees" label="Price per person (INR)" inputMode="decimal" readOnly={pending} /><ValidatedField validation={validation} name="gst_percentage" label="GST percentage" inputMode="decimal" readOnly={pending} /><div className="calculated-price"><span>Calculated GST</span><strong>{moneyValue(gstAmount)}</strong><span>Calculated total price</span><strong>{moneyValue(total)}</strong></div><ValidatedField validation={validation} name="seat_capacity" label="Total seat capacity" inputMode="numeric" readOnly={pending} /></>)}
    {section('D. Tour Facilities', <><div className="facility-grid">{facilities.map(([value, label]) => <label className="checkbox-field" key={value}><input type="checkbox" checked={watched.facilities.includes(value)} onChange={(event) => setValue('facilities', event.target.checked ? [...watched.facilities, value] : watched.facilities.filter((item) => item !== value))} />{label}</label>)}</div><ValidatedField validation={validation} name="accommodation_details" label="Accommodation details" required={false} readOnly={pending} /><ValidatedField validation={validation} name="transportation_details" label="Transportation details" required={false} readOnly={pending} /></>)}
    {section('E. Tour Details', <><div className="itinerary-list">{itinerary.map((day, index) => <div className="itinerary-row" key={index}><input aria-label={`Day ${index + 1} title`} value={day.title} placeholder={`Day ${index + 1} title`} onChange={(event) => setItinerary((current) => current.map((item, itemIndex) => itemIndex === index ? { ...item, title: event.target.value } : item))} /><input aria-label={`Day ${index + 1} description`} value={day.description} placeholder="Description" onChange={(event) => setItinerary((current) => current.map((item, itemIndex) => itemIndex === index ? { ...item, description: event.target.value } : item))} /><button className="icon-btn" type="button" aria-label="Remove itinerary day" onClick={() => setItinerary((current) => current.filter((_, itemIndex) => itemIndex !== index))}><Trash2 size={16} /></button></div>)}</div><button className="btn secondary" type="button" onClick={addDay}><Plus size={15} />Add itinerary day</button><ValidatedField validation={validation} name="inclusions" label="Package inclusions" required={false} readOnly={pending} /><ValidatedField validation={validation} name="exclusions" label="Package exclusions" required={false} readOnly={pending} /></>)}
    {section('F. Package Images', <>
      <div className="tour-image-editor">
        <div className="field">
          <label htmlFor="tour-images">Add package images</label>
          <input id="tour-images" type="file" accept="image/jpeg,image/png,image/webp" multiple disabled={pending}
            aria-invalid={Boolean(imageError)} aria-describedby={imageError ? 'tour-image-hint tour-image-error' : 'tour-image-hint'} onChange={addFiles} />
          <p className="master-hint" id="tour-image-hint">
            {packageData ? 'Existing images stay unless you remove them and save your changes.' : 'New packages are inactive until activated.'}
          </p>
          {imageError && <p className="field-error" id="tour-image-error" role="alert">{imageError}</p>}
        </div>
        <TourGallery
          images={gallery.map((image) => ({ ...image, is_cover: image.id === coverId }))}
          editing={{ disabled: pending, chooseCover: setChosenCover, remove: removeImage }}
        />
      </div>
    </>)}
    <div className="master-actions"><button className="btn primary" disabled={pending}>{pending ? 'Saving…' : packageData ? 'Save changes' : 'Create Tour Package'}</button><Link className="btn secondary" to={base}>Cancel</Link></div></form>
}

export function TourPackageProfilePage({ mode, onSessionExpired }: Props & { mode: 'new' | 'view' | 'edit' }) {
  const { id } = useParams(); const location = useLocation(); const navigate = useNavigate(); const { result, retry } = usePackageQuery<{ data: TourPackage }>(mode === 'new' ? null : '/' + encodeURIComponent(id ?? ''), onSessionExpired); const packageData = result && 'data' in result ? result.data.data : undefined
  if (mode !== 'new' && !result) return <Page title="Tour Package"><LoadingState message="Loading Tour Package…" /></Page>
  if (mode !== 'new' && result && 'error' in result) return <Page title="Tour Package"><ErrorState message="Could not load Tour Package." retry={retry} /></Page>
  if (mode === 'new' || mode === 'edit') return <Page title={mode === 'new' ? 'Add Tour Package' : 'Edit Tour Package'} actions={<Link className="btn secondary" to={base}>Back to list</Link>}><TourPackageForm key={packageData?.id ?? 'new'} packageData={packageData} onSessionExpired={onSessionExpired} /></Page>
  if (!packageData) return null
  return (
    <PageContainer>
      <Breadcrumbs title="Tour Package details" group="Package Management" />
      <TourPackageDetails key={packageData.id} item={packageData} onSessionExpired={onSessionExpired} />
      <Toast
        variant="success"
        message={typeof location.state?.notice === 'string' ? location.state.notice : null}
        dismiss={() => navigate(location.pathname, { replace: true, state: null })}
      />
    </PageContainer>
  )
}

const facilityIcons: Record<string, LucideIcon> = {
  hotel_accommodation: BedDouble, transportation: Bus, breakfast: Coffee, lunch: Utensils,
  dinner: UtensilsCrossed, sightseeing: Camera, tour_guide: Compass,
}

function TourPackageDetails({ item, onSessionExpired }: Props & { item: TourPackage }) {
  const [updatedStatus, setUpdatedStatus] = useState<TourPackage['status']>()
  const [busy, setBusy] = useState(false)
  const [feedback, setFeedback] = useState<{ text: string; variant: 'error' | 'success' }>()
  const status = updatedStatus ?? item.status
  const statusAction = status === 'active' ? 'Deactivate' : 'Activate'

  async function toggleStatus() {
    if (!window.confirm(`${statusAction} ${item.name}?`)) return
    setBusy(true)
    setFeedback(undefined)
    try {
      const saved = await changeTourPackageStatus(item.id, status === 'active' ? 'inactive' : 'active')
      setUpdatedStatus(saved.status)
      setFeedback({ text: saved.status === 'active' ? 'Tour package activated.' : 'Tour package deactivated.', variant: 'success' })
    } catch (failure) {
      const code = statusOf(failure)
      if (code === 401 || code === 403) onSessionExpired()
      else setFeedback({ text: 'Could not update the package status. Please try again.', variant: 'error' })
    } finally {
      setBusy(false)
    }
  }

  return (
    <article className="tour-details">
      <header className="tour-details-header">
        <div>
          <Link className="tour-back" to={base}><ArrowLeft size={15} aria-hidden="true" /> Tour Packages</Link>
          <h1>{item.name}</h1>
          <div className="tour-details-meta">
            <span className="tour-id">{item.id}</span>
            <span className={`tour-status tour-status--${status}`}><span aria-hidden="true" />{status === 'active' ? 'Active' : 'Inactive'}</span>
          </div>
        </div>
        <div className="tour-details-actions">
          <Link className="btn secondary" to={`${base}/${item.id}/edit`}><Pencil size={16} aria-hidden="true" />Edit package</Link>
          <button className={`btn ${status === 'active' ? 'secondary' : 'primary'}`} type="button" disabled={busy} onClick={() => void toggleStatus()}>
            <Power size={16} aria-hidden="true" />{busy ? 'Updating…' : statusAction}
          </button>
        </div>
      </header>

      <div className="tour-details-overview">
        <TourGallery images={item.images ?? []} />
        <TourSummary item={item} />
      </div>

      {item.description && <TourDetailSection title="About this tour" icon={Compass} text={item.description} />}
      <section className="tour-detail-card">
        <h2>Tour facilities</h2>
        {item.facilities.length ? (
          <ul className="tour-facilities">
            {item.facilities.map((facility) => {
              const Icon = facilityIcons[facility] ?? CircleCheck
              const label = facilities.find(([key]) => key === facility)?.[1] ?? facility.replaceAll('_', ' ')
              return <li key={facility}><Icon size={18} aria-hidden="true" />{label}</li>
            })}
          </ul>
        ) : <p className="tour-detail-empty">No facilities listed.</p>}
      </section>

      <div className="tour-detail-pair">
        <TourDetailSection title="Accommodation" icon={BedDouble} text={item.accommodation_details} />
        <TourDetailSection title="Transportation" icon={Bus} text={item.transportation_details} />
        <TourDetailSection title="Inclusions" icon={CircleCheck} text={item.inclusions} />
        <TourDetailSection title="Exclusions" icon={CircleMinus} text={item.exclusions} />
      </div>

      <section className="tour-detail-card">
        <h2>Day-wise itinerary</h2>
        {item.itinerary?.length ? (
          <ol className="tour-timeline">
            {[...item.itinerary].sort((first, second) => first.day_number - second.day_number).map((day) => (
              <li key={day.day_number}>
                <span className="tour-timeline-day">Day {day.day_number}</span>
                <h3>{day.title}</h3>
                {day.description && <p className="tour-detail-copy">{day.description}</p>}
              </li>
            ))}
          </ol>
        ) : <p className="tour-detail-empty">No itinerary added.</p>}
      </section>
      <Toast message={feedback?.text ?? null} variant={feedback?.variant} dismiss={() => setFeedback(undefined)} />
    </article>
  )
}

type GalleryEditing = {
  disabled: boolean
  chooseCover: (id: GalleryImage['id']) => void
  remove: (id: GalleryImage['id']) => void
}

function TourGallery({ images, editing }: { images: GalleryImage[]; editing?: GalleryEditing }) {
  const [selectedId, setSelectedId] = useState<GalleryImage['id']>()
  const preview = useRef<HTMLDialogElement>(null)
  const selected = images.find((image) => image.id === selectedId) ?? images.find((image) => image.is_cover) ?? images[0]

  return (
    <section className={editing ? 'tour-gallery tour-gallery--editable' : 'tour-gallery'} aria-label="Package images">
      {selected ? (
        <>
          <button className="tour-gallery-image" type="button" aria-label="Preview selected image" onClick={() => preview.current?.showModal()}>
            <img src={selected.url} alt={selected.original_name} />
            {editing && selected.is_cover && <span className="tour-gallery-cover-label">Cover image</span>}
            <span className="tour-gallery-zoom"><Maximize2 size={16} aria-hidden="true" /> Preview</span>
          </button>
          {(editing || images.length > 1) && (
            <ul className="tour-gallery-thumbs" aria-label="Choose an image">
              {images.map((image, index) => (
                <li key={image.id}>
                  <button className="tour-gallery-thumbnail" type="button" aria-label={`Show image ${index + 1}: ${image.original_name}`} aria-pressed={image.id === selected.id} onClick={() => setSelectedId(image.id)}>
                    <img src={image.url} alt="" loading="lazy" />
                  </button>
                  {editing && (
                    <div className="tour-gallery-image-actions">
                      <label>
                        <input type="radio" name="tour-cover-image" checked={image.is_cover} disabled={editing.disabled}
                          aria-label={`Use ${image.original_name} as cover`}
                          onChange={() => { editing.chooseCover(image.id); setSelectedId(image.id) }} />
                        Cover
                      </label>
                      <button type="button" className="icon-btn" disabled={editing.disabled}
                        aria-label={`Remove ${image.original_name}`} onClick={() => editing.remove(image.id)}>
                        <Trash2 size={15} aria-hidden="true" />
                      </button>
                    </div>
                  )}
                </li>
              ))}
            </ul>
          )}
          <dialog
            className="tour-image-dialog"
            ref={preview}
            aria-label="Package image preview"
            onKeyDown={(event) => {
              if (event.key !== 'Escape') return
              event.preventDefault()
              event.currentTarget.close()
            }}
          >
            <div className="tour-image-dialog-header">
              <p>{selected.original_name}</p>
              <button className="icon-btn" type="button" aria-label="Close image preview" onClick={() => preview.current?.close()}><X size={20} aria-hidden="true" /></button>
            </div>
            <img src={selected.url} alt={selected.original_name} />
          </dialog>
        </>
      ) : (
        <div className="tour-gallery-empty"><ImageIcon size={28} aria-hidden="true" /><p>No package images uploaded.</p></div>
      )}
    </section>
  )
}

function TourSummary({ item }: { item: TourPackage }) {
  const facts = [
    { label: 'Destination', value: item.destination, icon: MapPin },
    { label: 'Category', value: item.category === 'domestic' ? 'Domestic' : 'International', icon: Globe },
    { label: 'Duration', value: `${item.days}d / ${item.nights}n`, icon: Compass },
    { label: 'Seat capacity', value: item.seat_capacity, icon: Users },
    { label: 'Departure', value: dateFormat.format(new Date(item.departure_date)), icon: Calendar },
    { label: 'Return', value: dateFormat.format(new Date(item.return_date)), icon: CalendarCheck },
  ]

  return (
    <section className="tour-detail-card tour-summary">
      <h2>Package summary</h2>
      <dl className="tour-pricing">
        <div className="tour-pricing-total"><dt>Total per person</dt><dd>{moneyValue(item.total_price_paise)}</dd></div>
        <div><dt>Base price</dt><dd>{moneyValue(item.price_per_person_paise)}</dd></div>
        <div><dt>GST ({item.gst_percentage}%)</dt><dd>{moneyValue(item.gst_amount_paise)}</dd></div>
      </dl>
      <dl className="tour-summary-facts">
        {facts.map(({ label, value, icon: Icon }) => (
          <div key={label}>
            <dt><Icon size={16} aria-hidden="true" />{label}</dt>
            <dd>{value}</dd>
          </div>
        ))}
      </dl>
    </section>
  )
}

function TourDetailSection({ title, icon: Icon, text }: { title: string; icon: LucideIcon; text: string | null }) {
  return (
    <section className="tour-detail-card">
      <h2><Icon size={18} aria-hidden="true" />{title}</h2>
      {text ? <p className="tour-detail-copy">{text}</p> : <p className="tour-detail-empty">Not specified.</p>}
    </section>
  )
}
