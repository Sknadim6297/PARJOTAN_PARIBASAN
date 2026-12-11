function toHundredths(value: string): number {
  if (!/^\d+(?:\.\d{0,2})?$/.test(value)) return 0

  const [whole, fraction = ''] = value.split('.')
  const hundredths = Number(whole) * 100 + Number(fraction.padEnd(2, '0'))
  return Number.isSafeInteger(hundredths) ? hundredths : 0
}

export function calculateTourPackagePricing(price: string, gstPercentage: string) {
  const pricePaise = toHundredths(price)
  const gstBasisPoints = toHundredths(gstPercentage)
  const rateScale = 10_000
  const whole = Math.floor(pricePaise / rateScale)
  const remainder = pricePaise % rateScale

  // Round half-up once, at the paise level, matching the backend.
  const gstPaise = whole * gstBasisPoints + Math.floor((remainder * gstBasisPoints + rateScale / 2) / rateScale)
  return { gstAmount: gstPaise, total: pricePaise + gstPaise }
}
