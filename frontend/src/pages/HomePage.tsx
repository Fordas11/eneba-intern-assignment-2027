import type { HomeLayoutItem } from '../api/types'
import { useFetch } from '../api/useFetch'
import HomeBlock from '../home/HomeBlock'

/** The backend decides which blocks exist and in what order; each block then loads its own content. */
export default function HomePage() {
  const { data, error } = useFetch<{ data: HomeLayoutItem[] }>('/home/layout')

  if (error !== null) return <p>Could not load the homepage. Please try again.</p>
  if (!data) return <p>Loading…</p>

  return (
    <div>
      {data.data.map((block) => (
        <HomeBlock key={block.id} block={block} />
      ))}
    </div>
  )
}
