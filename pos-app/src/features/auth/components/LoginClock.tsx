/* The glass card's clock: large HH:MM with the full date under it ("Monday 30 November 2026"). */
import { useEffect, useState } from 'react'
import { CLOCK_MS, formatClock } from '@/app/clockFormat'
import { useTerminal } from '@/stores/terminal'

export function LoginClock() {
  const format = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')
  const [now, setNow] = useState(() => new Date())

  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), CLOCK_MS)
    return () => clearInterval(id)
  }, [])

  return (
    <div className="login-clock card-clock">
      <b id="clock">{formatClock(now, format)}</b>
      <span>
        {now.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}
      </span>
    </div>
  )
}
