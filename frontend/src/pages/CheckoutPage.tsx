import { useState } from 'react'
import { useNavigate } from 'react-router'
import { api, ApiError } from '../api/client'
import type { OrderDetail } from '../api/types'
import { useAuth } from '../auth/context'
import { useCart } from '../cart/context'
import { formatPrice } from '../format'
import styles from './Checkout.module.css'
import Button from '../components/Button'

type StockConflict = { message: string; offer_id: number; available: number }

/** Signed-in only (behind RequireAuth). Turns the cart into an order: the server reserves the keys. */
export default function CheckoutPage() {
  const { user } = useAuth()
  const cart = useCart()
  const navigate = useNavigate()
  const [error, setError] = useState<string | null>(null)
  const [pending, setPending] = useState(false)

  async function placeOrder() {
    setPending(true)
    setError(null)
    try {
      const res = await api<{ data: OrderDetail }>('/orders', {
        method: 'POST',
        body: JSON.stringify({ items: cart.items.map((i) => ({ offer_id: i.offerId, qty: i.qty })) }),
      })
      navigate(`/orders/${res.data.id}/pay`)
    } catch (e) {
      setPending(false)
      if (e instanceof ApiError && e.status === 409) {
        // Someone bought keys since the cart was filled: shrink that line to what is left and explain.
        const conflict = e.body as StockConflict
        const item = cart.items.find((i) => i.offerId === conflict.offer_id)
        cart.setQty(conflict.offer_id, conflict.available)
        setError(
          `${item ? `${item.name} (${item.seller}): ` : ''}${conflict.message} ` +
            (conflict.available > 0 ? 'We reduced the quantity in your cart.' : 'We removed it from your cart.'),
        )
      } else if (e instanceof ApiError && e.status === 422) {
        // Errors come back per cart line as items.<index>.offer_id ("You can't buy your own offer.").
        const errors = (e.body as { errors?: Record<string, string[]> } | null)?.errors ?? {}
        const lines = Object.entries(errors).map(([key, messages]) => {
          const item = cart.items[Number(key.split('.')[1])]
          return `${item ? `${item.name} (${item.seller}): ` : ''}${messages[0]}`
        })
        setError(lines.length ? `${lines.join(' ')} Please remove it from your cart.` : 'Some items in your cart are no longer sold. Please remove them and try again.')
      } else {
        setError('Could not place your order. Please try again.')
      }
    }
  }

  if (cart.items.length === 0) {
    return (
      <div className={styles.page}>
        <h1>Checkout</h1>
        {error && <div className={styles.error}>{error}</div>}
        <div className={styles.panel}>
          <p>Your cart is empty.</p>
          <Button to="/store">Browse the store</Button>
        </div>
      </div>
    )
  }

  return (
    <div className={styles.page}>
      <h1>Checkout</h1>
      {error && <div className={styles.error}>{error}</div>}
      <div className={styles.panel}>
        <table className={styles.lines}>
          <tbody>
            {cart.items.map((item) => (
              <tr key={item.offerId}>
                <td>
                  {item.name}
                  <span className={styles.sub}>
                    {item.platform} · {item.region} · sold by {item.seller}
                  </span>
                </td>
                <td className={styles.right}>× {item.qty}</td>
                <td className={`${styles.right} ${styles.money}`}>{formatPrice(item.qty * item.priceCents)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className={`${styles.panel} ${styles.summary}`}>
        <div className={styles.total}>
          {formatPrice(cart.totalCents)}
          <small>Your keys appear on the order page right after payment. Signed in as {user?.email}.</small>
        </div>
        <div className={styles.actions}>
          <Button to="/cart" variant="secondary">
            Edit cart
          </Button>
          <Button disabled={pending} onClick={placeOrder}>
            {pending ? 'Reserving keys…' : 'Reserve keys and pay'}
          </Button>
        </div>
      </div>
    </div>
  )
}
