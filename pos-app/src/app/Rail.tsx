/*
 * The left rail (spec §0.4; prototype renderRail). Same DOM and classes as the prototype:
 * brand, nav (hidden, not greyed), spacer, connection, Keys on/off, user (lock), clock.
 * The Setup button is [demo only] and is not built.
 */
import { NavLink, useLocation, useNavigate } from 'react-router'
import { Icon } from '@/components/pos/icons'
import { lock, useSession, type SessionUser } from '@/stores/session'
import { useRailBadges } from '@/stores/rail'
import { setOsk, useTerminal } from '@/stores/terminal'
import { toast } from '@/stores/toast'
import { Clock } from './Clock'
import { visibleNav } from './nav'

const initials = (name: string): string =>
  name
    .split(' ')
    .map((part) => part[0] ?? '')
    .join('')
    .slice(0, 2)

/* Prototype .avatar: a staff photo when the admin uploaded one, otherwise initials. */
function Avatar({ user }: { user: SessionUser }) {
  if (user.photoUrl) {
    return (
      <span className="avatar pic">
        <img src={user.photoUrl} alt="" loading="lazy" />
      </span>
    )
  }
  return <span className="avatar">{initials(user.name)}</span>
}

export function Rail() {
  const user = useSession((s) => s.user)
  const config = useTerminal((s) => s.config)
  const server = useTerminal((s) => s.server)
  const osk = useTerminal((s) => s.osk)
  const badges = useRailBadges()
  const navigate = useNavigate()
  const { pathname } = useLocation()

  if (!user) return null

  const badgeFor = (view: string): number =>
    view === 'kitchen' ? badges.kitchen : view === 'tables' ? badges.tables : 0
  const brandName = config?.branding.name ?? ''
  const emblem = config?.branding.emblem_url

  const toggleKeys = () => {
    void setOsk(!osk)
    toast(
      !osk
        ? 'On-screen keyboard on. It opens when you tap a text field.'
        : 'On-screen keyboard off. Use a physical keyboard.',
    )
  }

  const lockTerminal = () => {
    lock(pathname)
    void navigate('/login')
  }

  return (
    <>
      <div className="rail-brand">
        {emblem ? <img className="brand-emblem" src={emblem} width={48} height={48} alt={brandName} /> : null}
      </div>
      <div className="rnav">
        {visibleNav(user, config).map((item) => {
          const count = badgeFor(item.view)
          return (
            <NavLink key={item.view} to={`/${item.view}`} className="rbtn">
              <Icon name={item.icon} />
              <span>{item.label}</span>
              {count > 0 ? <span className="badge">{count}</span> : null}
            </NavLink>
          )
        })}
      </div>
      <div className="rail-spacer" />
      {/* Tapping it opens Terminal status (F13). Offline (internet down) also comes with F13. */}
      <button
        type="button"
        className={`rbtn sm${server ? '' : ' off'}`}
        title="Connection and terminal status: menu version, reload"
      >
        <span className="netdot" />
        <span>{server ? 'Online' : 'No server'}</span>
        {badges.waiting > 0 ? <span className="badge">{badges.waiting}</span> : null}
      </button>
      <button
        type="button"
        className="rbtn sm"
        aria-pressed={osk}
        title="Show an on-screen keyboard when a text field is tapped"
        onClick={toggleKeys}
      >
        <Icon name="kbd" />
        <span>Keys {osk ? 'on' : 'off'}</span>
      </button>
      <button type="button" className="rbtn" title="Lock the terminal and switch user" onClick={lockTerminal}>
        <Avatar user={user} />
        <span>{user.short}</span>
      </button>
      <Clock />
    </>
  )
}
