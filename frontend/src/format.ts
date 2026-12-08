const euro = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' })

/** Prices are integer cents everywhere; convert only for display. */
export function formatPrice(cents: number): string {
  return euro.format(cents / 100)
}

/** "Elden Ring Steam Key (Global)" -> "Elden Ring": the title minus the platform/region suffix. */
export function gameName(title: string, platform: string): string {
  return title.split(` ${platform} Key (`)[0]
}

/** Word for a rating, like the "Excellent rating" Eneba prints next to its seller score. The cut-offs are ours. */
export function ratingLabel(rating: number): string {
  if (rating >= 4.5) return 'Excellent'
  if (rating >= 4) return 'Very good'
  if (rating >= 3) return 'Good'
  return 'Fair'
}
