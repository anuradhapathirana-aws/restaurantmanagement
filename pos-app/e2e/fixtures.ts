/*
 * A paired terminal with a mocked server: GET /api/terminal/config returns a fixed Hotel
 * edition config, and nothing else on the server is called. Fails the test on any
 * console error (spec §14: no console errors).
 */
import { test as base, expect, type Page } from '@playwright/test'

export const CONFIG = {
  terminal: {
    id: '01TERMINAL',
    code: 'POS-01',
    name: 'Front counter',
    kind: 'pos',
    bill_prefix: 'B01',
    ticket_prefix: 'P1',
    has_cash_drawer: true,
  },
  outlet: { id: '01OUTLET', code: 'MAIN', name: 'Restaurant', order_types: [] },
  installation: { edition: 'hotel', install_type: 'lan', modules: { tables: true, rooms: true, kds: true } },
  branding: { name: 'Lavinia Bay Beach Hotel', emblem_url: null, logo_url: null },
  realtime: { key: null, host: null, port: 8080, scheme: 'http' },
  settings: {
    version: 1,
    values: {
      'device.theme': 'system',
      'device.onscreen_keyboard': true,
      'device.version_check_minutes': 5,
      'locale.time_format': '24h',
      'locale.currency_symbol': 'LKR',
      'locale.symbol_position': 'before',
      'locale.thousand_separator': ',',
      'locale.decimal_separator': '.',
      'money.decimals': 2,
      'money.rounding_mode': 'half_up',
    },
  },
  catalog_versions: { menu: 1 },
  server_time: '2026-12-06T12:00:00+05:30',
}

export async function pairTerminal(page: Page): Promise<void> {
  await page.route('**/api/terminal/config', (route) => route.fulfill({ json: { data: CONFIG } }))
  await page.addInitScript(() => {
    localStorage.setItem('pos.device', JSON.stringify({ serverUrl: '', token: 'e2e-token' }))
  })
}

export const test = base.extend<{ errors: string[] }>({
  /* The fixture callback is named `provide`, not `use`, so oxlint does not take it for a React hook. */
  errors: async ({ page }, provide) => {
    const errors: string[] = []
    page.on('console', (m) => {
      if (m.type() === 'error') errors.push(m.text())
    })
    page.on('pageerror', (e) => errors.push(e.message))
    await provide(errors)
    expect(errors, 'console errors').toEqual([])
  },
})

export { expect }
