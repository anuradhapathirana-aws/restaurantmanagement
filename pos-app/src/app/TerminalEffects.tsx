/*
 * What runs while the terminal is up: the theme setting, live settings and menu updates
 * through Reverb, and the safety-net version check every device.version_check_minutes in case
 * an update message was missed (prototype setInterval; architecture-plan §3.3).
 * Also the outbox: writes saved while the server was unreachable go as soon as it answers
 * (every 15 seconds while any wait, and when the browser says the network is back), and the
 * print-failed alert with Print again (F5 D6).
 */
import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { KDS_KEY } from '@/features/kitchen/api'
import { refreshMenu } from '@/features/menu/api'
import { FLOOR_KEY } from '@/features/tables/api'
import { RESERVATIONS_KEY } from '@/features/tables/reservations'
import { api, ApiError } from '@/lib/api'
import { terminalDb } from '@/lib/db'
import { connectRealtime } from '@/lib/echo'
import { flushOutbox } from '@/lib/outbox'
import '@/features/orders/sendFlow'
import { toast } from '@/stores/toast'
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

/** Seconds between tries while writes wait in the outbox. */
export const OUTBOX_RETRY_MS = 15_000

async function flushIfWaiting(): Promise<void> {
  if ((await terminalDb().pending()).length) await flushOutbox()
}

/** Print again on the print-failed alert: the server queues the job once more. */
async function printAgain(jobId: string): Promise<void> {
  try {
    await api(`print-jobs/${jobId}/retry`, { method: 'POST', body: {} })
    toast('Sent to the printer again.')
  } catch (error) {
    toast(error instanceof ApiError ? error.message : "Can't reach the hotel server.")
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
      onTicketsSent: () => void queryClient.invalidateQueries({ queryKey: KDS_KEY }),
      onTicketAdvanced: () => void queryClient.invalidateQueries({ queryKey: KDS_KEY }),
      onOrderChanged: () => void queryClient.invalidateQueries({ queryKey: FLOOR_KEY }),
      onFloorChanged: () => void queryClient.invalidateQueries({ queryKey: FLOOR_KEY }),
      onReservationsChanged: () => {
        void queryClient.invalidateQueries({ queryKey: RESERVATIONS_KEY })
        void queryClient.invalidateQueries({ queryKey: FLOOR_KEY })
      },
      onPrintFailed: ({ job, message }) =>
        toast(message, { label: 'Print again', run: () => void printAgain(job) }),
    })
  }, [outletId, realtimeKey, queryClient])

  useEffect(() => {
    const id = setInterval(() => void checkSettingsVersion(), checkMinutes * 60_000)
    return () => clearInterval(id)
  }, [checkMinutes])

  useEffect(() => {
    const flush = () => void flushIfWaiting().catch(() => undefined)
    flush()
    const id = setInterval(flush, OUTBOX_RETRY_MS)
    window.addEventListener('online', flush)
    return () => {
      clearInterval(id)
      window.removeEventListener('online', flush)
    }
  }, [])

  return null
}
