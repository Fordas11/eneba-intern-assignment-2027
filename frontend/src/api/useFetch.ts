import { useEffect, useState } from 'react'
import { api } from './client'

type Result<T> = { path: string; data: T | null; error: unknown }

/**
 * Loads `path` from the API whenever it changes (null = load nothing). Keeps the previous data while the next
 * request is in flight (so lists don't flash empty) and cancels outdated requests.
 * "Loading" is derived: the stored result belongs to a different path than the current one.
 */
export function useFetch<T>(path: string | null) {
  const [result, setResult] = useState<Result<T> | null>(null)

  useEffect(() => {
    if (path === null) return // nothing to load (e.g. a search box with too few letters)
    const controller = new AbortController()
    api<T>(path, { signal: controller.signal })
      .then((data) => setResult({ path, data, error: null }))
      .catch((error) => {
        if (!controller.signal.aborted) setResult({ path, data: null, error })
      })
    return () => controller.abort()
  }, [path])

  if (path === null) return { data: null, error: null, loading: false }
  const current = result?.path === path
  return {
    data: result?.data ?? null,
    error: current ? result.error : null,
    loading: !current,
  }
}
