/*
 * A paired terminal with a mocked server: GET /api/terminal/config returns a fixed Hotel
 * edition config, and nothing else on the server is called. Fails the test on any
 * console error (spec §14: no console errors).
 */
import { test as base, expect, type Page } from '@playwright/test'
import MENU from './menu.json' with { type: 'json' }

/* The seeded menu (backend MenuSeeder: the prototype's 41 dishes), as GET /api/menu sends it. */
export { MENU }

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
  outlet: {
    id: '01OUTLET',
    code: 'MAIN',
    name: 'Restaurant',
    order_types: [
      { type: 'dine_in', label: 'Dine-in', service_charge_rate: '10.00' },
      { type: 'buffet', label: 'Buffet', service_charge_rate: '10.00' },
      { type: 'takeaway', label: 'Takeaway', service_charge_rate: '0.00' },
      { type: 'pickup', label: 'Pickup', service_charge_rate: '0.00' },
      { type: 'delivery', label: 'Delivery', service_charge_rate: '0.00' },
      { type: 'pickme', label: 'PickMe', service_charge_rate: '0.00' },
      { type: 'ubereats', label: 'Uber Eats', service_charge_rate: '0.00' },
      { type: 'room_service', label: 'Room service', service_charge_rate: '10.00' },
    ],
  },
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
      'money.cash_rounding.enabled': false,
      'money.cash_rounding.step': 1,
      'money.cash_rounding.applies_to': 'cash_only',
      'money.cash_rounding.method': 'nearest',
      'tax.prices_include_tax': false,
      'tax.rounding_level': 'per_bill_rate',
      'tax.service_charge_taxable': true,
      'security.pin_length': 4,
      'security.auto_lock_idle_minutes': 0,
      'orders.undo_seconds': 6,
      'orders.buffet_grace_minutes': 90,
      'orders.after_send': 'stay',
      'orders.after_bill': 'stay',
      'orders.after_payment': 'clear',
      'kitchen.ticket_warn_minutes': 10,
      'kitchen.ticket_late_minutes': 15,
      'kitchen.print_void_ticket': true,
      'discounts.cashier_limit_percent': '10.00',
      'discounts.require_reason': true,
      'discounts.allow_line_discount': true,
      'privacy.phone_country_code': 94,
      'cashup.opening_float_default': '10000.00',
      'cashup.float_quick_amounts': ['5000.00', '10000.00', '15000.00', '20000.00'],
      'cashup.denominations': [
        '5000.00',
        '2000.00',
        '1000.00',
        '500.00',
        '100.00',
        '50.00',
        '20.00',
        '10.00',
        '5.00',
        '2.00',
        '1.00',
      ],
      'reservations.hold_hours': '2.00',
      'reservations.slot_minutes': 30,
      'reservations.first_slot': '11:00',
      'reservations.last_slot': '22:30',
      'reservations.default_time': '20:00',
      'reservations.max_guests': 30,
      'reservations.advance_per_guest': '1000.00',
      'reservations.advance_quick_amounts': ['5000.00', '10000.00'],
      'reservations.refund_cutoff_hours': 24,
    },
  },
  catalog_versions: { menu: 1 },
  server_time: '2026-12-06T12:00:00+05:30',
}

/* The prototype's STAFF and PERMS (spec §0.7), each with their own PIN, as the development seeder. */
const PERMS = {
  cashier: [
    'pos.use',
    'orders.bill',
    'orders.pay',
    'drawer.open',
    'cashup.close',
    'reservations.book',
    'reservations.seat',
  ],
  waiter: ['pos.use', 'orders.bill', 'reservations.seat'],
  reception: ['rooms.book', 'rooms.checkin', 'drawer.open', 'cashup.close'],
  manager: [
    'pos.use',
    'orders.bill',
    'orders.pay',
    'drawer.open',
    'cashup.close',
    'approvals.grant',
    'rooms.book',
    'rooms.checkin',
    'reservations.book',
    'reservations.seat',
  ],
} as const

export const STAFF = [
  { id: 'u1', name: 'Nimali Perera', short: 'Nimali', role: 'cashier', role_label: 'Cashier', pin: '1111' },
  { id: 'u4', name: 'Dilani Fernando', short: 'Dilani', role: 'cashier', role_label: 'Cashier', pin: '2222' },
  { id: 'u3', name: 'Kasun Jayawardena', short: 'Kasun', role: 'waiter', role_label: 'Waiter', pin: '3333' },
  {
    id: 'u5',
    name: 'Sachini Gunawardena',
    short: 'Sachini',
    role: 'reception',
    role_label: 'Receptionist',
    pin: '4444',
  },
  { id: 'u2', name: 'Ruwan Silva', short: 'Ruwan', role: 'manager', role_label: 'Manager', pin: '5555' },
] as const

/* The prototype's SAVED_GUESTS [demo only], by the last 9 digits of the phone. */
export const SAVED_GUESTS: Record<string, { name: string; address: string | null }> = {
  '771234567': { name: 'Kasun Perera', address: 'No. 45, Temple Road, Mount Lavinia' },
  '712223344': { name: 'Dilani Jayawardena', address: 'No. 12, Galle Road, Colombo 03' },
}

/* The reason chips (backend ReasonSeeder), as GET /api/reasons sends them; ids are the tests' own. */
export const REASONS = {
  discount: [
    { id: 'r-regular', label: 'Regular guest' },
    { id: 'r-complaint', label: 'Service complaint' },
  ],
  void_line: [
    { id: 'r-changed', label: 'Customer changed mind' },
    { id: 'r-wrong', label: 'Wrong item entered' },
  ],
  void_order: [
    { id: 'r-left', label: 'Customer left' },
    { id: 'r-mistake', label: 'Entered by mistake' },
  ],
  reservation_cancel: [
    { id: 'r-in-time', label: 'Cancelled in time' },
    { id: 'r-hotel', label: 'Hotel cancelled' },
    { id: 'r-goodwill', label: 'Goodwill' },
  ],
  close_shift: [
    { id: 'r-eod', label: 'End of day' },
    { id: 'r-change', label: 'Shift change' },
    { id: 'r-swap', label: 'Drawer swap' },
  ],
}

export type StaffShort = (typeof STAFF)[number]['short']

export interface MockServer {
  /** The open shift on this terminal, as the mocked server holds it. */
  shift: { opened_at: string; opened_by: string; float: string } | null
  /** Calls made to POST /auth/lock. */
  locks: number
}

/**
 * A paired terminal and a mocked sign-in API: GET /auth/staff, POST /auth/pin (each
 * person's own PIN), POST /shifts and POST /auth/lock, keeping one shift per terminal.
 */
export async function pairTerminal(page: Page, config: object = CONFIG): Promise<MockServer> {
  const server: MockServer = { shift: null, locks: 0 }
  const withRooms = (config as typeof CONFIG).installation.modules.rooms !== false
  const visible = STAFF.filter((s) => s.role !== 'reception' || withRooms)

  await page.route('**/api/terminal/config', (route) => route.fulfill({ json: { data: config } }))
  await page.route('**/api/menu', (route) => route.fulfill({ json: { data: MENU } }))
  // The rail's Kitchen badge reads the board; tests of the display route their own.
  await page.route('**/api/kds/tickets', (route) =>
    route.fulfill({ json: { data: { stations: [], tickets: [] } } }),
  )
  // The rail's Tables badge reads the floor plan; tests of the floor route their own.
  await page.route('**/api/tables', (route) => route.fulfill({ json: { data: { sections: [] } } }))
  // Open orders' count reads the bookings (F8); tests of reservations route their own.
  await page.route('**/api/reservations', (route) => route.fulfill({ json: { data: [] } }))
  // The payment dialogs' method chips load on every screen; tests of payment route their own.
  await page.route('**/api/payment-methods', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/reasons', (route) => route.fulfill({ json: { data: REASONS } }))
  await page.route('**/api/auth/staff', (route) =>
    route.fulfill({
      json: {
        data: {
          staff: visible.map(({ pin: _pin, ...s }) => ({
            ...s,
            photo_url: null,
            on_shift_since: server.shift?.opened_by === s.short ? server.shift.opened_at : null,
          })),
          terminal_shift: server.shift
            ? { opened_at: server.shift.opened_at, opened_by: server.shift.opened_by }
            : null,
          open_orders: 0,
          tables_in_use: 0,
        },
      },
    }),
  )
  await page.route('**/api/auth/pin', async (route) => {
    const { user_id, pin } = route.request().postDataJSON() as { user_id: string; pin: string }
    const person = visible.find((s) => s.id === user_id)
    if (!person || person.pin !== pin) {
      await route.fulfill({
        status: 422,
        json: {
          message: 'That PIN is not right. Try again.',
          errors: { pin: ['That PIN is not right. Try again.'] },
        },
      })
      return
    }
    const { pin: _pin, ...user } = person
    const drawer = (PERMS[person.role] as readonly string[]).includes('drawer.open')
    await route.fulfill({
      status: 201,
      json: {
        data: {
          session: `S-${person.id}|secret`,
          user: { ...user, photo_url: null, permissions: PERMS[person.role] },
          needs_shift: drawer && server.shift === null,
          shift: null,
        },
      },
    })
  })
  await page.route('**/api/shifts', async (route) => {
    const { opening_float } = route.request().postDataJSON() as { opening_float: string }
    const session = route.request().headers()['x-staff-session'] ?? ''
    const by = STAFF.find((s) => session.startsWith(`S-${s.id}|`))
    server.shift = { opened_at: new Date().toISOString(), opened_by: by?.short ?? '?', float: opening_float }
    await route.fulfill({
      status: 201,
      json: {
        data: {
          id: 'SHIFT1',
          terminal_id: '01TERMINAL',
          status: 'open',
          opened_at: server.shift.opened_at,
          opened_by: { id: by?.id ?? '', short: by?.short ?? '' },
          opening_float: `${opening_float}.00`,
        },
      },
    })
  })
  // The saved guest list (spec §3.1): one exact number, else no guest.
  await page.route('**/api/customers/lookup', async (route) => {
    const { phone } = route.request().postDataJSON() as { phone: string }
    const guest = SAVED_GUESTS[phone.replace(/\D/g, '').slice(-9)]
    await route.fulfill({ json: { data: guest ?? null } })
  })
  await page.route('**/api/auth/lock', async (route) => {
    server.locks += 1
    await route.fulfill({ status: 204 })
  })
  await page.addInitScript(() => {
    localStorage.setItem('pos.device', JSON.stringify({ serverUrl: '', token: 'e2e-token' }))
  })
  return server
}

/** Tap the person's tile and type their PIN; opens the shift with the default float when asked. */
export async function signInAs(page: Page, short: StaffShort): Promise<void> {
  const person = STAFF.find((s) => s.short === short)
  if (!person) throw new Error(`No staff member ${short}`)
  await page.locator('.staff-tile', { hasText: person.name }).click()
  for (const digit of person.pin)
    await page.locator('.keypad.big button', { hasText: new RegExp(`^${digit}$`) }).click()
  const open = page.getByRole('button', { name: /^Open shift with/ })
  const signedIn = page.locator('.rail .rnav')
  await expect(open.or(signedIn)).toBeVisible()
  if (await open.isVisible()) await open.click()
  await expect(signedIn).toBeVisible()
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
