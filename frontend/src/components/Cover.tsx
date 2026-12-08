import styles from './Cover.module.css'

// No cover art is bundled, so draw a placeholder tile. The hue comes from the title,
// so each game keeps the same colour on every screen.
function hueFor(title: string): number {
  let hash = 0
  for (const ch of title) hash = (hash * 31 + ch.charCodeAt(0)) % 360
  return 240 + (hash % 100) // blues to magentas, matching the purple theme
}

export default function Cover({ title, name, imageUrl }: { title: string; name: string; imageUrl: string | null }) {
  if (imageUrl) return <img className={styles.cover} src={imageUrl} alt={title} loading="lazy" />
  const hue = hueFor(title)
  return (
    <div
      className={styles.cover}
      style={{ background: `linear-gradient(135deg, hsl(${hue} 70% 38%), hsl(${hue + 40} 70% 22%))` }}
      role="img"
      aria-label={title}
    >
      <span className={styles.name}>{name}</span>
    </div>
  )
}
