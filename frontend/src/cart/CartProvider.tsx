import { useEffect, useMemo, useState, type ReactNode } from 'react'
import { CartContext, type CartItem, type CartState } from './context'

const STORAGE_KEY = 'cart'

function load(): CartItem[] {
  try {
    const parsed = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '[]')
    return Array.isArray(parsed) ? parsed : []
  } catch {
    return [] // corrupted value: start with an empty cart
  }
}

/** Cart kept in localStorage: no account needed to fill it, and it survives reloads. */
export function CartProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<CartItem[]>(load)

  // Save on every change.
  useEffect(() => {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(items))
  }, [items])

  // Another tab changed the cart: pick up its version.
  useEffect(() => {
    const onStorage = (e: StorageEvent) => {
      if (e.key === STORAGE_KEY) setItems(load())
    }
    window.addEventListener('storage', onStorage)
    return () => window.removeEventListener('storage', onStorage)
  }, [])

  const value = useMemo<CartState>(() => {
    const clamp = (qty: number, max: number) => Math.max(0, Math.min(qty, max))
    return {
      items,
      count: items.reduce((sum, i) => sum + i.qty, 0),
      totalCents: items.reduce((sum, i) => sum + i.qty * i.priceCents, 0),
      qtyOf: (offerId) => items.find((i) => i.offerId === offerId)?.qty ?? 0,
      add: (item, qty = 1) =>
        setItems((list) => {
          const existing = list.find((i) => i.offerId === item.offerId)
          if (!existing) return [...list, { ...item, qty: clamp(qty, item.maxQty) }]
          return list.map((i) => (i.offerId === item.offerId ? { ...i, ...item, qty: clamp(i.qty + qty, item.maxQty) } : i))
        }),
      setQty: (offerId, qty) =>
        setItems((list) =>
          qty <= 0
            ? list.filter((i) => i.offerId !== offerId)
            : list.map((i) => (i.offerId === offerId ? { ...i, qty: clamp(qty, i.maxQty) } : i)),
        ),
      remove: (offerId) => setItems((list) => list.filter((i) => i.offerId !== offerId)),
      clear: () => setItems([]),
    }
  }, [items])

  return <CartContext.Provider value={value}>{children}</CartContext.Provider>
}
