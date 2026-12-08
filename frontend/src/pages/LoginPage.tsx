import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation } from 'react-router'
import { fieldErrors } from '../api/client'
import { useAuth } from '../auth/context'
import styles from './AuthForm.module.css'
import Button from '../components/Button'

export default function LoginPage() {
  const { user, login } = useAuth()
  const location = useLocation()
  const from = (location.state as { from?: string } | null)?.from
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [pending, setPending] = useState(false)

  // Once signed in (or if already signed in), go back to where the guard sent us from.
  if (user) return <Navigate to={from ?? '/'} replace />

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setPending(true)
    setErrors({})
    try {
      await login(String(form.get('email')), String(form.get('password')))
    } catch (error) {
      setErrors(fieldErrors(error))
      setPending(false)
    }
  }

  return (
    <div className={styles.card}>
      <h1>Sign in</h1>
      {from && <p className={styles.notice}>Please sign in to continue.</p>}
      <form className={styles.form} onSubmit={onSubmit}>
        {errors.form && <div className={styles.formError}>{errors.form}</div>}
        <label className={`${styles.field} ${errors.email ? styles.invalid : ''}`}>
          Email
          <input name="email" type="email" autoComplete="email" required autoFocus />
          {errors.email && <span className={styles.error}>{errors.email}</span>}
        </label>
        <label className={styles.field}>
          Password
          <input name="password" type="password" autoComplete="current-password" required />
        </label>
        <Button type="submit" disabled={pending}>
          {pending ? 'Signing in…' : 'Sign in'}
        </Button>
      </form>
      <p className={styles.switch}>
        No account yet?{' '}
        <Link to="/register" state={location.state}>
          Create one
        </Link>
      </p>
    </div>
  )
}
