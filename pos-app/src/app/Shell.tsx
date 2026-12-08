/*
 * App shell (spec §0.1; prototype .app): 78px rail + main, 6px gaps and padding with
 * safe-area insets. Sign-in hides the rail and the padding (.app.locked).
 */
import { Outlet, useLocation } from 'react-router'
import { OnScreenKeyboard } from '@/components/pos/OnScreenKeyboard'
import { Toaster } from '@/components/pos/Toaster'
import { SessionWatch } from '@/features/auth/components/SessionWatch'
import { KitchenBadge } from '@/features/kitchen/components/KitchenScreens'
import { Rail } from './Rail'

export function Shell() {
  const locked = useLocation().pathname === '/login'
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
      <OnScreenKeyboard />
      <Toaster />
    </>
  )
}
