import { createContext, useContext } from 'react'

/** One cart line = one seller's offer (sellers price the same game differently). */
export type CartItem = {
  offerId: number
  qty: number
  /** Most the buyer may add: the offer's stock when added, capped at 10 (the API's per-order limit). */
  maxQty: number
  // Display snapshot, so the cart renders without extra requests. The server re-reads real prices at checkout.
  slug: string
  name: string
  platform: string
  region: string
  seller: string
  priceCents: number
}

export type CartState = {
  items: CartItem[]
  count: number
  totalCents: number
  qtyOf: (offerId: number) => number
  add: (item: Omit<CartItem, 'qty'>, qty?: number) => void
  setQty: (offerId: number, qty: number) => void
  remove: (offerId: number) => void
  clear: () => void
}

export const CartContext = createContext<CartState | null>(null)

export function useCart(): CartState {
  const ctx = useContext(CartContext)
  if (!ctx) throw new Error('useCart must be used inside <CartProvider>')
  return ctx
}
