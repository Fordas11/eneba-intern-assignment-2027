import { useState } from 'react'
import { Link } from 'react-router'
import type { Banner } from '../api/types'
import styles from './BannerBlock.module.css'

/** The big banner on top. Shows one banner at a time; the dots switch between them. */
export default function BannerBlock({ banners }: { banners: Banner[] }) {
  const [index, setIndex] = useState(0)
  const banner = banners[index] ?? banners[0]
  if (!banner) return null

  return (
    <section className={styles.hero} aria-label="Featured">
      <div
        className={styles.slide}
        style={banner.image_url ? { backgroundImage: `linear-gradient(90deg, rgb(31 10 77 / 0.85), transparent), url(${banner.image_url})` } : undefined}
      >
        <h2>{banner.title}</h2>
        {banner.subtitle && <p>{banner.subtitle}</p>}
        <Link to={banner.link_url} className={styles.cta}>
          Shop now
        </Link>
      </div>
      {banners.length > 1 && (
        <div className={styles.dots}>
          {banners.map((b, i) => (
            <button
              key={b.id}
              className={i === index ? styles.active : undefined}
              aria-label={`Show banner ${i + 1}: ${b.title}`}
              aria-current={i === index}
              onClick={() => setIndex(i)}
            />
          ))}
        </div>
      )}
    </section>
  )
}
