/* Buffet orders (spec §4; prototype buffetSync, addItem's buffet branch, bufcount, remove-line). */
import { describe, expect, it } from 'vitest'
import { indexMenu } from '@/features/menu/selectors'
import type { BuffetSession, Menu, MenuItem } from '@/features/menu/types'
import {
  buffetCategory,
  changeCount,
  chooseSession,
  currentSession,
  defaultSession,
  emptyBuffet,
  priceNote,
  removeCover,
  tapCover,
} from './buffet'
import { BUFFET_TICKET, type CartLine, type DraftOrder } from './cartRules'
import { emptyGuest } from './guest'

const item = (
  id: string,
  code: string,
  name: string,
  buffet: string,
  extra: Partial<MenuItem> = {},
): MenuItem => ({
  id,
  category_id: 'buf',
  code,
  name,
  kind: 'buffet_cover',
  barcode: null,
  prices: { buffet, takeaway: buffet },
  station_id: null,
  available: true,
  tax_rate_id: 'vat',
  modifier_group_ids: [],
  ...extra,
})

const lunch: BuffetSession = {
  id: 'L',
  name: 'Lunch',
  starts_at: '12:00',
  ends_at: '15:30',
  adult_item_id: 'f1',
  child_item_id: 'f2',
}
const dinner: BuffetSession = {
  id: 'D',
  name: 'Dinner',
  starts_at: '19:00',
  ends_at: '22:30',
  adult_item_id: 'f3',
  child_item_id: 'f4',
}

const menu: Menu = {
  version: 1,
  categories: [
    { id: 'buf', name: 'Buffet', colour_light: '#0E7C86', colour_dark: '#4FC3CC' },
    { id: 'jui', name: 'Juices & mocktails', colour_light: '#218656', colour_dark: '#4FC287' },
  ],
  popular: [],
  stations: [{ id: 'bar', code: 'bar', name: 'Bar' }],
  items: [
    item('f1', '801', 'Lunch buffet, adult', '3500.00'),
    item('f2', '802', 'Lunch buffet, child', '1800.00'),
    item('f3', '803', 'Dinner buffet, adult', '4500.00'),
    item('f4', '804', 'Dinner buffet, child', '2200.00'),
    item('j1', '601', 'Fresh Lime Juice', '550.00', { kind: 'drink', category_id: 'jui', station_id: 'bar' }),
  ],
  modifier_groups: [],
  tax_rates: [{ id: 'vat', name: 'VAT', rate: '18.00' }],
  buffet_sessions: [lunch, dinner],
}
const index = indexMenu(menu)

let seq = 0
const newId = () => `l${++seq}`

const buffetOrder = (lines: CartLine[] = []): DraftOrder => ({
  id: 'o1',
  type: 'buffet',
  no: null,
  lines,
  note: '',
  openedAt: 0,
  discount: null,
  customer: emptyGuest(),
  guests: 0,
  buffet: emptyBuffet(),
})

const lime: CartLine = {
  id: 'lime',
  key: 'j1||',
  itemId: 'j1',
  code: '601',
  name: 'Fresh Lime Juice',
  unit: '550.00',
  qty: 1,
  discountPercent: '0',
  options: [],
  note: '',
  stationId: 'bar',
  ticket: null,
  taxRateId: 'vat',
  taxRate: '18.00',
}

const show = (o: DraftOrder) => o.lines.map((l) => `${l.code} × ${l.qty} ${l.unit}`)
const at = (hhmm: string) => new Date(`2026-12-08T${hhmm}:00`)

describe('the session a new buffet order starts with (D1)', () => {
  it.each([
    ['00:30', 'Lunch'],
    ['11:59', 'Lunch'],
    ['12:00', 'Lunch'],
    ['15:30', 'Lunch'],
    ['16:59', 'Lunch'],
    ['17:00', 'Dinner'],
    ['22:29', 'Dinner'],
    ['23:59', 'Dinner'],
  ])('at %s it is %s, switching at 17:00 as the prototype', (time, name) => {
    expect(defaultSession([lunch, dinner], at(time), 90)?.name).toBe(name)
  })

  it('prefers a session running now over one still in its grace time', () => {
    const tea = { ...dinner, id: 'T', name: 'High tea', starts_at: '16:00', ends_at: '18:00' }
    expect(defaultSession([lunch, tea], at('16:30'), 90)?.name).toBe('High tea')
  })

  it('has none without sessions, and an untouched order follows the clock', () => {
    expect(defaultSession([], at('12:00'), 90)).toBeNull()
    expect(currentSession(buffetOrder(), index, at('20:00'), 90)?.name).toBe('Dinner')
    const chosen = { ...buffetOrder(), buffet: { ...emptyBuffet(), sessionId: 'L' } }
    expect(currentSession(chosen, index, at('20:00'), 90)?.name).toBe('Lunch')
  })
})

describe('cover lines follow the counters', () => {
  it('puts covers at the top, adults first, at the Buffet price, marked Buffet', () => {
    let o = buffetOrder([lime])
    o = changeCount(o, index, lunch, 'child', 1, newId)
    o = changeCount(o, index, lunch, 'adult', 1, newId)
    o = changeCount(o, index, lunch, 'adult', 1, newId)

    expect(show(o)).toEqual(['801 × 2 3500.00', '802 × 1 1800.00', '601 × 1 550.00'])
    expect(o.lines[0]).toMatchObject({ ticket: BUFFET_TICKET, stationId: null, guestKind: 'adult' })
    expect([o.buffet, o.guests]).toEqual([{ sessionId: 'L', adults: 2, children: 1 }, 3])
  })

  it('removes a line at 0 and never goes below 0 or above 99', () => {
    let o = changeCount(buffetOrder(), index, lunch, 'child', 1, newId)
    o = changeCount(o, index, lunch, 'child', -1, newId)
    o = changeCount(o, index, lunch, 'child', -1, newId)
    expect([o.lines, o.buffet?.children]).toEqual([[], 0])

    o = changeCount(o, index, lunch, 'adult', 120, newId)
    expect(o.buffet?.adults).toBe(99)
  })

  it("swaps the covers to another session's dishes and prices", () => {
    let o = changeCount(buffetOrder([lime]), index, lunch, 'adult', 2, newId)
    o = chooseSession(o, index, dinner, newId)

    expect(show(o)).toEqual(['803 × 2 4500.00', '601 × 1 550.00'])
    expect(o.buffet?.sessionId).toBe('D')
  })

  it('drops the covers of a session switched off since, so guests are never charged twice', () => {
    const o = changeCount(buffetOrder([lime]), index, lunch, 'adult', 2, newId)
    const dinnerOnly = indexMenu({ ...menu, buffet_sessions: [dinner] })

    const after = changeCount(o, dinnerOnly, dinner, 'adult', 1, newId)

    expect(show(after)).toEqual(['803 × 3 4500.00', '601 × 1 550.00'])
  })
})

describe('cover cards and removing a cover', () => {
  it('raises the counter like +, and a card of the other session switches to it', () => {
    const o = changeCount(buffetOrder(), index, lunch, 'adult', 1, newId)

    const same = tapCover(o, index, lunch, 'f1', 1, newId)
    expect([same?.switched, same && show(same.order)]).toEqual([null, ['801 × 2 3500.00']])

    const other = tapCover(o, index, lunch, 'f4', 1, newId)
    expect(other?.switched?.name).toBe('Dinner')
    expect(other && show(other.order)).toEqual(['803 × 1 4500.00', '804 × 1 2200.00'])
    expect(other?.line.code).toBe('804')
  })

  it('is not a cover tap for an ordinary dish', () => {
    expect(tapCover(buffetOrder(), index, lunch, 'j1', 1, newId)).toBeNull()
  })

  it('sets the counter to 0 when its line is removed', () => {
    const o = changeCount(
      changeCount(buffetOrder(), index, lunch, 'adult', 2, newId),
      index,
      lunch,
      'child',
      1,
      newId,
    )
    const child = o.lines.find((l) => l.guestKind === 'child')!

    const after = removeCover(o, child)
    expect([show(after), after.buffet?.children, after.guests]).toEqual([['801 × 2 3500.00'], 0, 2])
  })
})

it("shows the session's prices and opens the Buffet category", () => {
  expect(priceNote(index, lunch, (v) => `LKR ${Number(v).toLocaleString('en-US')}`)).toBe(
    'LKR 3,500 adult, LKR 1,800 child',
  )
  expect(buffetCategory(index)).toBe('buf')
})
