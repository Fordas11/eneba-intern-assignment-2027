import { useSearchParams } from 'react-router'
import { useFetch } from '../api/useFetch'
import type { Filters, Paginated, ProductCardData } from '../api/types'
import FilterSidebar from '../components/FilterSidebar'
import Pagination from '../components/Pagination'
import ProductCard from '../components/ProductCard'
import styles from './StorePage.module.css'

// Only these URL params are sent to the API (it ignores anything else anyway).
const API_PARAMS = ['q', 'platform', 'region', 'min_price', 'max_price', 'sort', 'page']
const split = (value: string | null) => (value ? value.split(',') : [])

export default function StorePage() {
  // The URL is the single source of truth for filters, so links can be shared and Back works.
  const [params, setParams] = useSearchParams()

  const apiQuery = new URLSearchParams()
  for (const key of API_PARAMS) {
    const value = params.get(key)
    if (value) apiQuery.set(key, value)
  }

  const filters = useFetch<{ data: Filters }>('/filters')
  const products = useFetch<Paginated<ProductCardData>>(`/products?${apiQuery}`)

  function update(changes: Record<string, string | null>) {
    const next = new URLSearchParams(params)
    for (const [key, value] of Object.entries(changes)) {
      if (value === null) next.delete(key)
      else next.set(key, value)
    }
    if (!('page' in changes)) next.delete('page') // any filter change goes back to page 1
    setParams(next)
  }

  const q = params.get('q')
  const page = Number(params.get('page') ?? 1)

  return (
    <div className={styles.layout}>
      <FilterSidebar
        filters={filters.data?.data ?? null}
        filtersFailed={filters.error !== null}
        platforms={split(params.get('platform'))}
        regions={split(params.get('region'))}
        minPriceCents={params.get('min_price') ?? ''}
        maxPriceCents={params.get('max_price') ?? ''}
        onChange={update}
      />
      <section>
        <div className={styles.toolbar}>
          <h1>{q ? `Results for “${q}”` : 'Store'}</h1>
          <span className={styles.count}>{products.data ? `${products.data.meta.total} products` : ''}</span>
          <label className={styles.sort}>
            Sort by
            <select value={params.get('sort') ?? (q ? 'relevance' : 'newest')} onChange={(e) => update({ sort: e.target.value })}>
              {q && <option value="relevance">Best match</option>}
              <option value="newest">Newest</option>
              <option value="bestselling">Best selling</option>
              <option value="discount">Biggest discount</option>
              <option value="price_asc">Price: low to high</option>
              <option value="price_desc">Price: high to low</option>
            </select>
          </label>
        </div>

        {products.error !== null && <p className={styles.error}>Could not load products. Please try again.</p>}
        {products.data && products.data.data.length === 0 && (
          <p className={styles.empty}>{q ? `No games match “${q}”. Check the spelling or try fewer words.` : 'No products match your filters.'}</p>
        )}
        {products.data && (
          <div className={`${styles.grid} ${products.loading ? styles.loading : ''}`}>
            {products.data.data.map((product) => (
              <ProductCard key={product.id} product={product} />
            ))}
          </div>
        )}
        {!products.data && products.error === null && <p className={styles.empty}>Loading…</p>}

        {products.data && (
          <Pagination
            page={page}
            lastPage={products.data.meta.last_page}
            onChange={(p) => {
              update({ page: String(p) })
              window.scrollTo({ top: 0 })
            }}
          />
        )}
      </section>
    </div>
  )
}
