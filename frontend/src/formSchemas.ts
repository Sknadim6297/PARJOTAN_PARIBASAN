import { z } from 'zod'

const encoder = new TextEncoder()
const byteLength = (value: string) => encoder.encode(value).length
const characterLength = (value: string) => Array.from(value).length
// Match Laravel's TrimStrings for contact fields and PHP trim() for password presence.
const invisible = '(?:[\\p{White_Space}\\x00\\u00AD\\u061C\\u115F\\u1160\\u17B4-\\u17B5\\u180E\\u200B-\\u200F\\u2060-\\u2065\\u206A-\\u206F\\u2800\\u3164\\uFEFF\\uFFA0\\u{1D159}\\u{1D173}-\\u{1D17A}\\u{E0020}]|\\u034F)'
// eslint-disable-next-line no-misleading-character-class -- Laravel trims these combining characters individually.
const trimEdges = new RegExp(`^${invisible}+|${invisible}+$`, 'gu')
const trimmed = (value: string) => value.replace(trimEdges, '')
const passwordPresent = (value: string) => !/^[ \t\n\r\v]*$/.test(value.replaceAll('\u0000', ''))

function requiredText(label: string, max: number) {
  return z.string().superRefine((value, ctx) => {
    const text = trimmed(value)
    if (!text) ctx.addIssue({ code: 'custom', message: `${label} is required.` })
    else if (characterLength(text) > max) {
      ctx.addIssue({ code: 'custom', message: `${label} must be at most ${max} characters.` })
    }
  })
}

function hasEmailFormat(value: string) {
  const separator = value.lastIndexOf('@')
  if (separator <= 0 || separator === value.length - 1 || /[\r\n]/.test(value)) return false
  const local = value.slice(0, separator)
  const domain = value.slice(separator + 1)
  // Laravel's RFC policy allows quoted local parts, Unicode, and single-label domains.
  // Leave uncommon RFC comment and literal syntax to Laravel rather than rejecting it here.
  if (/[()]/.test(value) || (domain.startsWith('[') && domain.endsWith(']'))) return true
  const atom = /^(?:[a-z0-9!#$%&'*+/=?^_`{|}~-]|[^\p{ASCII}\p{White_Space}])+$/iu
  const quoted = /^"(?:[^"\\]|\\.)*"$/u
  const validLocal = quoted.test(local) || local.split('.').every((part) => atom.test(part))
  return validLocal && !domain.startsWith('-') && domain.split('.').every((part) => (
    /^[\p{L}\p{N}\p{M}-]+$/u.test(part) && !part.endsWith('-') &&
    (!/^\p{ASCII}+$/u.test(part) || part.length <= 63)
  ))
}

const email = z.string().superRefine((value, ctx) => {
  const text = trimmed(value)
  if (!text) ctx.addIssue({ code: 'custom', message: 'Email is required.' })
  else if (byteLength(text) > 254) ctx.addIssue({ code: 'custom', message: 'Email must be at most 254 bytes.' })
  else if (!hasEmailFormat(text)) ctx.addIssue({ code: 'custom', message: 'Enter a valid email address.' })
})

function passwordSchema(minimum?: number) {
  return z.string().superRefine((value, ctx) => {
    if (!passwordPresent(value)) ctx.addIssue({ code: 'custom', message: 'Password is required.' })
    else if (minimum !== undefined && characterLength(value) < minimum) {
      ctx.addIssue({ code: 'custom', message: `Use at least ${minimum} characters.` })
    } else if (byteLength(value) > 72) ctx.addIssue({ code: 'custom', message: 'Password must be at most 72 bytes.' })
    else if (value.includes('\u0000')) ctx.addIssue({ code: 'custom', message: 'Password must not contain null characters.' })
  })
}

export const loginSchema = z.object({ email, password: passwordSchema() })

export const contactFields = {
  name: requiredText('Full name', 255),
  email,
  mobile: z.string().superRefine((value, ctx) => {
    const digits = trimmed(value).replace(/[ \t\r\n\v\f().-]+/g, '')
    if (!digits) ctx.addIssue({ code: 'custom', message: 'Mobile number is required.' })
    else if (!/^\+?[0-9]{7,15}$/.test(digits)) {
      ctx.addIssue({ code: 'custom', message: 'Enter 7 to 15 digits, with an optional leading +.' })
    }
  }),
  address: requiredText('Address', 500),
  city: requiredText('City', 100),
  state: requiredText('State', 100),
  pin_code: z.string().superRefine((value, ctx) => {
    const pin = trimmed(value)
    if (!pin) ctx.addIssue({ code: 'custom', message: 'PIN code is required.' })
    else if (!/^[0-9]{6}$/.test(pin)) ctx.addIssue({ code: 'custom', message: 'Enter a six-digit PIN code.' })
  }),
}

export function masterFranchiseSchema(isNew: boolean) {
  return z.object({
    ...contactFields,
    password: isNew ? passwordSchema(12) : z.string(),
    password_confirmation: z.string(),
  }).superRefine(({ password, password_confirmation }, ctx) => {
    if (!isNew) return
    if (!passwordPresent(password_confirmation)) {
      ctx.addIssue({ code: 'custom', path: ['password_confirmation'], message: 'Confirm your password.' })
    } else if (password_confirmation !== password) {
      ctx.addIssue({ code: 'custom', path: ['password_confirmation'], message: 'Passwords do not match.' })
    }
  })
}

export function franchiseSchema(isNew: boolean) {
  const schema = z.object({
    ...contactFields,
    master_franchise_id: isNew
      ? z.string().min(1, 'Master Franchise sponsor is required.')
      : z.string(),
    password: isNew ? passwordSchema(12) : z.string(),
    password_confirmation: z.string(),
    initial_payment_amount_rupees: isNew ? z.string().optional() : z.string(),
    initial_payment_method: isNew ? z.enum(['cash', 'upi', 'bank_transfer', 'cheque'], { error: 'Select a payment method.' }) : z.string(),
    initial_transaction_reference: z.string().max(120, 'Reference must be at most 120 characters.'),
    initial_payment_date: isNew ? z.string().min(1, 'Payment date is required.') : z.string(),
    initial_payment_remarks: z.string().max(2000, 'Remarks must be at most 2000 characters.'),
    initial_payment_proof: isNew ? z.any().optional() : z.any().optional(),
    initial_payment_confirm_received: isNew ? z.boolean().optional() : z.boolean().optional(),
  }).superRefine(({ password, password_confirmation, initial_payment_method, initial_transaction_reference, initial_payment_confirm_received }, ctx) => {
    if (!isNew) return
    if (!passwordPresent(password_confirmation)) ctx.addIssue({ code: 'custom', path: ['password_confirmation'], message: 'Confirm your password.' })
    else if (password_confirmation !== password) ctx.addIssue({ code: 'custom', path: ['password_confirmation'], message: 'Passwords do not match.' })
    if (initial_payment_method !== 'cash' && !initial_transaction_reference.trim()) ctx.addIssue({ code: 'custom', path: ['initial_transaction_reference'], message: 'A transaction reference is required for this payment method.' })
    if (initial_payment_confirm_received !== true) ctx.addIssue({ code: 'custom', path: ['initial_payment_confirm_received'], message: 'Confirm that the full payment was received.' })
  })
  return schema
}

export const paymentSchema = z.object({
  amount_rupees: z.string().superRefine((value, ctx) => {
    if (!value.trim()) ctx.addIssue({ code: 'custom', message: 'Payment amount is required.' })
    else if (!/^\d+(?:\.\d{1,2})?$/.test(value.trim()) || Number(value) <= 0) ctx.addIssue({ code: 'custom', message: 'Enter a positive amount with up to two decimals.' })
  }),
  payment_method: z.enum(['cash', 'upi', 'bank_transfer', 'cheque'], { error: 'Select a payment method.' }),
  transaction_reference: z.string().max(120, 'Reference must be at most 120 characters.'),
  payment_date: z.string().min(1, 'Payment date is required.'),
  remarks: z.string().max(2000, 'Remarks must be at most 2000 characters.'),
})

export const tourPackageSchema = z.object({
  name: requiredText('Package name', 255), destination: requiredText('Destination', 255), category: z.enum(['domestic', 'international'], { error: 'Select a tour category.' }), description: z.string().max(10000, 'Description must be at most 10,000 characters.'),
  days: z.string().regex(/^[1-9][0-9]*$/, 'Enter a valid number of days.'), nights: z.string().regex(/^[0-9]+$/, 'Enter a valid number of nights.'), departure_date: z.string().min(1, 'Departure date is required.'), return_date: z.string().min(1, 'Return date is required.'),
  price_per_person_rupees: z.string().regex(/^\d+(?:\.\d{1,2})?$/, 'Enter a valid price with up to two decimals.').refine((value) => Number(value) > 0, 'Price must be greater than zero.'), gst_percentage: z.string().regex(/^\d+(?:\.\d{1,2})?$/, 'Enter a valid GST percentage.').refine((value) => Number(value) >= 0 && Number(value) <= 100, 'GST must be between 0 and 100.'), seat_capacity: z.string().regex(/^[1-9][0-9]*$/, 'Enter a valid seat capacity.'),
  facilities: z.array(z.string()), accommodation_details: z.string().max(5000, 'Accommodation details are too long.'), transportation_details: z.string().max(5000, 'Transportation details are too long.'), inclusions: z.string().max(10000, 'Inclusions are too long.'), exclusions: z.string().max(10000, 'Exclusions are too long.'), itinerary: z.array(z.object({ day_number: z.number(), title: z.string(), description: z.string() })), images: z.any().optional(),
}).superRefine((values, ctx) => {
  const departure = Date.parse(values.departure_date); const returned = Date.parse(values.return_date)
  if (Number.isNaN(departure) || Number.isNaN(returned)) return
  const dateDays = Math.round((returned - departure) / 86400000) + 1
  if (Number(values.nights) !== Number(values.days) - 1 || dateDays !== Number(values.days)) ctx.addIssue({ code: 'custom', path: ['return_date'], message: 'Return date must match the selected days and nights.' })
})
