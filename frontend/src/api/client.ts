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
  }
  return { form: 'Something went wrong. Please try again.' }
}

export async function api<T>(path: string, init: RequestInit = {}): Promise<T> {
  const token = getToken()
  const res = await fetch(`${BASE_URL}/api${path}`, {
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
