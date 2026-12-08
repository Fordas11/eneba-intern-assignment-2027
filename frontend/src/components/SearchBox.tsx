import { useEffect, useId, useState, type KeyboardEvent } from 'react'
import { useNavigate, useSearchParams } from 'react-router'
import { api } from '../api/client'
import type { ProductCardData } from '../api/types'
import { formatPrice, gameName } from '../format'
import styles from './SearchBox.module.css'

const DEBOUNCE_MS = 200
const MIN_CHARS = 2 // the API returns nothing for one letter anyway

type Suggestions = { term: string; items: ProductCardData[] }

/**
 * Header search with autocomplete. Accessible "combobox" pattern: the input owns a listbox, arrow keys
 * move the highlighted option (aria-activedescendant), Enter opens it, Escape closes.
 */
export default function SearchBox() {
  const navigate = useNavigate()
  const [params] = useSearchParams()
  const [query, setQuery] = useState(() => params.get('q') ?? '')
  const [suggestions, setSuggestions] = useState<Suggestions | null>(null)
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(-1) // highlighted option; -1 = none
  const listId = useId()

  const term = query.trim()

  useEffect(() => {
    if (term.length < MIN_CHARS) return
    // Each keystroke cancels the previous timer AND aborts the previous request, so only the latest
    // term is ever fetched and a slow old response can never overwrite a newer one.
    const controller = new AbortController()
    const timer = setTimeout(() => {
      api<{ data: ProductCardData[] }>(`/search/suggest?q=${encodeURIComponent(term)}`, { signal: controller.signal })
        .then((res) => {
          setSuggestions({ term, items: res.data })
          setActive(-1)
        })
        .catch(() => {}) // aborted, or network error: keep showing the last suggestions
    }, DEBOUNCE_MS)
    return () => {
      clearTimeout(timer)
      controller.abort()
    }
  }, [term])

  const items = term.length >= MIN_CHARS && suggestions ? suggestions.items : []
  const showList = open && term.length >= MIN_CHARS && suggestions !== null
  const optionCount = items.length + 1 // last option: "See all results"

  function goToResults() {
    setOpen(false)
    if (term) navigate(`/store?q=${encodeURIComponent(term)}`)
  }

  function choose(index: number) {
    if (index >= 0 && index < items.length) {
      setOpen(false)
      navigate(`/product/${items[index].slug}`)
    } else {
      goToResults()
    }
  }

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!showList) return setOpen(true)
      e.preventDefault() // keep the cursor from jumping to the start/end of the input
      // Wrap around: down from the last option goes to the first, up from the first goes to the last.
      if (e.key === 'ArrowDown') setActive((i) => (i + 1) % optionCount)
      else setActive((i) => (i <= 0 ? optionCount - 1 : i - 1))
    } else if (e.key === 'Enter') {
      e.preventDefault()
      if (showList && active >= 0) choose(active)
      else goToResults()
    } else if (e.key === 'Escape') {
      setOpen(false)
      setActive(-1)
    }
  }

  return (
    <div className={styles.box}>
      <input
        className={styles.input}
        type="search"
        placeholder="Search games, e.g. witcher"
        value={query}
        role="combobox"
        aria-label="Search products"
        aria-expanded={showList}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={showList && active >= 0 ? `${listId}-${active}` : undefined}
        onChange={(e) => {
          setQuery(e.target.value)
          setOpen(true)
          setActive(-1)
        }}
        onFocus={() => setOpen(true)}
        onBlur={() => setOpen(false)}
        onKeyDown={onKeyDown}
      />
      {showList && (
        // onMouseDown preventDefault keeps focus in the input, so blur doesn't close the list before the click lands.
        <ul id={listId} role="listbox" className={styles.list} onMouseDown={(e) => e.preventDefault()}>
          {items.length === 0 && <li className={styles.empty}>No games match “{term}”</li>}
          {items.map((p, i) => (
            <li
              key={p.id}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={active === i}
              className={`${styles.option} ${active === i ? styles.active : ''}`}
              onMouseEnter={() => setActive(i)}
              onClick={() => choose(i)}
            >
              <span className={styles.name}>
                {gameName(p.title, p.platform)}
                <small>
                  {p.platform} · {p.region}
                </small>
              </span>
              {p.min_price_cents !== null && <span className={styles.price}>{formatPrice(p.min_price_cents)}</span>}
            </li>
          ))}
          <li
            id={`${listId}-${items.length}`}
            role="option"
            aria-selected={active === items.length}
            className={`${styles.option} ${styles.all} ${active === items.length ? styles.active : ''}`}
            onMouseEnter={() => setActive(items.length)}
            onClick={goToResults}
          >
            See all results for “{term}”
          </li>
        </ul>
      )}
    </div>
  )
}
