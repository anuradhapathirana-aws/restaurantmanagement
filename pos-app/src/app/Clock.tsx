/* Rail clock (spec §0.4): HH:MM, refreshed every 15 s (prototype hhmm + setInterval). */
import { useEffect, useState } from 'react'
import { useTerminal } from '@/stores/terminal'
import { CLOCK_MS, formatClock } from './clockFormat'

export function Clock() {
  const format = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')
  const [now, setNow] = useState(() => new Date())

  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), CLOCK_MS)
    return () => clearInterval(id)
  }, [])

  return <div className="rail-clock">{formatClock(now, format)}</div>
}
