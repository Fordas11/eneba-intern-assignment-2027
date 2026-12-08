import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { ApiError } from '../api/client'
import { useAuth } from '../auth/context'
import { useCart } from '../cart/context'
import type { ProductDetailData } from '../api/types'
import { useFetch } from '../api/useFetch'
import Modal from '../components/Modal'
import { SellerRating } from '../components/Stars'
import Cover from '../components/Cover'
import Price from '../components/Price'
import { formatPrice, gameName } from '../format'
import styles from './ProductPage.module.css'
import Button from '../components/Button'

export default function ProductPage() {
  const { slug } = useParams()
  const cart = useCart()
  const { user } = useAuth()
  // What was just added, for the popup. Null = popup closed.
  const [added, setAdded] = useState<{ name: string; seller: string; priceCents: number } | null>(null)
  const { data, error, loading } = useFetch<{ data: ProductDetailData }>(`/products/${slug}`)

  if (error instanceof ApiError && error.status === 404) {
    return (
      <p>
        Product not found. <Link to="/store">Back to the store</Link>
      </p>
    )
  }
  if (error !== null) return <p className={styles.error}>Could not load this product. Please try again.</p>
  if (!data) return <p>{loading ? 'Loading…' : ''}</p>

  const product = data.data
  const best = product.offers[0]
  const name = gameName(product.title, product.platform)

  return (
    <div>
      <p className={styles.crumbs}>
        <Link to="/store">Store</Link> / {product.platform}
      </p>
      <div className={styles.top}>
        <div className={styles.cover}>
          <Cover title={product.title} name={name} imageUrl={product.image_url} />
        </div>
        <div className={styles.info}>
          <h1>{name}</h1>
          <div className={styles.tags}>
            <span>{product.platform}</span>
            <span>{product.region}</span>
            <span>{product.genre}</span>
            <span>Released {product.release_date}</span>
          </div>
          <p className={styles.description}>{product.description}</p>
          {best ? (
            <Price
              cents={best.price_cents}
              msrpCents={product.msrp_cents}
              discountPercent={product.discount_percent}
              label="Best price"
            />
          ) : (
            <p className={styles.soldOut}>Currently out of stock</p>
          )}
        </div>
      </div>

      <h2>Offers from sellers</h2>
      {product.offers.length === 0 ? (
        <p>No seller has this key in stock right now.</p>
      ) : (
        <div className={styles.tableWrap}>
        <table className={styles.offers}>
          <thead>
            <tr>
              <th>Seller</th>
              <th>Rating</th>
              <th>Availability</th>
              <th className={styles.right}>Price</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {product.offers.map((offer, i) => (
              <tr key={offer.id}>
                <td>
                  <Link to={`/sellers/${offer.seller.id}`} className={styles.sellerLink}>
                    {offer.seller.name}
                  </Link>{' '}
                  {i === 0 && <span className={styles.best}>Best price</span>}
                </td>
                <td>
                  <Link to={`/sellers/${offer.seller.id}`} className={styles.sellerLink}>
                    <SellerRating rating={offer.seller.rating} reviews={offer.seller.reviews_count} />
                  </Link>
                </td>
                <td>{offer.stock <= 5 ? `Only ${offer.stock} left` : 'In stock'}</td>
                <td className={`${styles.right} ${styles.price}`}>{formatPrice(offer.price_cents)}</td>
                <td className={styles.right}>
                  {offer.seller.id === user?.seller_id ? (
                    <span className={styles.yours}>Your offer</span>
                  ) : (() => {
                    // One cart line per offer: each seller has its own price and stock.
                    const inCart = cart.qtyOf(offer.id)
                    const max = Math.min(offer.stock, 10)
                    return (
                      <Button
                        disabled={inCart >= max}
                        onClick={() => {
                          setAdded({ name, seller: offer.seller.name, priceCents: offer.price_cents })
                          cart.add({
                            offerId: offer.id,
                            maxQty: max,
                            slug: product.slug,
                            name,
                            platform: product.platform,
                            region: product.region,
                            seller: offer.seller.name,
                            priceCents: offer.price_cents,
                          })
                        }}
                      >
                        {inCart === 0 ? 'Add to cart' : inCart >= max ? `In cart (${inCart}) · max` : `In cart (${inCart}) · add`}
                      </Button>
                    )
                  })()}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      )}

      <Modal open={added !== null} onClose={() => setAdded(null)}>
        <h2>Added to cart</h2>
        {added && (
          <div className={styles.added}>
            <strong>{added.name}</strong>
            <span>
              Seller: {added.seller} · {formatPrice(added.priceCents)}
            </span>
          </div>
        )}
        <p className={styles.cartTotal}>
          Cart total ({cart.count} {cart.count === 1 ? 'key' : 'keys'}): <strong>{formatPrice(cart.totalCents)}</strong>
        </p>
        <div className={styles.popupActions}>
          <Button variant="secondary" onClick={() => setAdded(null)}>
            Continue shopping
          </Button>
          <Button to="/checkout">Go to checkout</Button>
        </div>
      </Modal>
    </div>
  )
}
