import { Link } from 'react-router'
import type { ProductCardData } from '../api/types'
import ProductCard from '../components/ProductCard'
import styles from './ProductRow.module.css'

/** A titled, horizontally scrolling row of product cards with a "See all" link to the store. */
export default function ProductRow({ title, seeAll, products }: { title: string; seeAll: string | null; products: ProductCardData[] }) {
  return (
    <section className={styles.row}>
      <div className={styles.head}>
        <h2>{title}</h2>
        {seeAll && (
          <Link to={seeAll} className={styles.seeAll}>
            See all
          </Link>
        )}
      </div>
      <div className={styles.scroller}>
        {products.map((product) => (
          <div key={product.id} className={styles.cell}>
            <ProductCard product={product} />
          </div>
        ))}
      </div>
    </section>
  )
}
