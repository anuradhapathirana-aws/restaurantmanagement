import { describe, expect, it } from 'vitest'
import { balanceDue, totals } from '@/features/orders/cartRules'
import {
  advanceChips,
  clashes,
  defaultGuests,
  holdLabel,
  reserveProblem,
  seatNote,
  tablesLine,
  tablesProblem,
  timeSlots,
  upcoming,
  type Reservation,
} from './reserve'

const T3 = { id: 't3', code: 'T3', seats: 4, shape: 'round' as const }
const T4 = { id: 't4', code: 'T4', seats: 4, shape: 'rect' as const }
const P1 = { id: 'p1', code: 'P1', seats: 4, shape: 'rect' as const }

const booking = (over: Partial<Reservation> = {}): Reservation => ({
  id: 'r1',
  number: 'RS-0012',
  status: 'booked',
  date: '2026-12-09',
  time: '19:30',
  guests: 4,
  name: 'Perera',
  phone: '077 123 4567',
  guest_privacy: 'not_saved',
  note: null,
  tables: [P1],
  advance: {
    id: 'a1',
    number: 'ADV-000231',
    amount: '5000.00',
    method: 'cash',
    method_name: 'Cash',
    status: 'held',
  },
  booked_by: 'Nimali',
  booked_at: '2026-12-09T10:40:00+05:30',
  seated_order_id: null,
  ...over,
})

describe('booking times', () => {
  it('lists the slots from the first to the last, every 30 minutes', () => {
    const slots = timeSlots('11:00', '22:30', 30)
    expect(slots[0]).toBe('11:00')
    expect(slots.at(-1)).toBe('22:30')
    expect(slots).toHaveLength(24)
  })
})

describe('the hold around a booking (resConflict)', () => {
  const list = [booking()]
  it('holds the table 2 hours either side, on the same day', () => {
    expect(clashes('p1', '2026-12-09', '18:00', list, 120, null)).toBe(true)
    expect(clashes('p1', '2026-12-09', '21:00', list, 120, null)).toBe(true)
    expect(clashes('p1', '2026-12-09', '17:30', list, 120, null)).toBe(false)
    expect(clashes('p1', '2026-12-09', '21:30', list, 120, null)).toBe(false)
    expect(clashes('p1', '2026-12-10', '19:30', list, 120, null)).toBe(false)
    expect(clashes('t3', '2026-12-09', '19:30', list, 120, null)).toBe(false)
  })
  it('leaves out the booking itself (Change tables) and bookings no longer booked', () => {
    expect(clashes('p1', '2026-12-09', '19:30', list, 120, 'r1')).toBe(false)
    expect(clashes('p1', '2026-12-09', '19:30', [booking({ status: 'cancelled' })], 120, null)).toBe(false)
  })
})

describe('the Tables legend and checks', () => {
  it('says what was picked, or what is missing', () => {
    expect(seatNote([], 4)).toBe('Tap a table below.')
    expect(seatNote([P1], 6)).toBe('Seats 4, 6 guests: add a table.')
    expect(seatNote([T3, T4], 8)).toBe('T3 + T4, Round + Rectangle, seats 8')
    expect(holdLabel(120)).toBe('2 hours')
    expect(holdLabel(60)).toBe('1 hour')
    expect(holdLabel(90)).toBe('90 minutes')
  })
  it('checks tables in the prototype order', () => {
    const none = () => false
    expect(tablesProblem([], 4, none)).toBe('Choose a table.')
    expect(tablesProblem([P1], 6, none)).toBe('The selected tables seat 4. Add a table for 6 guests.')
    expect(tablesProblem([P1], 4, (id) => id === 'p1')).toBe(
      'A selected table is already reserved around this time.',
    )
    expect(tablesProblem([T3, T4], 8, none)).toBe('')
  })
})

describe('Take LKR x and reserve (resv-do)', () => {
  const form = {
    name: 'Perera',
    phone: '077 123 4567',
    date: '2026-12-09',
    time: '20:00',
    guests: 4,
    buf: '4000',
  }
  const at = (over: Partial<typeof form>, tables = '', now = 12 * 60) =>
    reserveProblem({ ...form, ...over }, tables, '2026-12-09', now, 94)

  it('stops at the first problem, in order', () => {
    expect(at({ name: ' ', phone: '' }, 'Choose a table.')).toBe('Enter the guest name.')
    expect(at({ phone: '0771' }, 'Choose a table.')).toBe('Enter a phone number so the guest can be reached.')
    expect(at({}, 'Choose a table.')).toBe('Choose a table.')
    expect(at({ time: '11:00' })).toBe('That time has already passed today.')
    expect(at({ buf: '' })).toBe('Enter the advance amount.')
    expect(at({})).toBe('')
  })
  it('lets a booking start up to 30 minutes ago, and any time on a later day', () => {
    expect(at({ time: '11:30' })).toBe('')
    expect(at({ time: '11:00', date: '2026-12-10' })).toBe('')
  })
})

describe('the advance', () => {
  it('starts at the per-guest amount, then the quick amounts, each once', () => {
    expect(advanceChips('1000.00', 4, ['5000.00', '10000.00'])).toEqual(['4000.00', '5000.00', '10000.00'])
    expect(advanceChips('1000.00', 5, ['5000.00', '10000.00'])).toEqual(['5000.00', '10000.00'])
  })
  it('defaults the guests to the seats picked, at least 2', () => {
    expect(defaultGuests(8, 30)).toBe(8)
    expect(defaultGuests(0, 30)).toBe(2)
    expect(defaultGuests(40, 30)).toBe(30)
  })
  it('takes the advance off the bill, never below 0 (D5)', () => {
    const t = totals(
      [{ unit: '1430.00', qty: 1, discountPercent: '0', taxRateId: 'v', taxRate: '18' }],
      null,
      '0',
    )
    expect(balanceDue(t, null)).toBe(t.total)
    expect(
      balanceDue(t, { number: 'ADV-000231', amount: '1000.00', reservationId: 'r1', reservation: 'RS-0012' }),
    ).toBe('687.40')
    expect(
      balanceDue(t, { number: 'ADV-000231', amount: '5000.00', reservationId: 'r1', reservation: 'RS-0012' }),
    ).toBe('0.00')
  })
})

describe('Open orders → Reservations', () => {
  it('lists booked ones soonest first, with their tables', () => {
    const list = upcoming([
      booking({ id: 'b', number: 'RS-0013', time: '20:30', tables: [T3] }),
      booking({ id: 'c', number: 'RS-0014', date: '2026-12-10', time: '13:00' }),
      booking(),
      booking({ id: 'd', status: 'no_show' }),
    ])
    expect(list.map((r) => r.number)).toEqual(['RS-0012', 'RS-0013', 'RS-0014'])
    expect(tablesLine(list[1] as Reservation)).toBe('T3, Round')
    expect(tablesLine(booking({ tables: [] }))).toBe('No table yet')
  })
})
