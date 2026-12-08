import { useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router'
import { api } from '../api/client'
import type { OrderDetail } from '../api/types'
import { useFetch } from '../api/useFetch'
import { useCart } from '../cart/context'
import { formatPrice } from '../format'
import { timeLeft, useNow } from '../hooks'
import styles from './Checkout.module.css'
import Button from '../components/Button'

/** Simulated payment provider: the buyer picks the outcome. No real money is involved. */
export default function PaymentPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const cart = useCart()
  const now = useNow()
  const { data, error } = useFetch<{ data: OrderDetail }>(`/orders/${id}`)
  const [pending, setPending] = useState(false)

  if (error !== null) return <p>Could not load this order. <Link to="/orders">My orders</Link></p>
  if (!data) return <p>Loading…</p>

  const order = data.data
  // Paid, failed or expired orders can't be paid: show the order instead.
  if (order.status !== 'pending') return <Navigate to={`/orders/${order.id}`} replace />

  const remaining = timeLeft(order.expires_at, now)

  async function pay(outcome: 'success' | 'fail') {
    setPending(true)
    try {
      await api(`/orders/${order.id}/pay`, { method: 'POST', body: JSON.stringify({ outcome }) })
      if (outcome === 'success') cart.clear()
    } catch {
      // 409 (expired / already handled) or network error: the order page shows the real state.
    }
    navigate(`/orders/${order.id}`, { replace: true })
  }

  return (
    <div className={styles.page}>
      <h1>Payment</h1>
      <div className={styles.info}>
        This is a simulated payment page. No card is charged: choose how the payment should end.
      </div>
      <div className={styles.panel}>
        <p className={styles.muted}>
          Order #{order.id} · {order.items.length} {order.items.length === 1 ? 'key' : 'keys'}
        </p>
        <div className={styles.total}>{formatPrice(order.total_cents)}</div>
        <p>
          {remaining ? (
            <>
              Your keys are reserved for <span className={styles.countdown}>{remaining}</span>.
            </>
          ) : (
            <span className={styles.countdown}>Your reservation has expired.</span>
          )}
        </p>
        <div className={styles.actions}>
          <Button variant="secondary" disabled={pending || !remaining} onClick={() => pay('fail')}>
            Simulate failed payment
          </Button>
          <Button disabled={pending || !remaining} onClick={() => pay('success')}>
            Pay {formatPrice(order.total_cents)} (simulate success)
          </Button>
        </div>
      </div>
    </div>
  )
}
