import { useEffect, useState, type FormEvent } from 'react'
import { Link } from 'react-router'
import { api, fieldErrors } from '../api/client'
import type { KeyUploadResult, PickerProduct, SellerOffer, SellerReviews, SellerTotals } from '../api/types'
import { useFetch } from '../api/useFetch'
import { useAuth } from '../auth/context'
import Button from '../components/Button'
import Modal from '../components/Modal'
import ReviewList from '../components/ReviewList'
import { SellerRating } from '../components/Stars'
import { formatPrice, gameName } from '../format'
import styles from './SellerDashboard.module.css'

// Prices are typed in euros and sent as cents, like everywhere in the API.
const toCents = (euros: string) => Math.round(Number(euros.replace(',', '.')) * 100)
const toEuros = (cents: number) => (cents / 100).toFixed(2)

/** Inline price edit: the Save button appears only when the value changed. */
function PriceCell({ offer, onSaved }: { offer: SellerOffer; onSaved: () => void }) {
  const [value, setValue] = useState(toEuros(offer.price_cents))
  const [error, setError] = useState<string | null>(null)
  const [saving, setSaving] = useState(false)
  const changed = toCents(value) !== offer.price_cents

  async function save(event: FormEvent) {
    event.preventDefault()
    setSaving(true)
    setError(null)
    try {
      await api(`/seller/offers/${offer.id}`, { method: 'PATCH', body: JSON.stringify({ price_cents: toCents(value) }) })
      onSaved()
    } catch (e) {
      setError(fieldErrors(e).price_cents ?? fieldErrors(e).form)
    } finally {
      setSaving(false)
    }
  }

  return (
    <form className={styles.priceForm} onSubmit={save}>
      <label className={styles.euro}>
        <span aria-hidden="true">€</span>
        <input
          aria-label={`Price for ${offer.product.title}`}
          inputMode="decimal"
          value={value}
          onChange={(e) => setValue(e.target.value)}
        />
      </label>
      {changed && (
        <Button type="submit" variant="secondary" disabled={saving}>
          {saving ? 'Saving…' : 'Save'}
        </Button>
      )}
      {error && <span className={styles.fieldError}>{error}</span>}
    </form>
  )
}

/** "Add keys" popup: paste one key per line, then show what went in and what was rejected. */
function AddKeys({ offer, onAdded }: { offer: SellerOffer; onAdded: () => void }) {
  const [open, setOpen] = useState(false)
  const [text, setText] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)
  const [result, setResult] = useState<KeyUploadResult | null>(null)

  function close() {
    setOpen(false)
    setText('')
    setError(null)
    setResult(null)
  }

  async function upload() {
    setBusy(true)
    setError(null)
    try {
      const res = await api<{ data: KeyUploadResult }>(`/seller/offers/${offer.id}/keys`, {
        method: 'POST',
        body: JSON.stringify({ keys: text }),
      })
      setResult(res.data)
      setText('')
      onAdded()
    } catch (e) {
      setError(fieldErrors(e).keys ?? fieldErrors(e).form)
    } finally {
      setBusy(false)
    }
  }

  const lines = text.split('\n').filter((l) => l.trim() !== '').length

  return (
    <>
      <Button variant="secondary" onClick={() => setOpen(true)}>
        Add keys
      </Button>
      <Modal open={open} onClose={close}>
        <h2>Add keys</h2>
        <p className={styles.muted}>
          {gameName(offer.product.title, offer.product.platform)} · {offer.product.platform} · {offer.product.region}
        </p>
        {result && (
          <div className={result.rejected.length ? styles.warn : styles.ok} role="status">
            Added {result.added} {result.added === 1 ? 'key' : 'keys'}.
            {result.rejected.length > 0 && (
              <>
                {' '}
                {result.rejected.length} rejected:
                <ul className={styles.rejected}>
                  {result.rejected.map((r) => (
                    <li key={r.code + r.reason}>
                      <code>{r.code}</code> {r.reason === 'duplicate' ? 'already exists' : 'is not a valid key'}
                    </li>
                  ))}
                </ul>
              </>
            )}
          </div>
        )}
        <label className={styles.textareaLabel}>
          Keys, one per line
          <textarea
            value={text}
            onChange={(e) => setText(e.target.value)}
            rows={8}
            placeholder={'AAAAA-BBBBB-CCCCC\nDDDDD-EEEEE-FFFFF'}
            spellCheck={false}
          />
        </label>
        {error && <p className={styles.fieldError}>{error}</p>}
        <div className={styles.modalActions}>
          <Button variant="secondary" onClick={close}>
            {result ? 'Done' : 'Cancel'}
          </Button>
          <Button disabled={busy || lines === 0} onClick={upload}>
            {busy ? 'Adding…' : `Add ${lines || ''} ${lines === 1 ? 'key' : 'keys'}`}
          </Button>
        </div>
      </Modal>
    </>
  )
}

/** Search existing products (sellers can't create products) and put one up for sale at a price. */
function NewOffer({ onCreated }: { onCreated: () => void }) {
  const [q, setQ] = useState('')
  const [term, setTerm] = useState('')
  const [chosen, setChosen] = useState<PickerProduct | null>(null)
  const [price, setPrice] = useState('')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  // Debounce: search 250 ms after the last keystroke, not on every one.
  useEffect(() => {
    const timer = setTimeout(() => setTerm(q.trim()), 250)
    return () => clearTimeout(timer)
  }, [q])
  const results = useFetch<{ data: PickerProduct[] }>(term.length >= 2 ? `/seller/products?q=${encodeURIComponent(term)}` : null)

  async function create(event: FormEvent) {
    event.preventDefault()
    if (!chosen) return
    setBusy(true)
    setErrors({})
    try {
      await api('/seller/offers', { method: 'POST', body: JSON.stringify({ product_id: chosen.id, price_cents: toCents(price) }) })
      setChosen(null)
      setPrice('')
      setQ('')
      onCreated()
    } catch (e) {
      setErrors(fieldErrors(e))
    } finally {
      setBusy(false)
    }
  }

  if (chosen) {
    return (
      <form className={styles.newOffer} onSubmit={create}>
        <div>
          <strong>{gameName(chosen.title, chosen.platform)}</strong>
          <span className={styles.muted}>
            {' '}
            · {chosen.platform} · {chosen.region} · list price {formatPrice(chosen.msrp_cents)}
          </span>
        </div>
        <div className={styles.row}>
          <label className={styles.euro}>
            <span aria-hidden="true">€</span>
            <input
              aria-label="Your price in euros"
              inputMode="decimal"
              value={price}
              onChange={(e) => setPrice(e.target.value)}
              placeholder="0.00"
              required
              autoFocus
            />
          </label>
          <Button variant="secondary" onClick={() => setChosen(null)}>
            Back
          </Button>
          <Button type="submit" disabled={busy || !price}>
            {busy ? 'Creating…' : 'Create offer'}
          </Button>
        </div>
        {(errors.price_cents || errors.product_id || errors.form) && (
          <p className={styles.fieldError}>{errors.price_cents ?? errors.product_id ?? errors.form}</p>
        )}
        <p className={styles.muted}>The offer starts with no stock. Add keys to it from the table below.</p>
      </form>
    )
  }

  const list = term.length >= 2 ? results.data?.data : undefined
  return (
    <div className={styles.newOffer}>
      <input
        className={styles.search}
        type="search"
        aria-label="Search a product to sell"
        placeholder="Search a game to sell, e.g. elden ring"
        value={q}
        onChange={(e) => setQ(e.target.value)}
      />
      {results.error !== null && term.length >= 2 && <p className={styles.fieldError}>Could not search products.</p>}
      {list && list.length === 0 && <p className={styles.muted}>No products match “{term}”.</p>}
      {list && list.length > 0 && (
        <ul className={styles.picker}>
          {list.map((p) => (
            <li key={p.id}>
              <span>
                {gameName(p.title, p.platform)}
                <span className={styles.muted}>
                  {' '}
                  · {p.platform} · {p.region}
                </span>
              </span>
              {p.my_offer_id ? (
                <span className={styles.muted}>Already offered</span>
              ) : (
                <Button variant="secondary" onClick={() => setChosen(p)}>
                  Sell this
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

export default function SellerDashboardPage() {
  const { user } = useAuth()
  // Bumping `version` changes the URL, so useFetch loads fresh numbers after every change.
  // (The API ignores the extra query parameter.) The old data stays on screen meanwhile.
  const [version, setVersion] = useState(0)
  const reload = () => setVersion((v) => v + 1)
  const { data, error } = useFetch<{ data: SellerOffer[]; totals: SellerTotals; reviews: SellerReviews }>(`/seller/dashboard?v=${version}`)

  if (error !== null && !data) return <p>Could not load your dashboard. Reload the page to try again.</p>
  if (!data) return <p>Loading…</p>

  const { totals, reviews } = data
  return (
    <div className={styles.page}>
      <h1>Seller dashboard</h1>

      <div className={styles.stats}>
        {(
          [
            ['Offers', String(totals.offers)],
            ['Keys in stock', String(totals.stock)],
            ['Keys sold', String(totals.sold)],
            ['Revenue', formatPrice(totals.revenue_cents)],
          ] as const
        ).map(([label, value]) => (
          <div key={label} className={styles.stat}>
            <span>{label}</span>
            <strong>{value}</strong>
          </div>
        ))}
      </div>

      <section className={styles.panel}>
        <h2>New offer</h2>
        <NewOffer onCreated={reload} />
      </section>

      <section className={styles.panel}>
        <h2>My offers</h2>
        {data.data.length === 0 ? (
          <p className={styles.muted}>No offers yet. Search a game above to start selling.</p>
        ) : (
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>Product</th>
                  <th>Price</th>
                  <th className={styles.num}>Stock</th>
                  <th className={styles.num}>Sold</th>
                  <th className={styles.num}>Revenue</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                {data.data.map((offer) => (
                  <tr key={offer.id}>
                    <td>
                      <Link to={`/product/${offer.product.slug}`}>{gameName(offer.product.title, offer.product.platform)}</Link>
                      <span className={styles.sub}>
                        {offer.product.platform} · {offer.product.region}
                      </span>
                    </td>
                    <td>
                      {/* key: a fresh input when the saved price changes */}
                      <PriceCell key={offer.price_cents} offer={offer} onSaved={reload} />
                    </td>
                    <td className={`${styles.num} ${offer.stock === 0 ? styles.empty : ''}`}>{offer.stock}</td>
                    <td className={styles.num}>{offer.sold}</td>
                    <td className={styles.num}>{formatPrice(offer.revenue_cents)}</td>
                    <td className={styles.actions}>
                      <AddKeys offer={offer} onAdded={reload} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <section className={styles.panel}>
        <h2>Reviews</h2>
        <p className={styles.reviewSummary}>
          <SellerRating rating={reviews.rating} reviews={reviews.count} />
          {reviews.count > 0 && (
            <>
              {' '}
              · <Link to={`/sellers/${user?.seller_id}`}>see your public page</Link>
            </>
          )}
        </p>
        {reviews.latest.length === 0 ? (
          <p className={styles.muted}>No reviews yet. Buyers can review you after a paid order.</p>
        ) : (
          <ReviewList reviews={reviews.latest} />
        )}
      </section>
    </div>
  )
}
