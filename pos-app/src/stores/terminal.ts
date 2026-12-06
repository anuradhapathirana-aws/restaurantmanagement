/*
 * This terminal's config (lib/settings.ts) and connection state.
 *
 * Start-up is local-first: the cached config from the terminal database shows the
 * screens at once, then the server's copy replaces it. With no cache and no server,
 * the app says so instead of showing screens it can't fill.
 */
import { create } from 'zustand'
import { api, ApiError } from '@/lib/api'
import { terminalDb } from '@/lib/db'
import { readDevice } from '@/lib/device'
import { Settings, type TerminalConfig } from '@/lib/settings'

export type TerminalStatus =
  | 'loading'
  /** No device token, or the server no longer knows this terminal. */
  | 'unpaired'
  /** No cached config and the server can't be reached. */
  | 'unreachable'
  | 'ready'

interface TerminalState {
  status: TerminalStatus
  config: TerminalConfig | null
  settings: Settings | null
  /** The hotel server answered the last call (rail connection dot; F13 adds Offline). */
  server: boolean
  /** Keys on/off: starts from device.onscreen_keyboard, then kept per terminal. */
  osk: boolean
}

export const useTerminal = create<TerminalState>(() => ({
  status: 'loading',
  config: null,
  settings: null,
  server: true,
  osk: true,
}))

const CONFIG_KEY = 'terminal'
const OSK_KEY = 'osk'

function applyConfig(config: TerminalConfig, server: boolean): void {
  useTerminal.setState({ status: 'ready', config, settings: new Settings(config.settings), server })
}

/** Loads the config from the server and caches it. Returns false when it couldn't. */
export async function refreshConfig(): Promise<boolean> {
  try {
    const response = await api<{ data: TerminalConfig }>('terminal/config')
    if (!response) return false
    await terminalDb().put('config', CONFIG_KEY, response.data)
    applyConfig(response.data, true)
    return true
  } catch (error) {
    if (error instanceof ApiError && error.kind === 'unauthorised') {
      useTerminal.setState({ status: 'unpaired', server: true })
    } else {
      useTerminal.setState((s) => ({ server: false, status: s.config ? s.status : 'unreachable' }))
    }
    return false
  }
}

export async function bootTerminal(): Promise<void> {
  const db = terminalDb()
  const [cached, osk] = await Promise.all([
    db.get<TerminalConfig>('config', CONFIG_KEY),
    db.get<boolean>('session', OSK_KEY),
  ])
  if (cached) applyConfig(cached, true)

  const settings = useTerminal.getState().settings
  useTerminal.setState({ osk: osk ?? settings?.bool('device.onscreen_keyboard') ?? true })

  if (!readDevice()) {
    useTerminal.setState({ status: cached ? 'ready' : 'unpaired' })
    return
  }
  await refreshConfig()
  if (osk === undefined) {
    useTerminal.setState({ osk: useTerminal.getState().settings?.bool('device.onscreen_keyboard') ?? true })
  }
}

export async function setOsk(on: boolean): Promise<void> {
  useTerminal.setState({ osk: on })
  await terminalDb().put('session', OSK_KEY, on)
}
