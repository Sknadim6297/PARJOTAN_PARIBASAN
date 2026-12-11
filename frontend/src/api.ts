import axios from 'axios'

export interface Admin {
  id: string
  name: string
  email: string
  role: 'admin'
}

export interface DashboardData {
  business_modules_available: boolean
  currency: 'INR'
  metrics: Record<Metric, number>
  revenue: []
  recent_registrations: Array<{ id: string; name: string; type: 'master_franchise' | 'franchise'; registration_date: string }>
}

export type Metric =
  | 'master_franchises' | 'franchises' | 'active_franchises' | 'inactive_franchises' | 'expired_franchises'
  | 'fully_paid_franchises' | 'partially_paid_franchises' | 'unpaid_franchises' | 'pending_payment_approvals'
  | 'customers' | 'packages' | 'registration_fee_collections_paise' | 'outstanding_registration_fees_paise'

interface ApiError {
  errors?: Partial<Record<string, string[]>>
}

export interface MasterFranchiseFields {
  name: string
  email: string
  mobile: string
  address: string
  city: string
  state: string
  pin_code: string
}

export interface MasterFranchise extends MasterFranchiseFields {
  id: string
  registration_date: string
  status: string
  created_by: { id: string; name: string }
  created_at: string
  updated_at: string
  franchises?: Franchise[]
}

export interface MasterFranchiseList {
  data: MasterFranchise[]
  meta: { total: number; current_page: number; last_page: number }
}

export interface FranchiseFields extends MasterFranchiseFields {
  master_franchise_id: string
  initial_payment_amount_paise?: number
  initial_payment_method?: 'cash' | 'upi' | 'bank_transfer' | 'cheque'
  initial_transaction_reference?: string
  initial_payment_date?: string
  initial_payment_remarks?: string
  initial_payment_proof?: File | FileList
  initial_payment_confirm_received?: boolean
}

export interface Franchise extends MasterFranchiseFields {
  id: string
  registration_date: string
  status: string
  sponsor: { id: string; name: string }
  created_by: { id: string; name: string }
  created_at: string
  updated_at: string
}

export interface FranchiseList {
  data: Franchise[]
  meta: { total: number; current_page: number; last_page: number }
}

export interface FinancialSummary {
  currency: 'INR'
  base_fee_paise: number
  gst_rate: string
  gst_amount_paise: number
  total_amount_paise: number
  approved_amount_paise: number
  pending_amount_paise: number
  outstanding_amount_paise: number
  payment_status: 'payment_pending' | 'partially_paid' | 'success'
  payment_completed_at: string | null
  membership: { status: 'inactive' | 'active' | 'expired'; activated_at: string | null; validity_duration_months: number; validity_start_date: string | null; expiry_date: string | null }
}

export interface PaymentTransaction {
  payment_id: string
  franchise_id: string
  amount_paise: number
  currency: 'INR'
  payment_method: string
  transaction_reference: string | null
  payment_date: string
  remarks: string | null
  status: 'pending_approval' | 'success' | 'rejected'
  submitted_by: { id: string; name: string } | null
  submitted_at: string
  approved_by: { id: string; name: string } | null
  approved_at: string | null
  rejected_by: { id: string; name: string } | null
  rejected_at: string | null
  rejection_reason: string | null
  receipt_number: string | null
}

export interface PaymentList { data: PaymentTransaction[]; meta: { total: number; current_page: number; last_page: number } }

export interface TourPackageImage { id: number; original_name: string; mime_type: string; size_bytes: number; is_cover: boolean; url: string }
export interface TourPackageItinerary { day_number: number; title: string; description: string | null }
export interface TourPackage {
  id: string; name: string; destination: string; category: 'domestic' | 'international'; description: string | null; days: number; nights: number; departure_date: string; return_date: string;
  price_per_person_paise: number; gst_percentage: string; gst_amount_paise: number; total_price_paise: number; seat_capacity: number; facilities: string[];
  accommodation_details: string | null; transportation_details: string | null; inclusions: string | null; exclusions: string | null; status: 'active' | 'inactive'; images?: TourPackageImage[]; itinerary?: TourPackageItinerary[];
  created_by?: { id: string; name: string }; created_at: string; updated_at: string;
}
export interface TourPackageList { data: TourPackage[]; meta: { total: number; current_page: number; last_page: number } }
export interface TourPackageInput {
  name: string; destination: string; category: 'domestic' | 'international'; description: string; days: number; nights: number; departure_date: string; return_date: string;
  price_per_person_rupees: string; gst_percentage: string; seat_capacity: number; facilities: string[]; accommodation_details: string; transportation_details: string; inclusions: string; exclusions: string;
  itinerary: TourPackageItinerary[]; images: File[]; remove_image_ids?: number[]; cover_image_id?: number; cover_image_index?: number;
}

const api = axios.create({
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  withCredentials: true,
  withXSRFToken: true,
  timeout: 15_000,
})

export function statusOf(error: unknown) {
  return axios.isAxiosError(error) ? error.response?.status : undefined
}

export function formErrors(error: unknown) {
  return axios.isAxiosError<ApiError>(error) && statusOf(error) === 422
    ? error.response?.data?.errors ?? {}
    : {}
}

export function errorMessage(error: unknown) {
  switch (statusOf(error)) {
    case 401: return 'The email or password is incorrect.'
    case 403: return 'This account does not have administrator access.'
    case 419: return 'The session could not be established. Please try again.'
    case 422: return 'Check the highlighted fields and try again.'
    case 429: return 'Too many sign-in attempts. Wait a minute and try again.'
    default: return 'The service is unavailable or could not be reached. Please try again.'
  }
}

export async function getAdmin(signal?: AbortSignal) {
  return (await api.get<{ data: Admin }>('/api/user', { signal })).data.data
}

export async function login(email: string, password: string) {
  await api.get('/sanctum/csrf-cookie')
  return (await api.post<{ data: Admin }>('/api/login', { email, password })).data.data
}

export async function logout() {
  await api.get('/sanctum/csrf-cookie')
  await api.post('/api/logout')
}

export async function getDashboard(signal: AbortSignal) {
  return (await api.get<{ data: DashboardData }>('/api/admin/dashboard', { signal })).data.data
}

const masterFranchiseEndpoint = '/api/admin/master-franchises'

export async function getMasterFranchiseData<T>(suffix: string, signal: AbortSignal) {
  return (await api.get<T>(masterFranchiseEndpoint + suffix, { signal })).data
}

export async function saveMasterFranchise(
  values: MasterFranchiseFields & { password?: string; password_confirmation?: string },
  id?: string,
) {
  await api.get('/sanctum/csrf-cookie')
  const response = id
    ? await api.put<{ data: MasterFranchise }>(masterFranchiseEndpoint + '/' + encodeURIComponent(id), values)
    : await api.post<{ data: MasterFranchise }>(masterFranchiseEndpoint, values)
  return response.data.data
}

const franchiseEndpoint = '/api/admin/franchises'

export async function getFranchiseData<T>(suffix: string, signal: AbortSignal) {
  return (await api.get<T>(franchiseEndpoint + suffix, { signal })).data
}

export async function getMasterFranchiseOptions(signal: AbortSignal) {
  return (await api.get<{ data: MasterFranchise[] }>('/api/admin/master-franchises/options', { signal })).data
}

export async function saveFranchise(
  values: FranchiseFields & { password?: string; password_confirmation?: string }, id?: string,
) {
  await api.get('/sanctum/csrf-cookie')
  const candidate = values.initial_payment_proof
  const proof = typeof FileList !== 'undefined' && candidate instanceof FileList ? candidate.item(0) : candidate instanceof File ? candidate : undefined
  const valuesWithoutProof = { ...values }
  delete valuesWithoutProof.initial_payment_proof
  const payload = proof instanceof File ? (() => {
    const form = new FormData()
    Object.entries(valuesWithoutProof).forEach(([key, value]) => {
      if (value !== undefined) form.append(key, value instanceof File ? value : String(value))
    })
    form.append('initial_payment_proof', proof)
    return form
  })() : valuesWithoutProof
  const response = id
    ? await api.put<{ data: Franchise }>(franchiseEndpoint + '/' + encodeURIComponent(id), payload)
    : await api.post<{ data: Franchise }>(franchiseEndpoint, payload)
  return response.data.data
}

export async function getFranchiseFinancialSummary(id: string, signal?: AbortSignal) {
  return (await api.get<{ data: FinancialSummary }>('/api/admin/franchises/' + encodeURIComponent(id) + '/financial-summary', { signal })).data.data
}

export async function getFranchisePayments(id: string, signal?: AbortSignal) {
  return (await api.get<PaymentList>('/api/admin/franchises/' + encodeURIComponent(id) + '/payments', { signal })).data
}

export interface PaymentInput {
  amount_paise: number
  payment_method: string
  transaction_reference?: string
  payment_date: string
  remarks?: string
  idempotency_key: string
  confirm_received: boolean
}

export async function recordFranchisePayment(id: string, values: PaymentInput) {
  await api.get('/sanctum/csrf-cookie')
  return (await api.post<{ data: PaymentTransaction }>('/api/admin/franchises/' + encodeURIComponent(id) + '/payments', values)).data.data
}

export async function getPendingPayments(signal?: AbortSignal, page = 1) {
  return (await api.get<PaymentList>('/api/admin/payments', { signal, params: { status: 'pending_approval', page } })).data
}

export async function approvePayment(paymentId: string) {
  await api.get('/sanctum/csrf-cookie')
  return (await api.post<{ data: PaymentTransaction }>('/api/admin/payments/' + encodeURIComponent(paymentId) + '/approve')).data.data
}

export async function rejectPayment(paymentId: string, rejection_reason: string) {
  await api.get('/sanctum/csrf-cookie')
  return (await api.post<{ data: PaymentTransaction }>('/api/admin/payments/' + encodeURIComponent(paymentId) + '/reject', { rejection_reason })).data.data
}

const tourPackageEndpoint = '/api/admin/tour-packages'
export async function getTourPackageData<T>(suffix: string, signal?: AbortSignal) { return (await api.get<T>(tourPackageEndpoint + suffix, { signal })).data }
export async function saveTourPackage(values: TourPackageInput, id?: string) {
  await api.get('/sanctum/csrf-cookie')
  const form = new FormData()
  const { images, facilities, itinerary, remove_image_ids, ...fields } = values
  Object.entries(fields).forEach(([key, value]) => { if (value !== undefined) form.append(key, String(value)) })
  form.append('facilities', JSON.stringify(facilities))
  form.append('itinerary', JSON.stringify(itinerary))
  if (remove_image_ids?.length) form.append('remove_image_ids', JSON.stringify(remove_image_ids))
  images.forEach((file) => form.append('images[]', file))
  if (id) form.append('_method', 'PUT')
  const response = await api.post<{ data: TourPackage }>(tourPackageEndpoint + (id ? '/' + encodeURIComponent(id) : ''), form)
  return response.data.data
}
export async function changeTourPackageStatus(id: string, status: 'active' | 'inactive') {
  await api.get('/sanctum/csrf-cookie')
  return (await api.patch<{ data: TourPackage }>(tourPackageEndpoint + '/' + encodeURIComponent(id) + '/status', { status })).data.data
}
