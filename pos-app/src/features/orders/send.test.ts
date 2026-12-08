/* Send to kitchen & bar (spec §5; prototype send): the body, the answer, the messages. */
import { describe, expect, it } from 'vitest'
import type { TicketPaper } from '@/features/kitchen/types'
import { BUFFET_TICKET, type CartLine, type DraftOrder } from './cartRules'
import { emptyGuest } from './guest'
import { applySent, linesToSend, sendBody, sentMessage, ticketsSubtitle, type SentOrder } from './send'

const line = (id: string, extra: Partial<CartLine> = {}): CartLine => ({
  id,
  key: id,
  itemId: `dish-${id}`,
  code: '101',
  name: 'Kottu',
  unit: '1200.00',
  qty: 1,
  discountPercent: '0',
  options: [],
  note: '',
  stationId: 'kitchen',
  ticket: null,
  taxRateId: 'vat',
  taxRate: '18.00',
  ...extra,
})

const order = (extra: Partial<DraftOrder> = {}): DraftOrder => ({
  id: 'order-1',
  type: 'dine_in',
  no: null,
  lines: [],
  note: '',
  openedAt: 0,
  discount: null,
  customer: emptyGuest(),
  guests: 0,
  buffet: null,
  ...extra,
})

const ticket = (number: string, station: string, address: string | null): TicketPaper =>
  ({ number, station, printer: address ? { name: station, address } : null }) as TicketPaper

describe('sendBody', () => {
  it('sends only unsent lines, without prices, with their options and notes', () => {
    const o = order({
      note: '  ',
      lines: [
        line('a', {
          qty: 2,
          options: [{ id: 'chicken', name: 'Chicken', delta: '0.00' }],
          note: ' no onions ',
        }),
        line('b', { ticket: 'KOT-0001' }),
        line('c', { stationId: null, ticket: BUFFET_TICKET }),
      ],
    })

    expect(sendBody(o, null)).toEqual({
      order_id: 'order-1',
      order_type: 'dine_in',
      note: null,
      guest: { customer_name: null, guests: null },
      lines: [
        {
          id: 'a',
          menu_item_id: 'dish-a',
          quantity: 2,
          modifier_ids: ['chicken'],
          note: 'no onions',
          discount_percent: '0',
          discount_approval_id: null,
        },
        {
          id: 'c',
          menu_item_id: 'dish-c',
          quantity: 1,
          modifier_ids: [],
          note: null,
          discount_percent: '0',
          discount_approval_id: null,
        },
      ],
      discount: null,
      discount_approval_id: null,
    })
  })

  it('carries line and order discounts with their approvals on a first Send only (F9 D2)', () => {
    const o = order({
      lines: [line('a', { discountPercent: '20', discountApprovalId: 'APR-1' })],
      discount: { type: 'percent', value: '25', reasonId: 'regular', approvalId: 'APR-2' },
    })

    const body = sendBody(o, null)
    expect(body.lines[0]).toMatchObject({ discount_percent: '20', discount_approval_id: 'APR-1' })
    expect(body.discount).toEqual({ type: 'percent', value: '25', reason_id: 'regular' })
    expect(body.discount_approval_id).toBe('APR-2')

    // A saved order's discount was already saved by its own call: Send leaves it alone.
    const saved = sendBody({ ...o, no: 'A-0119' }, null)
    expect('discount' in saved).toBe(false)
    expect('discount_approval_id' in saved).toBe(false)
  })

  it('sends the buffet session and counters, not the cover lines', () => {
    const o = order({
      type: 'buffet',
      buffet: { sessionId: null, adults: 2, children: 1 },
      lines: [line('cover', { guestKind: 'adult', stationId: null }), line('a')],
    })

    expect(linesToSend(o).map((l) => l.id)).toEqual(['a'])
    expect(sendBody(o, 'lunch').buffet).toEqual({ session_id: 'lunch', adults: 2, children: 1 })
  })

  it('puts the rider note and the order no. on PickMe and Uber Eats orders', () => {
    const o = order({ type: 'pickme', customer: { ...emptyGuest(), name: 'Gate 2', ref: 'PM-88' } })
    expect(sendBody(o, null).guest).toEqual({ external_ref: 'PM-88', rider_note: 'Gate 2' })
  })
})

describe('applySent', () => {
  it('sets the order number and each line ticket; lines added meanwhile stay unsent', () => {
    const o = order({ lines: [line('a'), line('b', { stationId: null }), line('late')] })
    const sent = {
      order: { number: 'A-0119' },
      lines: [
        { id: 'a', kind: 'item', status: 'sent', ticket: 'KOT-0038' },
        { id: 'b', kind: 'item', status: 'pending', ticket: null },
      ],
      tickets: [],
    } as unknown as SentOrder

    const next = applySent(o, sent)

    expect(next.no).toBe('A-0119')
    expect(next.lines.map((l) => l.ticket)).toEqual(['KOT-0038', BUFFET_TICKET, null])
  })
})

describe('messages', () => {
  it('names each ticket and its station, or says the order was saved', () => {
    expect(sentMessage([ticket('KOT-0038', 'Kitchen', null), ticket('BOT-0015', 'Bar', null)])).toBe(
      'Sent: KOT-0038 to the kitchen, BOT-0015 to the bar.',
    )
    expect(sentMessage([])).toBe('Order saved.')
  })

  it('says how the tickets went out', () => {
    const counter = [ticket('KOT-1', 'Kitchen', '192.168.1.50'), ticket('BOT-1', 'Bar', '192.168.1.50')]
    expect(ticketsSubtitle(counter, true)).toBe(
      'Printed on the counter printer, one slip per station. Hand each slip to the kitchen or the bar.',
    )
    const own = [ticket('KOT-1', 'Kitchen', '192.168.1.51'), ticket('BOT-1', 'Bar', '192.168.1.52')]
    expect(ticketsSubtitle(own, true)).toBe(
      'Printed over the local network and shown on the kitchen and bar screens.',
    )
    expect(ticketsSubtitle(own, false)).toBe('Printed over the local network.')
  })
})
