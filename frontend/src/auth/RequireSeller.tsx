import { Link, Outlet } from 'react-router'
import { useAuth } from './context'

/** Guard for seller pages. Sits inside RequireAuth, so there is always a user here. The API checks again (403). */
export default function RequireSeller() {
  const { user } = useAuth()

  if (user?.role !== 'seller') {
    return (
      <div>
        <h1>Seller accounts only</h1>
        <p>
          The seller dashboard is for seller accounts. <Link to="/store">Back to the store</Link>
        </p>
      </div>
    )
  }
  return <Outlet />
}
