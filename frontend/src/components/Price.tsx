import { formatPrice } from '../format'
import styles from './Price.module.css'

type Props = { cents: number; msrpCents: number; discountPercent: number | null; label?: string }

export default function Price({ cents, msrpCents, discountPercent, label }: Props) {
  return (
    <div className={styles.price}>
      {discountPercent !== null && (
        <div className={styles.old}>
          <s>{formatPrice(msrpCents)}</s>
          <span className={styles.badge}>-{discountPercent}%</span>
        </div>
      )}
      <div className={styles.now}>
        {label && <span className={styles.label}>{label} </span>}
        {formatPrice(cents)}
      </div>
    </div>
  )
}
