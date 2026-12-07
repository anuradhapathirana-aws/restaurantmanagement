/*
 * Keeps the screen and the staff session in step (F1):
 * - The server ended the session (switched off in Admin → Staff, 16 hours): the session
 *   store clears the user, and this goes back to sign-in, remembering the screen.
 * - security.auto_lock_idle_minutes (0 = off): no touch or key for that long locks the
 *   terminal, like the rail avatar's Lock.
 */
import { useEffect } from 'react'
import { useLocation, useNavigate } from 'react-router'
import { lock, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'

/* Screens that work without anyone signed in. */
const OPEN_PATHS = ['/login', '/__gallery', '/kds']

export function SessionWatch() {
  const signedIn = useSession((s) => s.user !== null)
  const idleMinutes = useTerminal((s) => s.settings?.int('security.auto_lock_idle_minutes') ?? 0)
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const open = OPEN_PATHS.some((p) => pathname.startsWith(p))

  useEffect(() => {
    if (!signedIn && !open) void navigate('/login')
  }, [signedIn, open, navigate])

  useEffect(() => {
    if (!signedIn || idleMinutes <= 0) return
    let timer = 0
    const restart = () => {
      clearTimeout(timer)
      timer = window.setTimeout(() => {
        lock(location.pathname)
        void navigate('/login')
      }, idleMinutes * 60_000)
    }
    restart()
    const events = ['pointerdown', 'keydown'] as const
    events.forEach((e) => document.addEventListener(e, restart, { passive: true }))
    return () => {
      clearTimeout(timer)
      events.forEach((e) => document.removeEventListener(e, restart))
    }
  }, [signedIn, idleMinutes, navigate])

  return null
}
