import { useAuth } from '../auth/context'

// Placeholder behind the sign-in guard. The cart and the real checkout come in the next step.
export default function CheckoutPage() {
  const { user } = useAuth()
  return (
    <div>
      <h1>Checkout</h1>
      <p>Signed in as {user?.email}. The cart and payment arrive in the next step.</p>
    </div>
  )
}
