import { useEffect, useState, useSyncExternalStore } from 'react'
import { Link, NavLink, Outlet } from 'react-router'
import { api, isWaking, subscribeWaking } from '../api/client'
import { useAuth } from '../auth/context'
import { useCart } from '../cart/context'
import SearchBox from './SearchBox'
import styles from './Layout.module.css'
import Button from './Button'

export default function Layout() {
  const [slow, setSlow] = useState(false)
  // True while any request is being retried because the server is still starting.
  const retrying = useSyncExternalStore(subscribeWaking, isWaking)
  const waking = slow || retrying
  const { user, logout } = useAuth()
  const { count } = useCart()

  // Render's free tier sleeps when idle and the first request can take ~50s.
  // Ping /health on load; if it hasn't answered after 4s, tell the visitor why the page is slow. Requests
  // that fail while it starts are retried (api/client.ts), and that also turns the message on.
  useEffect(() => {
    const timer = setTimeout(() => setSlow(true), 4000)
    api('/health')
      .catch(() => {})
      .finally(() => {
        clearTimeout(timer)
        setSlow(false)
      })
    return () => clearTimeout(timer)
  }, [])

  return (
    <div className={styles.app}>
      <header className={styles.header}>
        <div className={styles.inner}>
          <Link to="/" className={styles.logo}>
            KeyBazaar
          </Link>
          <SearchBox />
          <nav className={styles.nav}>
            <NavLink to="/store">Store</NavLink>
            {user && <NavLink to="/orders">My orders</NavLink>}
            {user?.role === 'seller' && <NavLink to="/seller">Seller dashboard</NavLink>}
          </nav>
          <div className={styles.account}>
            <NavLink to="/cart" className={styles.cart}>
              Cart{count > 0 && <span className={styles.badge}>{count}</span>}
            </NavLink>
            {user ? (
              <>
                <span className={styles.user}>{user.name}</span>
                <button className={styles.link} onClick={logout}>
                  Sign out
                </button>
              </>
            ) : (
              <>
                <Link to="/login">Sign in</Link>
                <Button to="/register">Register</Button>
              </>
            )}
          </div>
        </div>
      </header>
      {waking && <div className={styles.waking}>Waking up the server… the first load can take up to a minute.</div>}
      <main className={styles.main}>
        <Outlet />
      </main>
      <footer className={styles.footer}>
        KeyBazaar is a demo project, not affiliated with Eneba. No real payments, keys are fake.
      </footer>
    </div>
  )
}
