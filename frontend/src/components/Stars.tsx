import { ratingLabel } from '../format'
import styles from './Stars.module.css'

/** Read-only star rating, e.g. ★★★★☆ for 4. The number is for screen readers. */
export default function Stars({ value }: { value: number }) {
  const full = Math.round(value)
  return (
    <span className={styles.stars} role="img" aria-label={`${value} out of 5 stars`}>
      {'★'.repeat(full)}
      <span className={styles.off}>{'★'.repeat(5 - full)}</span>
    </span>
  )
}

/** "★ 4.5 Excellent · 12 reviews"; just "★ 4.5 Excellent" while there are no reviews (seeded rating); "New seller" with no rating at all. */
export function SellerRating({ rating, reviews }: { rating: number | null; reviews: number }) {
  if (rating === null) return <span className={styles.new}>New seller</span>
  return (
    <span className={styles.summary}>
      <span className={styles.star}>★</span> {rating.toFixed(1)}
      <span className={styles.label}> {ratingLabel(rating)}</span>
      {/* The count only appears when there are real reviews; a seeded fallback rating stands alone. */}
      {reviews > 0 && (
        <span className={styles.count}>
          {' '}
          · {reviews} {reviews === 1 ? 'review' : 'reviews'}
        </span>
      )}
    </span>
  )
}
