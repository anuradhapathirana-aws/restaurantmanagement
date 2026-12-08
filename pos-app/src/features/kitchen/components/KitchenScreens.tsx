/*
 * Where the display shows: the rail's Kitchen on a POS (inside the shell), and the KDS device's
 * /kds?station=… with no rail and no sign-in (F5 D3). Plus the rail's Kitchen badge.
 */
import { useEffect } from 'react'
import { Toaster } from '@/components/pos/Toaster'
import { isModuleOn } from '@/lib/modules'
import { useRailBadges } from '@/stores/rail'
import { can, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { useKdsBoard } from '../api'
import { KitchenDisplay } from './KitchenDisplay'

/** The KDS device's whole screen. */
export function KdsScreen() {
  return (
    <>
      <div className="app locked" id="app">
        <main>
          <KitchenDisplay />
        </main>
      </div>
      <Toaster />
    </>
  )
}

/** Rail → Kitchen: tickets not served yet, at every station (prototype renderRail). */
export function KitchenBadge() {
  const user = useSession((s) => s.user)
  const config = useTerminal((s) => s.config)
  const on = !!user && !!config && isModuleOn(config, 'kds') && can(user, 'pos.use')
  const board = useKdsBoard(on)
  const count = on ? (board.data?.tickets.length ?? 0) : 0
  useEffect(() => {
    useRailBadges.setState({ kitchen: count })
  }, [count])
  return null
}
