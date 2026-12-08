import { Link } from 'react-router'
import type { ProductCardData } from '../api/types'
import { gameName } from '../format'
import Cover from './Cover'
import Price from './Price'
import styles from './ProductCard.module.css'

export default function ProductCard({ product }: { product: ProductCardData }) {
  return (
    <Link to={`/product/${product.slug}`} className={styles.card}>
      <Cover title={product.title} name={gameName(product.title, product.platform)} imageUrl={product.image_url} />
      <div className={styles.body}>
        <div className={styles.meta}>
          {product.platform} · {product.region}
        </div>
        <h3 className={styles.title}>{gameName(product.title, product.platform)}</h3>
        {product.min_price_cents !== null && (
          <Price
            cents={product.min_price_cents}
            msrpCents={product.msrp_cents}
            discountPercent={product.discount_percent}
            label="From"
          />
        )}
      </div>
    </Link>
  )
}
