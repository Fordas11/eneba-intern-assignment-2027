import { Link } from 'react-router'

// Placeholder: the homepage blocks (banners, bestsellers, deals) come from the backend in a later step.
export default function HomePage() {
  return (
    <div>
      <h1>KeyBazaar</h1>
      <p>Game keys from several sellers. Compare offers and buy at the best price.</p>
      <Link to="/store">Browse the store</Link>
    </div>
  )
}
