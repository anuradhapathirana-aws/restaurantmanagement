/*
 * This device's server address and device token (CLAUDE.md, Frontend security).
 *
 * The token is never kept in the terminal database (lib/db.ts). Under Tauri (F21) it
 * moves to the OS secure store behind this same interface. A browser (waiter tablet,
 * KDS) has nowhere safer than localStorage, so it is kept there. Never put it in a
 * VITE_* variable: one build serves every client.
 *
 * Until the "Connect this terminal" screen exists (prototype first, before F1), a
 * developer connects with a token from `php artisan pos:terminal:token POS-01`:
 *   posDev.connect('<token>')            // same server as the app (Vite proxy)
 *   posDev.connect('<token>', 'http://192.168.1.10')
 */

export interface DeviceCredentials {
  /** '' = the server that serves this app (or the Vite dev proxy). */
  serverUrl: string
  token: string
}

const KEY = 'pos.device'

export function readDevice(): DeviceCredentials | null {
  try {
    const raw = localStorage.getItem(KEY)
    if (!raw) return null
    const parsed = JSON.parse(raw) as Partial<DeviceCredentials>
    return typeof parsed.token === 'string' && parsed.token !== ''
      ? { serverUrl: typeof parsed.serverUrl === 'string' ? parsed.serverUrl : '', token: parsed.token }
      : null
  } catch {
    return null
  }
}

export function saveDevice(device: DeviceCredentials): void {
  localStorage.setItem(
    KEY,
    JSON.stringify({ serverUrl: device.serverUrl.replace(/\/+$/, ''), token: device.token }),
  )
}

export function forgetDevice(): void {
  localStorage.removeItem(KEY)
}
