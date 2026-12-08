import { useEffect, useState } from 'react'
import { Link, NavLink, Outlet } from 'react-router'
import { api } from '../api/client'
import SearchBox from './SearchBox'
import styles from './Layout.module.css'

export default function Layout() {
  const [waking, setWaking] = useState(false)

  // Render's free tier sleeps when idle and the first request can take ~50s.
  // Ping /health on load; if it hasn't answered after 4s, tell the visitor why the page is slow.
  useEffect(() => {
    const timer = setTimeout(() => setWaking(true), 4000)
    api('/health')
      .catch(() => {})
      .finally(() => {
        clearTimeout(timer)
        setWaking(false)
      })
    return () => clearTimeout(timer)
  }, [])

  return (
    <>
      <header className={styles.header}>
        <div className={styles.inner}>
          <Link to="/" className={styles.logo}>
            KeyBazaar
          </Link>
          <SearchBox />
          <nav className={styles.nav}>
            <NavLink to="/store">Store</NavLink>
          </nav>
        </div>
      </header>
      {waking && <div className={styles.waking}>Waking up the server… the first load can take up to a minute.</div>}
      <main className={styles.main}>
        <Outlet />
      </main>
      <footer className={styles.footer}>
        KeyBazaar is a demo project, not affiliated with Eneba. No real payments, keys are fake.
      </footer>
    </>
  )
}
