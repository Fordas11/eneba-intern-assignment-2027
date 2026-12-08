// Shapes of the JSON the Laravel API returns (see backend/app/Http/Resources).
export type ProductCardData = {
  id: number
  slug: string
  title: string
  platform: string
  region: string
  genre: string
  image_url: string | null
  release_date: string
  msrp_cents: number
  min_price_cents: number | null
  discount_percent: number | null
}

export type Seller = { id: number; name: string; rating: number }
export type Offer = { id: number; price_cents: number; stock: number; seller: Seller }
export type ProductDetailData = ProductCardData & { description: string; offers: Offer[] }

export type Paginated<T> = {
  data: T[]
  meta: { current_page: number; last_page: number; total: number; per_page: number }
}

export type Filters = { platforms: string[]; regions: string[] }
