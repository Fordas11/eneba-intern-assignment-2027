import type { SellerReview } from '../api/types'
import Stars from './Stars'
import styles from './ReviewList.module.css'

/** Reviews as cards: stars, who and what, date, comment. Used on the seller dashboard and the public seller page. */
export default function ReviewList({ reviews }: { reviews: SellerReview[] }) {
  return (
    <ul className={styles.reviews}>
      {reviews.map((review) => (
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
  )
}
