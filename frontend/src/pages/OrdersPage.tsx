import { Link } from 'react-router'
import type { OrderSummary } from '../api/types'
import { useFetch } from '../api/useFetch'
import StatusBadge from '../components/StatusBadge'
import { formatPrice } from '../format'
import styles from './Checkout.module.css'

export default function OrdersPage() {
  const { data, error } = useFetch<{ data: OrderSummary[] }>('/orders')

  return (
    <div className={styles.page}>
      <h1>My orders</h1>
      {error !== null && <p>Could not load your orders.</p>}
      {data && data.data.length === 0 && (
        <div className={styles.panel}>
          <p>You have no orders yet.</p>
          <Link to="/store" className={styles.primary}>
            Browse the store
          </Link>
        </div>
      )}
      {data?.data.map((order) => (
        <Link key={order.id} to={`/orders/${order.id}`} className={styles.orderRow}>
          <strong>#{order.id}</strong>
          <span className={styles.grow}>
            {order.items_count} {order.items_count === 1 ? 'key' : 'keys'}
            <span className={styles.sub}>{new Date(order.created_at).toLocaleString()}</span>
          </span>
          <StatusBadge status={order.status} />
          <span className={styles.money}>{formatPrice(order.total_cents)}</span>
        </Link>
      ))}
    </div>
  )
}
