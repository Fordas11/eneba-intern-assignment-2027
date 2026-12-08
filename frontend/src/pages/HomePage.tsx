import type { HomeBlockData } from '../api/types'
import { useFetch } from '../api/useFetch'
import BannerBlock from '../home/BannerBlock'
import ProductRow from '../home/ProductRow'

/** Renders whatever GET /api/home returns: the backend decides which blocks exist and in what order. */
function renderBlock(block: HomeBlockData) {
  switch (block.type) {
    case 'banner':
      return <BannerBlock key={block.id} banners={block.items} />
    case 'bestsellers':
    case 'deals':
    case 'new_releases':
      return <ProductRow key={block.id} title={block.title} seeAll={block.see_all} products={block.items} />
    default:
      return null // a block type this frontend doesn't know yet is skipped
  }
}

export default function HomePage() {
  const { data, error } = useFetch<{ data: HomeBlockData[] }>('/home')

  if (error !== null) return <p>Could not load the homepage. Please try again.</p>
  if (!data) return <p>Loading…</p>

  return <div>{data.data.map(renderBlock)}</div>
}
