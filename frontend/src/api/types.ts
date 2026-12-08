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

export type OrderStatus = 'pending' | 'paid' | 'failed' | 'expired'

export type OrderSummary = {
  id: number
  status: OrderStatus
  total_cents: number
  items_count: number
  expires_at: string
  paid_at: string | null
  created_at: string
}

export type OrderItem = {
  id: number
  price_cents: number
  seller: string
  product: { slug: string; title: string; platform: string; region: string }
  revealed_at: string | null
  /** The game key. Only present once the buyer has revealed it (paid orders only). */
  key: string | null
}

export type OrderDetail = Omit<OrderSummary, 'items_count'> & { items: OrderItem[] }
