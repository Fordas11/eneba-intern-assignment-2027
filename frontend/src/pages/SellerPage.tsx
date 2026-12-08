import { Link, useParams } from 'react-router'
import { ApiError } from '../api/client'
import type { SellerProfile } from '../api/types'
import { useFetch } from '../api/useFetch'
import ProductCard from '../components/ProductCard'
import ReviewList from '../components/ReviewList'
import { SellerRating } from '../components/Stars'
import styles from './SellerPage.module.css'

/** One figure with a caption under it, like the stat row on Eneba's vendor pages. */
function Stat({ value, label }: { value: string; label: string }) {
  return (
    <div className={styles.stat}>
      <strong>{value}</strong>
      <span>{label}</span>
    </div>
  )
}

/** Public seller page: header with key figures, what the seller sells, and the latest reviews. */
export default function SellerPage() {
  const { id } = useParams()
  const { data, error } = useFetch<{ data: SellerProfile }>(`/sellers/${id}`)

  if (error instanceof ApiError && error.status === 404) {
    return (
      <p>
        Seller not found. <Link to="/store">Back to the store</Link>
      </p>
    )
  }
  if (error !== null) return <p>Could not load this seller. Reload the page to try again.</p>
  if (!data) return <p>Loading…</p>

  const seller = data.data
  const since = new Date(seller.since).toLocaleDateString(undefined, { month: 'long', year: 'numeric' })

  return (
    <div>
      <header className={styles.header}>
        <div className={styles.avatar} aria-hidden="true">
          {seller.name.charAt(0).toUpperCase()}
        </div>
        <div>
          <h1>{seller.name}</h1>
          <div className={styles.stats}>
            <div className={styles.stat}>
              <strong>
                <SellerRating rating={seller.rating} reviews={seller.reviews_count} />
              </strong>
              <span>Current rating</span>
            </div>
            <Stat value={since} label="Selling on KeyBazaar since" />
            <Stat value={String(seller.keys_sold)} label="Keys sold" />
            <Stat value={String(seller.offers_count)} label="Offers in stock" />
          </div>
        </div>
      </header>
      {seller.reviews_count === 0 && seller.rating !== null && (
        <p className={styles.note}>No buyer reviews yet: this is the rating the seller started with.</p>
      )}

      <h2 className={styles.section}>Offers</h2>
      {seller.offers.length === 0 ? (
        <p className={styles.note}>Nothing in stock right now.</p>
      ) : (
        <div className={styles.grid}>
          {seller.offers.map((offer) => (
            <ProductCard key={offer.id} product={offer} />
          ))}
        </div>
      )}
      {seller.offers_count > seller.offers.length && (
        <p className={styles.note}>
          Showing the {seller.offers.length} cheapest of {seller.offers_count} offers.
        </p>
      )}

      <h2 className={styles.section}>Reviews</h2>
      {seller.reviews.length === 0 ? <p className={styles.note}>No reviews yet.</p> : <ReviewList reviews={seller.reviews} />}
      {seller.reviews_count > seller.reviews.length && (
        <p className={styles.note}>
          Showing the latest {seller.reviews.length} of {seller.reviews_count} reviews.
        </p>
      )}
    </div>
  )
}
