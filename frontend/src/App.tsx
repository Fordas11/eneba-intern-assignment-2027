import { useEffect, useState } from 'react'
import { api } from './api/client'

type Health = { status: string; db: string; pg_trgm: string | null }

// Skeleton page: proves Vercel -> Render -> Neon works end to end.
export default function App() {
  const [health, setHealth] = useState<Health | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    // Render's free tier sleeps when idle; the first request can take ~50s.
    api<Health>('/health').then(setHealth).catch((e) => setError(String(e)))
  }, [])

  return (
    <main style={{ padding: 'var(--space-5)' }}>
      <h1>KeyBazaar</h1>
      <p style={{ color: 'var(--color-text-muted)' }}>Demo project, not affiliated with Eneba. No real payments.</p>
      {error && <p style={{ color: 'var(--color-danger)' }}>API unreachable: {error}</p>}
      {!error && !health && <p>Waking up the server… (can take up to a minute)</p>}
      {health && (
        <p style={{ color: 'var(--color-success)' }}>
          API {health.status}, DB {health.db}, pg_trgm {health.pg_trgm ?? 'missing'}
        </p>
      )}
    </main>
  )
}
