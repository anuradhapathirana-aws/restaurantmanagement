/*
 * The sign-in screen's left column (prototype loginView .login-side): emblem, business
 * name, terminal label and the status list.
 *
 * Status lines (decision D9): the server line, the open orders / tables line and the
 * shift line. "Kitchen and bar printers ready" comes with printer health (F5). The
 * internet line needs the cloud node: without Sync there is no cloud copy to report on.
 * F13 adds the Carry on wording while the server is unreachable.
 */
import { isModuleOn } from '@/lib/modules'
import { useTerminal } from '@/stores/terminal'
import { formatClock } from '@/app/clockFormat'
import type { StaffList } from '../types'

export function LoginSide({ list }: { list: StaffList | null | undefined }) {
  const config = useTerminal((s) => s.config)
  const server = useTerminal((s) => s.server)
  const timeFormat = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')

  const name = config?.branding.name ?? ''
  const emblem = config?.branding.emblem_url
  const shift = list?.terminal_shift ?? null
  const tables = isModuleOn(config, 'tables')

  return (
    <div className="login-side">
      <div className="login-brand">
        {emblem ? <img className="brand-emblem" src={emblem} width={56} height={56} alt={name} /> : null}
        <div>
          <strong>{name}</strong>
          <span>{config ? `${config.terminal.code}, ${config.terminal.name}` : ''}</span>
        </div>
      </div>
      <div className="login-spacer" />
      <ul className="login-status">
        {!server ? (
          <li>
            <i className="bad" />
            Can&apos;t reach the hotel server. Sign-in needs it to check PINs.
          </li>
        ) : isModuleOn(config, 'sync') ? (
          <li>
            <i />
            Online and synced to the cloud copy
          </li>
        ) : null}
        <li>
          <i />
          {list?.open_orders ?? 0} open orders{tables ? `, ${list?.tables_in_use ?? 0} tables in use` : ''}
        </li>
        <li>
          <i className={shift ? '' : 'warn'} />
          {shift
            ? `Shift open since ${formatClock(new Date(shift.opened_at), timeFormat)} (${shift.opened_by})`
            : 'No shift open on this terminal'}
        </li>
      </ul>
    </div>
  )
}
