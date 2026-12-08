/*
 * Live updates through Reverb (architecture-plan §3.6). The terminal subscribes to its
 * outlet's private channel with its device token, and reloads its config when the
 * admin changes a setting (SettingsChanged) and its menu when the menu changes
 * (MenuChanged), both sent after the change commits.
 * Where to connect comes from the server (config.realtime), never from the build.
 */
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { apiUrl } from './api'
import { readDevice } from './device'
import type { TerminalConfig } from './settings'

export interface RealtimeHandlers {
  /** A newer settings version exists on the server. */
  onSettingsChanged: (version: number) => void
  /** The admin changed the menu (MenuChanged, F2). */
  onMenuChanged?: (version: number) => void
}

export type Disconnect = () => void

export function connectRealtime(config: TerminalConfig, handlers: RealtimeHandlers): Disconnect {
  const device = readDevice()
  const { key, host, port, scheme } = config.realtime
  if (!device || !key) return () => {}

  const serverHost = device.serverUrl ? new URL(device.serverUrl).hostname : window.location.hostname
  const tls = scheme === 'https'
  const echo = new Echo({
    broadcaster: 'reverb',
    Pusher,
    key,
    wsHost: host ?? serverHost,
    wsPort: port,
    wssPort: port,
    forceTLS: tls,
    enabledTransports: tls ? ['wss'] : ['ws'],
    authEndpoint: apiUrl('broadcasting/auth'),
    auth: { headers: { Authorization: `Bearer ${device.token}`, Accept: 'application/json' } },
  })

  const channel = `outlet.${config.outlet.id}`
  echo.private(channel).listen('.SettingsChanged', (event: { version: number }) => {
    handlers.onSettingsChanged(event.version)
  })
  echo.private(channel).listen('.MenuChanged', (event: { version: number }) => {
    handlers.onMenuChanged?.(event.version)
  })

  return () => {
    echo.leave(channel)
    echo.disconnect()
  }
}
