import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation } from 'react-router'
import { fieldErrors } from '../api/client'
import { useAuth } from '../auth/context'
import styles from './AuthForm.module.css'
import Button from '../components/Button'

export default function RegisterPage() {
  const { user, register } = useAuth()
  const location = useLocation()
  const from = (location.state as { from?: string } | null)?.from
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [pending, setPending] = useState(false)

  if (user) return <Navigate to={from ?? '/'} replace />

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setPending(true)
    setErrors({})
    try {
      await register(String(form.get('name')), String(form.get('email')), String(form.get('password')))
    } catch (error) {
      setErrors(fieldErrors(error))
      setPending(false)
    }
  }

  const field = (name: string, label: string, type: string, autoComplete: string, hint?: string) => (
    <label className={`${styles.field} ${errors[name] ? styles.invalid : ''}`}>
      {label}
      <input name={name} type={type} autoComplete={autoComplete} required />
      {hint && !errors[name] && <span className={styles.hint}>{hint}</span>}
      {errors[name] && <span className={styles.error}>{errors[name]}</span>}
    </label>
  )

  return (
    <div className={styles.card}>
      <h1>Create account</h1>
      {from && <p className={styles.notice}>Create an account to continue.</p>}
      <form className={styles.form} onSubmit={onSubmit}>
        {errors.form && <div className={styles.formError}>{errors.form}</div>}
        {field('name', 'Name', 'text', 'name')}
        {field('email', 'Email', 'email', 'email')}
        {field('password', 'Password', 'password', 'new-password', 'At least 8 characters')}
        <Button type="submit" disabled={pending}>
          {pending ? 'Creating account…' : 'Create account'}
        </Button>
      </form>
      <p className={styles.switch}>
        Already have an account?{' '}
        <Link to="/login" state={location.state}>
          Sign in
        </Link>
      </p>
    </div>
  )
}
