import { Link, useParams } from 'react-router'
import { ApiError } from '../api/client'
import type { SellerProfile } from '../api/types'
import { useFetch } from '../api/useFetch'
import Stars, { SellerRating } from '../components/Stars'
import styles from './SellerPage.module.css'

/** Public seller page: rating and the latest reviews. */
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
  return (
    <div className={styles.page}>
      <h1>{seller.name}</h1>
      <p className={styles.rating}>
        <SellerRating rating={seller.rating} reviews={seller.reviews_count} />
      </p>
      {seller.reviews_count === 0 && seller.rating !== null && (
        <p className={styles.note}>No buyer reviews yet: this is the rating the seller started with.</p>
      )}

      <h2>Reviews</h2>
      {seller.reviews.length === 0 ? (
        <p className={styles.note}>No reviews yet.</p>
      ) : (
        <ul className={styles.reviews}>
          {seller.reviews.map((review) => (
            <li key={review.id} className={styles.review}>
              <div className={styles.head}>
                <Stars value={review.rating} />
                <span className={styles.meta}>
                  {review.buyer} · {review.product} · {new Date(review.created_at).toLocaleDateString()}
                </span>
              </div>
              {review.comment && <p>{review.comment}</p>}
            </li>
          ))}
        </ul>
      )}
      {seller.reviews_count > seller.reviews.length && (
        <p className={styles.note}>Showing the latest {seller.reviews.length} of {seller.reviews_count} reviews.</p>
      )}
    </div>
  )
}
