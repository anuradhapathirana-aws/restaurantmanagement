import { describe, expect, it } from 'vitest'
import type { CartLine, DraftOrder, TableRef } from '@/features/orders/cartRules'
import { orderFromServer, seatedOrder } from './order'
import type { OrderDetail } from './types'

const T2: TableRef = { id: 'id-T2', code: 'T2', section: 'Indoor', seats: 4, shape: 'round' }

const detail = (extra: Partial<OrderDetail> = {}): OrderDetail => ({
  id: 'ORD1',
  number: 'A-0119',
  label: 'Table T2',
  order_type: 'dine_in',
  status: 'open',
  guests: 3,
  total: '4180.00',
  note: null,
  customer_name: null,
  opened_at: '2026-12-08T10:05:00+05:30',
  tables: ['id-T2'],
  lines: [
    {
      id: 'L1',
      menu_item_id: 'ITEM-KOTTU',
      kind: 'item',
      guest_kind: null,
      code: '104',
      name: 'Chicken kottu',
      quantity: 2,
      unit_price: '1650.00',
      modifiers: [{ id: 'MOD-EGG', name: 'Extra egg', price_delta: '150.00' }],
      note: 'no chilli',
      station_id: 'ST-KITCHEN',
      status: 'sent',
      ticket: 'KOT-0038',
      tax_rate_id: 'TAX-VAT',
      tax_rate: '18.00',
      discount_percent: '0',
    },
  ],
  ...extra,
})

const unsent: CartLine = {
  id: 'L9',
  key: 'ITEM-LIME||',
  itemId: 'ITEM-LIME',
  code: '201',
  name: 'Lime juice',
  unit: '450.00',
  qty: 1,
  discountPercent: '0',
  options: [],
  note: '',
  stationId: 'ST-BAR',
  ticket: null,
  taxRateId: 'TAX-VAT',
  taxRate: '18.00',
}

describe('a table order loaded from the server', () => {
  it('turns the server lines into sent cart lines with their options and ticket', () => {
    const o = orderFromServer(detail(), [T2])
    expect(o).toMatchObject({ id: 'ORD1', type: 'dine_in', no: 'A-0119', guests: 3, tables: [T2] })
    expect(o.lines[0]).toMatchObject({
      unit: '1800.00',
      qty: 2,
      ticket: 'KOT-0038',
      key: 'ITEM-KOTTU|MOD-EGG|no chilli',
      options: [{ id: 'MOD-EGG', name: 'Extra egg', delta: '150.00' }],
    })
    expect(o.openedAt).toBe(Date.parse('2026-12-08T10:05:00+05:30'))
    expect(o.base).toEqual({ guests: 3, note: '' })
  })

  it('keeps dishes added here and not sent yet', () => {
    const local = {
      ...orderFromServer(detail(), [T2]),
      lines: [...orderFromServer(detail(), [T2]).lines, unsent],
    }
    const o = orderFromServer(detail(), [T2], local)
    expect(o.lines.map((l) => l.id)).toEqual(['L1', 'L9'])
  })

  it('takes the server guests and note unless they were changed here', () => {
    const local: DraftOrder = { ...orderFromServer(detail(), [T2]) }
    // Another terminal merged a table in: 3 → 5 guests; nothing changed here.
    expect(orderFromServer(detail({ guests: 5, note: 'Birthday' }), [T2], local)).toMatchObject({
      guests: 5,
      note: 'Birthday',
    })
    // Changed here: 3 → 4, kept until Send.
    expect(orderFromServer(detail({ guests: 5 }), [T2], { ...local, guests: 4 }).guests).toBe(4)
  })

  it('marks lines that go to no station as buffet lines', () => {
    const line = { ...detail().lines[0]!, station_id: null, status: 'pending', ticket: null }
    expect(orderFromServer(detail({ lines: [line] }), [T2]).lines[0]!.ticket).toBe('Buffet')
  })
})

describe('a table just seated', () => {
  it('is an empty order with the server number and guests', () => {
    const o = seatedOrder(
      {
        id: 'ORD2',
        number: 'A-0120',
        label: 'Table T2',
        order_type: 'dine_in',
        status: 'open',
        guests: 2,
        total: '0.00',
      },
      T2,
      1000,
    )
    expect(o).toMatchObject({ id: 'ORD2', no: 'A-0120', lines: [], guests: 2, tables: [T2], openedAt: 1000 })
  })
})
