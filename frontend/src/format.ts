const euro = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' })

/** Prices are integer cents everywhere; convert only for display. */
export function formatPrice(cents: number): string {
  return euro.format(cents / 100)
}

/** "Elden Ring Steam Key (Global)" -> "Elden Ring": the title minus the platform/region suffix. */
export function gameName(title: string, platform: string): string {
  return title.split(` ${platform} Key (`)[0]
}
