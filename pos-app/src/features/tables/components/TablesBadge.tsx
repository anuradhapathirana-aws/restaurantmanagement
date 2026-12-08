/* The rail's Tables badge: tables with an order on them (prototype renderRail). */
import { useEffect } from 'react'
import { isModuleOn } from '@/lib/modules'
import { useRailBadges } from '@/stores/rail'
import { can, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { useFloor } from '../api'
import { occupiedCount } from '../floor'

export function TablesBadge() {
  const user = useSession((s) => s.user)
  const config = useTerminal((s) => s.config)
  const on = !!user && !!config && isModuleOn(config, 'tables') && can(user, 'pos.use')
  const floor = useFloor(on)
  const count = on ? occupiedCount(floor.data) : 0
  useEffect(() => {
    useRailBadges.setState({ tables: count })
  }, [count])
  return null
}
