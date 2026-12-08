import { Navigate, Outlet, useLocation } from 'react-router'
import { useAuth } from './context'

/**
 * Route guard: wraps routes that need a signed-in user. Anonymous visitors are sent to /login,
 * and we pass the page they wanted in `state.from` so the login page can send them back.
 */
export default function RequireAuth() {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <p>Loading…</p> // still verifying the stored token
  if (!user) {
    const from = location.pathname + location.search + location.hash
    return <Navigate to="/login" state={{ from }} replace />
  }
  return <Outlet />
}
