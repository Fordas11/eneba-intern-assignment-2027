import type { FormEvent } from 'react'
import type { Filters } from '../api/types'
import styles from './FilterSidebar.module.css'
import Button from './Button'

type Props = {
  filters: Filters | null
  filtersFailed: boolean
  platforms: string[]
  regions: string[]
  minPriceCents: string
  maxPriceCents: string
  onChange: (changes: Record<string, string | null>) => void
}

const toggle = (list: string[], value: string) =>
  list.includes(value) ? list.filter((v) => v !== value) : [...list, value]

// The URL stores prices in cents (same as the API); people type euros.
const centsToEuros = (cents: string) => (cents ? String(Number(cents) / 100) : '')
const eurosToCents = (euros: string) => (euros.trim() === '' ? null : String(Math.round(Number(euros) * 100)))

export default function FilterSidebar({ filters, filtersFailed, platforms, regions, minPriceCents, maxPriceCents, onChange }: Props) {
  function applyPrice(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    onChange({
      min_price: eurosToCents(String(form.get('min'))),
      max_price: eurosToCents(String(form.get('max'))),
    })
  }

  const group = (title: string, param: string, options: string[], selected: string[]) => (
    <fieldset className={styles.group}>
      <legend>{title}</legend>
      {options.map((option) => (
        <label key={option} className={styles.check}>
          <input
            type="checkbox"
            checked={selected.includes(option)}
            onChange={() => onChange({ [param]: toggle(selected, option).join(',') || null })}
          />
          {option}
        </label>
      ))}
    </fieldset>
  )

  return (
    <aside className={styles.sidebar}>
      <form key={`${minPriceCents}-${maxPriceCents}`} onSubmit={applyPrice} className={styles.group}>
        <h3>Price (€)</h3>
        <div className={styles.price}>
          <input name="min" type="number" min="0" step="1" placeholder="Min" defaultValue={centsToEuros(minPriceCents)} />
          <span>–</span>
          <input name="max" type="number" min="0" step="1" placeholder="Max" defaultValue={centsToEuros(maxPriceCents)} />
        </div>
        <Button type="submit" className={styles.apply}>
          Apply
        </Button>
      </form>
      {filtersFailed && (
        <p className={styles.error} role="alert">
          Could not load the platform and region filters. Reload the page to try again.
        </p>
      )}
      {filters && group('Platform', 'platform', filters.platforms, platforms)}
      {filters && group('Region', 'region', filters.regions, regions)}
    </aside>
  )
}
