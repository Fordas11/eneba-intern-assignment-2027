import type { HomeBlockData, HomeLayoutItem } from '../api/types'
import { useFetch } from '../api/useFetch'
import BannerBlock from './BannerBlock'
import styles from './HomeBlock.module.css'
import ProductRow from './ProductRow'

/** Maps a block type to the component that draws it. A type this frontend doesn't know is skipped. */
function render(block: HomeBlockData) {
  switch (block.type) {
    case 'banner':
      return <BannerBlock banners={block.items} />
    case 'bestsellers':
    case 'deals':
    case 'new_releases':
      return <ProductRow title={block.title} seeAll={block.see_all} products={block.items} />
    default:
      return null
  }
}

/**
 * One homepage block. It fetches its own content, so it has its own loading and error state:
 * a slow or failing block never holds back (or breaks) the others.
 */
export default function HomeBlock({ block }: { block: HomeLayoutItem }) {
  const { data, error } = useFetch<{ data: HomeBlockData }>(`/home/blocks/${block.id}`)

  if (error !== null) {
    return (
      <p className={styles.error} role="alert">
        Could not load “{block.title}”. Reload the page to try again.
      </p>
    )
  }
  if (!data) return <div className={styles.loading} aria-busy="true" aria-label={`Loading ${block.title}`} />
  if (data.data.items.length === 0) return null // nothing to show, so no bare heading

  return render(data.data)
}
