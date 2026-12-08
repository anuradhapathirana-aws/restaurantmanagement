/*
 * What runs while the terminal is up: the theme setting, live settings and menu updates
 * through Reverb, and the safety-net version check every device.version_check_minutes in case
 * an update message was missed (prototype setInterval; architecture-plan §3.3).
 */
import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { refreshMenu } from '@/features/menu/api'
import { api } from '@/lib/api'
import { connectRealtime } from '@/lib/echo'
import { applyTheme, type Theme } from '@/lib/theme'
import { refreshConfig, useTerminal } from '@/stores/terminal'

/** Reloads the config if the server holds a newer settings version than this terminal. */
async function checkSettingsVersion(): Promise<void> {
  const { settings, config } = useTerminal.getState()
  try {
    // The outlet too: versions count per outlet, so a terminal moved in Admin could hold the same number.
    const changed = await api('terminal/settings', {
      query: { since: settings?.version, outlet: config?.outlet.id },
    })
    useTerminal.setState({ server: true })
    if (changed) await refreshConfig()
  } catch {
    useTerminal.setState({ server: false })
  }
}

export function TerminalEffects() {
  const queryClient = useQueryClient()
  const settings = useTerminal((s) => s.settings)
  const config = useTerminal((s) => s.config)
  const theme = (settings?.string('device.theme') ?? 'system') as Theme
  const checkMinutes = settings?.int('device.version_check_minutes') ?? 5

  useEffect(() => applyTheme(theme), [theme])

  const outletId = config?.outlet.id
  const realtimeKey = config ? JSON.stringify(config.realtime) : ''
  useEffect(() => {
    const current = useTerminal.getState().config
    if (!current || !outletId) return
    return connectRealtime(current, {
      onSettingsChanged: (version) => {
        if (version > (useTerminal.getState().settings?.version ?? 0)) void refreshConfig()
      },
      onMenuChanged: () => void refreshMenu(queryClient),
    })
  }, [outletId, realtimeKey, queryClient])

  useEffect(() => {
    const id = setInterval(() => void checkSettingsVersion(), checkMinutes * 60_000)
    return () => clearInterval(id)
  }, [checkMinutes])

  return null
}
