/*
 * Placeholders for the screens each later feature builds (feature map, prototype-spec.md).
 * Each one is replaced by its feature's real screen.
 */
import { useNavigate } from 'react-router'
import { signIn, useSession, type Role, type SessionUser } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { homeView } from './nav'

export function Placeholder({ title, feature }: { title: string; feature: string }) {
  return (
    <section className="pane empty" style={{ flex: 1, justifyContent: 'center' }} data-placeholder={feature}>
      <h1>{title}</h1>
      <p>This screen is built in {feature}.</p>
    </section>
  )
}

/* [development only] Sign in as each role of spec §0.7 until PIN sign-in (F1) exists. Not in production builds. */
const DEV_USERS: Array<Pick<SessionUser, 'name' | 'short' | 'role' | 'permissions'>> = [
  { name: 'Nimali Perera', short: 'Nimali', role: 'cashier', permissions: ['pos.use', 'cashup.close'] },
  { name: 'Kasun Jayawardena', short: 'Kasun', role: 'waiter', permissions: ['pos.use'] },
  {
    name: 'Sachini Gunawardena',
    short: 'Sachini',
    role: 'reception',
    permissions: ['rooms.book', 'rooms.checkin', 'cashup.close'],
  },
  {
    name: 'Ruwan Silva',
    short: 'Ruwan',
    role: 'manager',
    permissions: ['pos.use', 'cashup.close', 'rooms.book', 'rooms.checkin'],
  },
]

function DevSignIn() {
  const navigate = useNavigate()
  const next = useSession((s) => s.next)
  const config = useTerminal((s) => s.config)

  const choose = (u: (typeof DEV_USERS)[number]) => {
    const user: SessionUser = { ...u, id: `dev-${u.role}` }
    signIn(user)
    void navigate(next ?? `/${homeView(user, config)}`)
  }

  return (
    <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap', justifyContent: 'center' }}>
      {DEV_USERS.map((u) => (
        <button key={u.role} type="button" className="btn" onClick={() => choose(u)}>
          {u.short} ({u.role as Role})
        </button>
      ))}
    </div>
  )
}

export function LoginPlaceholder() {
  return (
    <section className="empty" style={{ flex: 1, justifyContent: 'center' }} data-placeholder="F1">
      <h1>Sign-in</h1>
      <p>Staff tiles, PIN and shift open are built in F1.</p>
      {import.meta.env.DEV ? <DevSignIn /> : null}
    </section>
  )
}

/*
 * The terminal can't show screens: not paired yet, or no cached config and no server.
 * The real "Connect this terminal" screen is prototype first (designed before F1).
 */
export function NotConnected({ reason }: { reason: 'unpaired' | 'unreachable' }) {
  return (
    <div className="app locked">
      <main>
        <section className="empty" style={{ flex: 1, justifyContent: 'center' }}>
          <h1>
            {reason === 'unpaired'
              ? 'This terminal is not connected. Pair it again in Admin → Terminals.'
              : "Can't reach the hotel server."}
          </h1>
          {import.meta.env.DEV ? (
            <p>
              Development: run <code>php artisan pos:terminal:token POS-01</code>, then in the console{' '}
              <code>posDev.connect('&lt;token&gt;')</code>.
            </p>
          ) : null}
        </section>
      </main>
    </div>
  )
}
