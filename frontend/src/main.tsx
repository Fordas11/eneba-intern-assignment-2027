import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter, Route, Routes } from 'react-router'
import '@fontsource/metropolis/400.css'
import '@fontsource/metropolis/600.css'
import '@fontsource/metropolis/700.css'
import './index.css'
import { AuthProvider } from './auth/AuthContext'
import RequireAuth from './auth/RequireAuth'
import { CartProvider } from './cart/CartProvider'
import Layout from './components/Layout'
import CartPage from './pages/CartPage'
import CheckoutPage from './pages/CheckoutPage'
import HomePage from './pages/HomePage'
import LoginPage from './pages/LoginPage'
import NotFoundPage from './pages/NotFoundPage'
import OrderPage from './pages/OrderPage'
import OrdersPage from './pages/OrdersPage'
import PaymentPage from './pages/PaymentPage'
import ProductPage from './pages/ProductPage'
import RegisterPage from './pages/RegisterPage'
import StorePage from './pages/StorePage'
import RequireSeller from './auth/RequireSeller'
import SellerDashboardPage from './pages/SellerDashboardPage'
import SellerPage from './pages/SellerPage'

// React Router maps URLs to pages. Layout renders the header/footer and, via <Outlet />,
// whichever child route matched.
createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <BrowserRouter>
      <AuthProvider>
        <CartProvider>
          <Routes>
            <Route element={<Layout />}>
              <Route index element={<HomePage />} />
              <Route path="store" element={<StorePage />} />
              <Route path="product/:slug" element={<ProductPage />} />
              <Route path="cart" element={<CartPage />} />
              <Route path="login" element={<LoginPage />} />
              <Route path="register" element={<RegisterPage />} />
              {/* Everything inside RequireAuth redirects to /login when signed out. */}
              <Route element={<RequireAuth />}>
                <Route path="checkout" element={<CheckoutPage />} />
                <Route path="orders" element={<OrdersPage />} />
                <Route path="orders/:id" element={<OrderPage />} />
                <Route path="orders/:id/pay" element={<PaymentPage />} />
                <Route element={<RequireSeller />}>
                  <Route path="seller" element={<SellerDashboardPage />} />
                </Route>
              </Route>
              <Route path="sellers/:id" element={<SellerPage />} />
              <Route path="*" element={<NotFoundPage />} />
            </Route>
          </Routes>
        </CartProvider>
      </AuthProvider>
    </BrowserRouter>
  </StrictMode>,
)
