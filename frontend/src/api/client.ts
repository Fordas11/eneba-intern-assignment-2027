// Single place for all HTTP calls to the Laravel API.
const BASE_URL = (import.meta.env.VITE_API_URL ?? 'http://localhost:8000').replace(/\/$/, '')

export class ApiError extends Error {
  status: number
  body: unknown
  constructor(status: number, body: unknown) {
    super(`API ${status}`)
    this.status = status
    this.body = body
  }
}

export const getToken = () => localStorage.getItem('token')
export const setToken = (token: string | null) =>
  token ? localStorage.setItem('token', token) : localStorage.removeItem('token')

// AuthProvider registers this so any 401 on a signed-in request logs the user out everywhere.
let onUnauthorized: (() => void) | null = null
export function setUnauthorizedHandler(handler: (() => void) | null) {
  onUnauthorized = handler
}

/** Turns a Laravel 422 body ({errors: {field: [msg]}}) into {field: msg}; other errors go under `form`. */
export function fieldErrors(error: unknown): Record<string, string> {
  if (error instanceof ApiError) {
    const body = error.body as { errors?: Record<string, string[]>; message?: string } | null
    if (body?.errors) return Object.fromEntries(Object.entries(body.errors).map(([k, v]) => [k, v[0]]))
    if (error.status === 429) return { form: 'Too many attempts. Please wait a minute and try again.' }
    // 403/409 carry a sentence written for people ("You already reviewed this purchase.").
    if ((error.status === 403 || error.status === 409) && body?.message) return { form: body.message }
  }
  return { form: 'Something went wrong. Please try again.' }
}

// --- Cold start -------------------------------------------------------------------------------
// Render's free tier sleeps when idle. While it wakes, requests either hang or get a 502/503/504 from
// Render's proxy (which carries no CORS headers, so the browser reports it as a network error).
// GET requests are therefore retried for up to a minute and a half instead of failing straight away.
// Only GETs: repeating a POST that might have reached the server could create something twice.
const RETRY_WINDOW_MS = 90_000
let retrying = 0
const wakingListeners = new Set<() => void>()
const setRetrying = (change: number) => {
  retrying += change
  wakingListeners.forEach((listener) => listener())
}
/** For useSyncExternalStore: true while any request is waiting for the server to wake up. */
export const subscribeWaking = (listener: () => void) => {
  wakingListeners.add(listener)
  return () => void wakingListeners.delete(listener)
}
export const isWaking = () => retrying > 0

function sleep(ms: number, signal?: AbortSignal | null) {
  return new Promise<void>((resolve, reject) => {
    const timer = setTimeout(resolve, ms)
    signal?.addEventListener('abort', () => {
      clearTimeout(timer)
      reject(signal.reason)
    })
  })
}

async function fetchWithRetry(url: string, init: RequestInit): Promise<Response> {
  const canRetry = (init.method ?? 'GET').toUpperCase() === 'GET'
  const started = Date.now()
  let delay = 1000
  let counted = false
  try {
    for (;;) {
      const outOfTime = Date.now() - started > RETRY_WINDOW_MS
      try {
        const res = await fetch(url, init)
        if (!canRetry || outOfTime || ![502, 503, 504].includes(res.status)) return res
      } catch (error) {
        if (!canRetry || outOfTime || init.signal?.aborted) throw error
      }
      if (!counted) {
        counted = true
        setRetrying(1)
      }
      await sleep(delay, init.signal)
      delay = Math.min(delay * 1.5, 5000)
    }
  } finally {
    if (counted) setRetrying(-1)
  }
}

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const token = getToken()
  const res = await fetchWithRetry(`${BASE_URL}/api${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...init.headers,
    },
  })
  const body = res.status === 204 ? null : await res.json().catch(() => null)
  if (res.status === 401 && token) {
    setToken(null) // the token was rejected (expired or revoked)
    onUnauthorized?.()
  }
  if (!res.ok) throw new ApiError(res.status, body)
  return body as T
}
