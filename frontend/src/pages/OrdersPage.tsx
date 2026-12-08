import { useFetch } from '../api/useFetch'
import { formatPrice } from '../format'

type OrderRow = { id: number; status: string; total_cents: number; created_at: string }

// Order history. Creating orders arrives with checkout; for now this lists whatever exists.
export default function OrdersPage() {
  const { data, error } = useFetch<{ data: OrderRow[] }>('/orders')

  return (
    <div>
      <h1>My orders</h1>
      {error !== null && <p>Could not load your orders.</p>}
      {data && data.data.length === 0 && <p>You have no orders yet.</p>}
      {data?.data.map((order) => (
        <p key={order.id}>
          #{order.id} · {order.status} · {formatPrice(order.total_cents)} · {new Date(order.created_at).toLocaleString()}
        </p>
      ))}
    </div>
  )
}
