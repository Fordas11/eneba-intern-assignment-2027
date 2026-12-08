import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react'
import { api, getToken, setToken, setUnauthorizedHandler } from '../api/client'
import { AuthContext, type AuthState, type User } from './context'

type AuthResponse = { data: { user: User; token: string } }

export function AuthProvider({ children }: { children: ReactNode }) {
  const [user, setUser] = useState<User | null>(null)
  const [loading, setLoading] = useState(() => getToken() !== null)

  useEffect(() => {
    setUnauthorizedHandler(() => setUser(null))
    if (getToken() === null) return
    // A token in localStorage may be expired or revoked, so ask the server who it belongs to.
    api<{ data: User }>('/me')
      .then((res) => setUser(res.data))
      .catch(() => {}) // a 401 already cleared the token and user via the handler
      .finally(() => setLoading(false))
    return () => setUnauthorizedHandler(null)
  }, [])

  const accept = useCallback((res: AuthResponse) => {
    setToken(res.data.token)
    setUser(res.data.user)
  }, [])

  const value = useMemo<AuthState>(
    () => ({
      user,
      loading,
      login: async (email, password) =>
        accept(await api<AuthResponse>('/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) })),
      register: async (name, email, password) =>
        accept(
          await api<AuthResponse>('/auth/register', { method: 'POST', body: JSON.stringify({ name, email, password }) }),
        ),
      logout: async () => {
        // Always sign out locally, even if the server call fails (offline, token already expired).
        await api('/auth/logout', { method: 'POST' }).catch(() => {})
        setToken(null)
        setUser(null)
      },
    }),
    [user, loading, accept],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}
