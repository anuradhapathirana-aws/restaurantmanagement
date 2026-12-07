import { describe, expect, it } from 'vitest'
import type { TerminalConfig } from '@/lib/settings'
import type { Role, SessionUser } from '@/stores/session'
import { homeView, resolveView, visibleNav } from './nav'

/* Spec §0.7: the permissions behind each role's screens. */
const PERMISSIONS: Record<string, string[]> = {
  cashier: ['pos.use', 'cashup.close'],
  waiter: ['pos.use'],
  reception: ['rooms.book', 'rooms.checkin', 'cashup.close'],
  manager: ['pos.use', 'cashup.close', 'rooms.book', 'rooms.checkin'],
}

const user = (role: Role): SessionUser => ({
  id: role,
  name: role,
  short: role,
  role,
  permissions: PERMISSIONS[role] ?? [],
})

const EDITIONS = {
  hotel: { tables: true, rooms: true, kds: true },
  restaurant: { tables: true, rooms: false, kds: true },
  lite: { tables: false, rooms: false, kds: false },
} as const

const config = (edition: keyof typeof EDITIONS) =>
  ({
    installation: { edition, install_type: 'lan', modules: EDITIONS[edition] },
  }) as unknown as TerminalConfig

const labels = (role: Role, edition: keyof typeof EDITIONS) =>
  visibleNav(user(role), config(edition)).map((n) => n.label)

describe('rail: each role sees only its own screens (spec §0.7)', () => {
  it.each([
    ['cashier', ['Order', 'Tables', 'Kitchen', 'Cash-up']],
    ['waiter', ['Order', 'Tables', 'Kitchen']],
    ['reception', ['Rooms', 'Cash-up']],
    ['manager', ['Order', 'Tables', 'Rooms', 'Kitchen', 'Cash-up']],
  ] as const)('%s', (role, expected) => {
    expect(labels(role, 'hotel')).toEqual(expected)
  })

  it('lands each role on its first screen', () => {
    expect(homeView(user('cashier'), config('hotel'))).toBe('order')
    expect(homeView(user('reception'), config('hotel'))).toBe('rooms')
  })
})

describe('rail: modules that are off are hidden (spec §0.8)', () => {
  it('Restaurant edition has no Rooms', () => {
    expect(labels('manager', 'restaurant')).toEqual(['Order', 'Tables', 'Kitchen', 'Cash-up'])
  })

  it('POS Lite has no Tables, Rooms or Kitchen', () => {
    expect(labels('manager', 'lite')).toEqual(['Order', 'Cash-up'])
  })
})

describe('opening a hidden screen by link (prototype fromHash)', () => {
  it.each([
    ['reception', 'order', 'rooms', 'The order screens are for cashiers, waiters and managers.'],
    ['cashier', 'rooms', 'order', 'Room booking is for reception and managers.'],
    ['waiter', 'cashup', 'order', 'Cash-up needs a cashier, a receptionist or a manager.'],
  ] as const)('%s opening %s goes to %s', (role, view, home, message) => {
    expect(resolveView(view, user(role), config('hotel'))).toEqual({ view: home, toast: message })
  })

  it('names the edition when the module is off', () => {
    expect(resolveView('tables', user('manager'), config('lite'))).toEqual({
      view: 'order',
      toast: 'Tables is not part of this installation (POS Lite edition).',
    })
  })

  it('lets an allowed screen through', () => {
    expect(resolveView('kitchen', user('waiter'), config('hotel'))).toEqual({ view: 'kitchen', toast: null })
  })
})
