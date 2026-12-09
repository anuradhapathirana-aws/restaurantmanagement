/*
 * App shell (spec §0.1; prototype .app): 78px rail + main, 6px gaps and padding with
 * safe-area insets. Sign-in hides the rail and the padding (.app.locked).
 */
import { useEffect } from 'react'
import { Outlet, useLocation, useNavigate } from 'react-router'
import { OnScreenKeyboard } from '@/components/pos/OnScreenKeyboard'
import { Toaster } from '@/components/pos/Toaster'
import { PaymentDialogs } from '@/features/billing/components/PaymentDialogs'
import { SessionWatch } from '@/features/auth/components/SessionWatch'
import { CashupDialogs } from '@/features/cashup/components/CashupDialogs'
import { KitchenBadge } from '@/features/kitchen/components/KitchenScreens'
import { ReservationDialogs } from '@/features/tables/components/ReservationDialogs'
import { TablesBadge } from '@/features/tables/components/TablesBadge'
import { usePick } from '@/features/tables/pick'
import { setNavigate } from './navigate'
import { Rail } from './Rail'

export function Shell() {
  const { pathname } = useLocation()
  const locked = pathname === '/login'
  const navigate = useNavigate()
  useEffect(() => {
    setNavigate((path) => void navigate(path))
    return () => setNavigate(null)
  }, [navigate])
  // Leaving the floor plan ends a table pick and the Merge / Move items modes (prototype fromHash).
  useEffect(() => {
    if (pathname !== '/tables') usePick.setState({ pick: null, mode: null, mergeSel: [], resSel: [] })
  }, [pathname])
  return (
    <>
      <div className={`app${locked ? ' locked' : ''}`} id="app">
        <nav className="rail" aria-label="Main">
          {locked ? null : <Rail />}
        </nav>
        <main>
          <Outlet />
        </main>
      </div>
      <SessionWatch />
      <KitchenBadge />
      <TablesBadge />
      {locked ? null : <PaymentDialogs />}
      {locked ? null : <ReservationDialogs />}
      {/* "Shift closed" shows over the sign-in screen (spec §11). */}
      <CashupDialogs />
      <OnScreenKeyboard />
      <Toaster />
    </>
  )
}
