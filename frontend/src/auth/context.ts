import { createContext, useContext } from 'react'

export type User = { id: number; name: string; email: string }

export type AuthState = {
  user: User | null
  /** True while we check a stored token with the server on first load. */
  loading: boolean
  login: (email: string, password: string) => Promise<void>
  register: (name: string, email: string, password: string) => Promise<void>
  logout: () => Promise<void>
}

// Context lets any component call useAuth() without passing props down through every level.
export const AuthContext = createContext<AuthState | null>(null)

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth must be used inside <AuthProvider>')
  return ctx
}
