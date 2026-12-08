import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { ApiError } from '../api/client'
import type { OrderDetail } from '../api/types'
import { useFetch } from '../api/useFetch'
import StatusBadge from '../components/StatusBadge'
import { formatPrice, gameName } from '../format'
import { timeLeft, useNow } from '../hooks'
import styles from './Checkout.module.css'

function CopyButton({ text }: { text: string }) {
  const [copied, setCopied] = useState(false)
  return (
    <button
      className={styles.copy}
      onClick={() =>
        navigator.clipboard.writeText(text).then(() => {
          setCopied(true)
          setTimeout(() => setCopied(false), 1500)
        })
      }
    >
      {copied ? 'Copied' : 'Copy'}
    </button>
  )
}

export default function OrderPage() {
  const { id } = useParams()
  const now = useNow()
  const { data, error } = useFetch<{ data: OrderDetail }>(`/orders/${id}`)

  if (error instanceof ApiError && error.status === 404) return <p>Order not found. <Link to="/orders">My orders</Link></p>
  if (error !== null) return <p>Could not load this order.</p>
  if (!data) return <p>Loading…</p>

  const order = data.data
  const remaining = timeLeft(order.expires_at, now)

  return (
    <div className={styles.page}>
      <h1>
        Order #{order.id} <StatusBadge status={order.status} />
      </h1>

      {order.status === 'paid' && (
        <div className={styles.success}>Payment successful. Your keys are below; redeem them on the platform shown.</div>
      )}
      {order.status === 'failed' && (
        <div className={styles.error}>
          The payment failed and the keys went back on sale. Your cart still has the items:{' '}
          <Link to="/cart">try again</Link>.
        </div>
      )}
      {order.status === 'expired' && (
        <div className={styles.info}>
          The 15-minute reservation ran out before payment, so the keys went back on sale.{' '}
          <Link to="/cart">Check out again</Link>.
        </div>
      )}
      {order.status === 'pending' && (
        <div className={styles.info}>
          Waiting for payment{remaining && <> · reserved for <span className={styles.countdown}>{remaining}</span></>}.{' '}
          <Link to={`/orders/${order.id}/pay`}>Go to payment</Link>
        </div>
      )}

      <div className={styles.panel}>
        <table className={styles.lines}>
          <thead>
            <tr>
              <th>Game</th>
              <th>Key</th>
              <th className={styles.right}>Price</th>
            </tr>
          </thead>
          <tbody>
            {order.items.map((item) => (
              <tr key={item.id}>
                <td>
                  <Link to={`/product/${item.product.slug}`}>{gameName(item.product.title, item.product.platform)}</Link>
                  <span className={styles.sub}>
                    {item.product.platform} · {item.product.region} · {item.seller}
                  </span>
                </td>
                <td>
                  {item.key ? (
                    <>
                      <code className={styles.key}>{item.key}</code>
                      <CopyButton text={item.key} />
                    </>
                  ) : (
                    <span className={styles.muted}>{order.status === 'pending' ? 'After payment' : '—'}</span>
                  )}
                </td>
                <td className={`${styles.right} ${styles.money}`}>{formatPrice(item.price_cents)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className={`${styles.panel} ${styles.summary}`}>
        <div className={styles.total}>
          {formatPrice(order.total_cents)}
          <small>Ordered {new Date(order.created_at).toLocaleString()}</small>
        </div>
        <Link to="/orders" className={styles.secondary}>
          All orders
        </Link>
      </div>
    </div>
  )
}
