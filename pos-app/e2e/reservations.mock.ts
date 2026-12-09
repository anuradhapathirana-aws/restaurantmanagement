/*
 * A mocked server for table reservations (F8): the prototype's floor, GET/POST reservations and
 * their actions, payment methods, approvals and the seated order. Shared by reservations.spec.ts.
 */
import { expect, type Page } from '@playwright/test'
import { pairTerminal, signInAs } from './fixtures'

type Shape = 'rect' | 'round' | 'u_shape' | 't_shape' | 'long'
/* The prototype's floor (TABLES): Indoor T1–T8, Terrace P1–P6, Bar counter B1–B4. */
export const SECTIONS: Array<[string, Array<[string, number, Shape]>]> = [
  [
    'Indoor',
    [
      ['T1', 2, 'rect'],
      ['T2', 4, 'round'],
      ['T3', 4, 'rect'],
      ['T4', 6, 'u_shape'],
      ['T5', 4, 'round'],
      ['T6', 2, 'rect'],
      ['T7', 6, 'long'],
      ['T8', 6, 't_shape'],
    ],
  ],
  [
    'Terrace',
    [
      ['P1', 4, 'round'],
      ['P2', 4, 'round'],
      ['P3', 2, 'rect'],
      ['P4', 2, 'rect'],
      ['P5', 6, 'u_shape'],
      ['P6', 4, 'round'],
    ],
  ],
  [
    'Bar counter',
    [
      ['B1', 2, 'long'],
      ['B2', 2, 'long'],
      ['B3', 2, 'long'],
      ['B4', 2, 'long'],
    ],
  ],
]
const TABLES = SECTIONS.flatMap(([, tables]) => tables)

export const METHODS = [
  ['cash', 'Cash', 'cash'],
  ['visa', 'Visa', 'card'],
  ['master', 'Mastercard', 'card'],
  ['amex', 'AMEX', 'card'],
  ['bank', 'Bank transfer', 'bank'],
  ['cheque', 'Cheque', 'cheque'],
].map(([code, name, kind]) => ({ code, name, kind, reference_label: null, allows_change: kind === 'cash' }))

export interface Booking {
  id: string
  number: string
  status: string
  date: string
  time: string
  guests: number
  name: string
  phone: string
  note: string | null
  tables: string[]
  advance: string
  method: string
}

export const PERERA: Booking = {
  id: 'R12',
  number: 'RS-0012',
  status: 'booked',
  date: '2026-12-09',
  time: '19:30',
  guests: 4,
  name: 'Perera',
  phone: '077 123 4567',
  note: 'Anniversary, cake at 21:00',
  tables: ['P1'],
  advance: '5000.00',
  method: 'cash',
}

const PAPER = (b: Booking) => ({
  number: 'ADV-000231',
  business: {
    name: 'Lavinia Bay',
    legal_name: null,
    address: null,
    phone: null,
    tax_reg_no: null,
    header_lines: [],
    show_logo: false,
  },
  rows: [
    ['Reservation', b.number],
    ['Guest', b.name],
    ['Phone', b.phone],
    ['Date', 'Wed 9 Dec'],
    ['Time', b.time],
    ['Guests', String(b.guests)],
    ['Table', b.tables.join(' + ')],
  ],
  amount: b.advance,
  method: METHODS.find((m) => m.code === b.method)!.name,
  note: 'The advance is deducted from your final bill. Cancel at least 24 hours before for a full refund.',
  taken: 'Taken by Nimali, 12:00',
})

export async function mockReservations(page: Page, bookings: Booking[]) {
  const json = (data: unknown, status = 200) => ({ status, json: { data } })
  const calls: { bodies: Array<Record<string, unknown>> } = { bodies: [] }
  const seated = new Map<string, string[]>()
  const shapeOf = (code: string) => TABLES.find((t) => t[0] === code)!
  const resource = (b: Booking) => ({
    id: b.id,
    number: b.number,
    status: b.status,
    date: b.date,
    time: b.time,
    guests: b.guests,
    name: b.name,
    phone: b.phone,
    guest_privacy: 'not_saved',
    note: b.note,
    tables: b.tables.map((c) => ({ id: `id-${c}`, code: c, seats: shapeOf(c)[1], shape: shapeOf(c)[2] })),
    advance: {
      id: `A-${b.id}`,
      number: 'ADV-000231',
      amount: b.advance,
      method: b.method,
      method_name: METHODS.find((m) => m.code === b.method)!.name,
      status: 'held',
    },
    booked_by: 'Nimali',
    booked_at: '2026-12-09T10:40:00+05:30',
    seated_order_id: null,
  })
  const orderOf = (b: Booking) => ({
    id: `ORD-${b.id}`,
    number: 'A-0120',
    label: `Table ${b.tables.join(' + ')}`,
    order_type: 'dine_in',
    status: 'open',
    guests: b.guests,
    total: '0.00',
    balance_due: '0.00',
    advance: { number: 'ADV-000231', amount: b.advance, reservation_id: b.id, reservation: b.number },
  })

  await page.route('**/api/payment-methods', (route) => route.fulfill(json(METHODS)))
  await page.route('**/api/tables', (route) =>
    route.fulfill(
      json({
        sections: SECTIONS.map(([name, tables], i) => ({
          id: `S${i + 1}`,
          name,
          tables: tables.map(([code, seats, shape]) => {
            const at = [...seated.entries()].find(([, codes]) => codes.includes(code))
            const booked = bookings.find(
              (b) => b.status === 'booked' && b.date === '2026-12-09' && b.tables.includes(code),
            )
            return {
              id: `id-${code}`,
              code,
              seats,
              shape,
              status: at ? 'occupied' : 'free',
              order: at
                ? {
                    id: at[0],
                    number: 'A-0120',
                    status: 'open',
                    guests: 4,
                    opened_at: new Date().toISOString(),
                    total: '0.00',
                    tables: at[1],
                  }
                : null,
              reserved:
                !at && booked
                  ? {
                      id: booked.id,
                      number: booked.number,
                      time: booked.time,
                      name: booked.name,
                      guests: booked.guests,
                      advance: booked.advance,
                    }
                  : null,
            }
          }),
        })),
      }),
    ),
  )
  await page.route('**/api/reservations', async (route) => {
    if (route.request().method() === 'GET') {
      await route.fulfill(json(bookings.filter((b) => b.status === 'booked').map(resource)))
      return
    }
    const body = route.request().postDataJSON() as Record<string, unknown>
    calls.bodies.push(body)
    const b: Booking = {
      id: `R${12 + bookings.length}`,
      number: `RS-00${12 + bookings.length}`,
      status: 'booked',
      date: body.date as string,
      time: body.time as string,
      guests: body.guests as number,
      name: body.name as string,
      phone: body.phone as string,
      note: (body.note as string) || null,
      tables: (body.table_ids as string[]).map((id) => id.slice(3)),
      advance: `${body.advance as string}.00`,
      method: body.method as string,
    }
    bookings.push(b)
    await route.fulfill(json({ reservation: resource(b), paper: PAPER(b) }, 201))
  })
  await page.route(/\/api\/reservations\/R\d+\/[a-z-]+$/, async (route) => {
    const [, id, action] = route
      .request()
      .url()
      .match(/reservations\/(R\d+)\/([a-z-]+)$/)!
    const b = bookings.find((x) => x.id === id)!
    const body = (route.request().postDataJSON() ?? {}) as Record<string, unknown>
    calls.bodies.push({ action, ...body })
    if (action === 'seat') {
      b.status = 'seated'
      seated.set(`ORD-${b.id}`, b.tables)
      await route.fulfill(json(orderOf(b), 201))
    } else if (action === 'no-show') {
      b.status = 'no_show'
      await route.fulfill(json(resource(b)))
    } else if (action === 'cancel') {
      b.status = 'cancelled'
      await route.fulfill(json({ reservation: resource(b), approved_by: body.refund ? 'Ruwan' : null }))
    } else if (action === 'walk-in') {
      const code = (body.table_id as string).slice(3)
      b.tables = b.tables.filter((c) => c !== code)
      seated.set('ORD-W', [code])
      await route.fulfill(
        json(
          {
            order: { ...orderOf(b), id: 'ORD-W', number: 'A-0121', advance: null, guests: 2 },
            reservation: resource(b),
          },
          201,
        ),
      )
    } else if (action === 'advance-receipt') {
      await route.fulfill(json({ paper: PAPER(b) }))
    }
  })
  await page.route(/\/api\/orders\/ORD-[A-Z0-9]+$/, async (route) => {
    const id = route.request().url().split('/').pop()!
    const b = bookings.find((x) => `ORD-${x.id}` === id)
    await route.fulfill(
      json({
        ...(b
          ? orderOf(b)
          : {
              id,
              number: 'A-0121',
              label: 'Table P1',
              order_type: 'dine_in',
              status: 'open',
              guests: 2,
              total: '0.00',
              advance: null,
            }),
        note: b?.note ?? null,
        customer_name: b?.name ?? null,
        opened_at: new Date().toISOString(),
        tables: (seated.get(id) ?? []).map((c) => `id-${c}`),
        lines: [],
      }),
    )
  })
  await page.route('**/api/approvals', async (route) => {
    const body = route.request().postDataJSON() as Record<string, unknown>
    calls.bodies.push({ approval: true, ...body })
    await route.fulfill(json({ id: 'APR-1', reason: 'x', approved_by: { id: 'u2', name: 'Ruwan' } }, 201))
  })
  return calls
}

export async function openFloor(page: Page, bookings: Booking[] = []) {
  await page.clock.setFixedTime(new Date('2026-12-09T12:00:00'))
  await pairTerminal(page)
  const calls = await mockReservations(page, bookings)
  await page.goto('/tables')
  await signInAs(page, 'Nimali')
  await expect(page.locator('.tables-view h1')).toHaveText('Floor plan')
  return calls
}
