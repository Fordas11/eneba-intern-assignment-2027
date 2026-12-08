import { Link } from 'react-router'
import { useCart } from '../cart/context'
import { formatPrice } from '../format'
import styles from './Checkout.module.css'

export default function CartPage() {
  const cart = useCart()

  if (cart.items.length === 0) {
    return (
      <div className={styles.page}>
        <h1>Your cart</h1>
        <div className={styles.panel}>
          <p>Your cart is empty.</p>
          <Link to="/store" className={styles.primary}>
            Browse the store
          </Link>
        </div>
      </div>
    )
  }

  return (
    <div className={styles.page}>
      <h1>Your cart</h1>
      <div className={styles.panel}>
        <table className={styles.lines}>
          <thead>
            <tr>
              <th>Game</th>
              <th className={styles.hideSmall}>Seller</th>
              <th>Quantity</th>
              <th className={styles.right}>Total</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {cart.items.map((item) => (
              <tr key={item.offerId}>
                <td>
                  <Link to={`/product/${item.slug}`}>{item.name}</Link>
                  <span className={styles.sub}>
                    {item.platform} · {item.region} · {formatPrice(item.priceCents)} each
                  </span>
                </td>
                <td className={styles.hideSmall}>{item.seller}</td>
                <td>
                  <div className={styles.stepper}>
                    <button aria-label="One less" onClick={() => cart.setQty(item.offerId, item.qty - 1)}>
                      −
                    </button>
                    <span>{item.qty}</span>
                    <button
                      aria-label="One more"
                      disabled={item.qty >= item.maxQty}
                      onClick={() => cart.setQty(item.offerId, item.qty + 1)}
                    >
                      +
                    </button>
                  </div>
                </td>
                <td className={`${styles.right} ${styles.money}`}>{formatPrice(item.qty * item.priceCents)}</td>
                <td className={styles.right}>
                  <button className={styles.remove} aria-label={`Remove ${item.name}`} onClick={() => cart.remove(item.offerId)}>
                    ✕
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className={`${styles.panel} ${styles.summary}`}>
        <div className={styles.total}>
          {formatPrice(cart.totalCents)}
          <small>
            {cart.count} {cart.count === 1 ? 'key' : 'keys'} · keys are reserved for 15 minutes at checkout
          </small>
        </div>
        <Link to="/checkout" className={styles.primary}>
          Proceed to checkout
        </Link>
      </div>
    </div>
  )
}
