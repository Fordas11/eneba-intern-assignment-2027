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
  const [accountType, setAccountType] = useState<'buyer' | 'seller'>('buyer')

  // A new seller lands on their dashboard; anyone sent here from a guarded page goes back there.
  if (user) return <Navigate to={from ?? (user.role === 'seller' ? '/seller' : '/')} replace />

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    setPending(true)
    setErrors({})
    try {
      await register({
        name: String(form.get('name')),
        email: String(form.get('email')),
        password: String(form.get('password')),
        account_type: accountType,
        ...(accountType === 'seller' ? { store_name: String(form.get('store_name')) } : {}),
      })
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
        <fieldset className={styles.choice}>
          <legend>I want to</legend>
          {(
            [
              ['buyer', 'Buy keys'],
              ['seller', 'Sell keys'],
            ] as const
          ).map(([value, label]) => (
            <label key={value} className={accountType === value ? styles.chosen : undefined}>
              <input
                type="radio"
                name="account_type"
                value={value}
                checked={accountType === value}
                onChange={() => setAccountType(value)}
              />
              {label}
            </label>
          ))}
        </fieldset>
        {field('name', 'Name', 'text', 'name')}
        {accountType === 'seller' &&
          field('store_name', 'Store name', 'text', 'organization', 'Shown to buyers next to your offers')}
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
