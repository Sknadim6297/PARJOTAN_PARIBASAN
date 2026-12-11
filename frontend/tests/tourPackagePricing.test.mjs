import assert from 'node:assert/strict'
import test from 'node:test'
import { calculateTourPackagePricing } from '../src/tourPackagePricing.ts'

test('₹12,000 at 5% previews ₹600 of GST and a ₹12,600 total', () => {
  assert.deepEqual(calculateTourPackagePricing('12000', '5'), {
    gstAmount: 60_000,
    total: 1_260_000,
  })
})

test('fractional GST rates round half-up to the nearest paise', () => {
  assert.deepEqual(calculateTourPackagePricing('1.79', '2.50'), { gstAmount: 4, total: 183 })
  assert.deepEqual(calculateTourPackagePricing('1.80', '2.50'), { gstAmount: 5, total: 185 })
})

test('zero GST leaves the base amount unchanged', () => {
  assert.deepEqual(calculateTourPackagePricing('12000.01', '0'), { gstAmount: 0, total: 1_200_001 })
})
