/*
 * Routes (f00.md §3.4). Every screen's loader applies the prototype's fromHash rules:
 * not signed in → sign-in (remembering the screen); hidden for this role or edition →
 * the role's first screen, with the toast that explains why.
 */
import { createBrowserRouter, redirect } from 'react-router'
import { useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { toast } from '@/stores/toast'
import { homeView, resolveView, type View } from './nav'
import { SignInScreen } from '@/features/auth/components/SignInScreen'
import { OrderScreen } from '@/features/orders/components/OrderScreen'
import { KitchenDisplay } from '@/features/kitchen/components/KitchenDisplay'
import { KdsScreen } from '@/features/kitchen/components/KitchenScreens'
import { FloorPlan } from '@/features/tables/components/FloorPlan'
import { CashupScreen } from '@/features/cashup/components/CashupScreen'
import { Placeholder } from './screens'
import { Shell } from './Shell'

function guard(view: View) {
  return () => {
    const { user } = useSession.getState()
    const { config } = useTerminal.getState()
    if (!user) {
      useSession.setState({ next: `/${view}` })
      return redirect('/login')
    }
    const target = resolveView(view, user, config)
    if (target.toast) toast(target.toast)
    return target.view === view ? null : redirect(`/${target.view}`)
  }
}

function loginGuard() {
  const { user, next } = useSession.getState()
  if (!user) return null
  return redirect(next ?? `/${homeView(user, useTerminal.getState().config)}`)
}

const SCREENS: Array<{ view: View; title: string; feature: string }> = [
  { view: 'order', title: 'Order', feature: 'F2' },
  { view: 'tables', title: 'Tables', feature: 'F6' },
  { view: 'rooms', title: 'Rooms', feature: 'F12' },
  { view: 'kitchen', title: 'Kitchen', feature: 'F5' },
  { view: 'cashup', title: 'Cash-up', feature: 'F11' },
]

type PosRouter = ReturnType<typeof createBrowserRouter>
let router: PosRouter | null = null

/** One router for the app's life (a second one would answer every navigation again). */
export function posRouter(): PosRouter {
  router ??= createBrowserRouter([
    {
      element: <Shell />,
      /* Loaders are synchronous; nothing to show while they run. */
      HydrateFallback: () => null,
      children: [
        { path: '/login', loader: loginGuard, element: <SignInScreen /> },
        ...SCREENS.map((s) => ({
          path: `/${s.view}`,
          loader: guard(s.view),
          element:
            s.view === 'order' ? (
              <OrderScreen />
            ) : s.view === 'kitchen' ? (
              <KitchenDisplay />
            ) : s.view === 'tables' ? (
              <FloorPlan />
            ) : s.view === 'cashup' ? (
              <CashupScreen />
            ) : (
              <Placeholder title={s.title} feature={s.feature} />
            ),
        })),
        /* [development only] The shared components in their prototype states (f00.md §3.6). Not in production builds. */
        ...(import.meta.env.DEV
          ? [
              {
                path: '/__gallery',
                lazy: async () => {
                  const [{ Gallery }, { galleryLoader }] = await Promise.all([
                    import('./gallery/Gallery'),
                    import('./gallery/galleryLoader'),
                  ])
                  return { Component: Gallery, loader: galleryLoader }
                },
              },
            ]
          : []),
        { path: '*', loader: () => redirect('/order') },
      ],
    },
    /* A KDS device's kitchen or bar screen (/kds?station=kitchen|bar): no rail, no sign-in (F5 D3). */
    { path: '/kds', element: <KdsScreen /> },
  ])
  return router
}
