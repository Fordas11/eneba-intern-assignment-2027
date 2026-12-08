import { useRef, useState } from 'react'
import { Link, useParams } from 'react-router'
import { api, ApiError, fieldErrors } from '../api/client'
import type { OrderDetail, OrderItem } from '../api/types'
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

/** •••••-•••••-ENEGY: hide everything except the last group (or the last 5 characters if there are no dashes). */
function maskKey(code: string): string {
  const groups = code.split('-')
  if (groups.length > 1) return [...groups.slice(0, -1).map((g) => '•'.repeat(g.length)), groups.at(-1)].join('-')
  return '•'.repeat(Math.max(code.length - 5, 0)) + code.slice(-5)
}

/** Revealing is recorded on the server because revealed keys can't be refunded, so ask first. */
function RevealKey({ orderId, item }: { orderId: number; item: OrderItem }) {
  const [code, setCode] = useState(item.key)
  const [confirmed, setConfirmed] = useState(false)
  const dialogRef = useRef<HTMLDialogElement>(null)
  const [shown, setShown] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  if (code) {
    return (
      <>
        <code className={styles.key}>{shown ? code : maskKey(code)}</code>
        <button className={styles.copy} onClick={() => setShown(!shown)} aria-pressed={shown}>
          {shown ? 'Hide' : 'Show'}
        </button>
        {/* Copies the real code even while it is masked. */}
        <CopyButton text={code} />
      </>
    )
  }

  function close() {
    dialogRef.current?.close()
    setConfirmed(false)
    setError(null)
  }

  async function reveal() {
    setBusy(true)
    setError(null)
    try {
      const res = await api<{ data: OrderItem }>(`/orders/${orderId}/items/${item.id}/reveal`, { method: 'POST' })
      setCode(res.data.key)
    } catch (e) {
      setError(fieldErrors(e).form)
    } finally {
      setBusy(false)
    }
  }

  const where = `${item.product.platform} · ${item.product.region}`

  return (
    <>
      <button className={`${styles.copy} ${styles.revealBtn}`} onClick={() => dialogRef.current?.showModal()}>
        Reveal key
      </button>
      {/* A native <dialog> opened with showModal() gives us the backdrop, focus trapping and Escape to close. */}
      <dialog ref={dialogRef} className={styles.modal} onClose={() => setConfirmed(false)}>
        <h2>Reveal your key?</h2>
        <p className={styles.where}>
          {gameName(item.product.title, item.product.platform)} · <strong>{where}</strong>
        </p>
        <p className={styles.warning}>
          Make sure your account matches the platform and region. After revealing the key it can't be refunded.
        </p>
        <label className={styles.confirm}>
          <input type="checkbox" checked={confirmed} onChange={(e) => setConfirmed(e.target.checked)} />
          My account matches {where}
        </label>
        {error && <p className={styles.warning}>{error}</p>}
        <div className={styles.modalActions}>
          <button className={styles.secondary} onClick={close}>
            Cancel
          </button>
          <button className={`${styles.copy} ${styles.revealBtn}`} disabled={!confirmed || busy} onClick={reveal}>
            {busy ? 'Revealing…' : 'Confirm and reveal'}
          </button>
        </div>
      </dialog>
    </>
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
        <div className={styles.success}>Payment successful. Reveal each key below when you're ready to redeem it.</div>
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
                  {order.status === 'paid' ? (
                    <RevealKey orderId={order.id} item={item} />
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
