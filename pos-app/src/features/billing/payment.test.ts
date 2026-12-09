/*
 * Spec §10: the payment dialog's rules (prototype payHTML, tender-add, pay-done), the split bill's
 * shares (prototype splitParts, billSplitHTML) and the cart's split guard (prototype splitGuard).
 * The server checks the same rules again (backend PaymentTest).
 */
import { beforeEach, describe, expect, it } from 'vitest'
import { compare } from '@/lib/money'
import { activeOrder, hydrateCart, openOrder, orderPaid, setSplit, splitGuard, useCart } from '@/stores/cart'
import type { CartLine, DraftOrder } from '@/features/orders/cartRules'
import { emptyGuest } from '@/features/orders/guest'
import {
  addAmount,
  canAdd,
  canComplete,
  finalTenders,
  leftToPay,
  paidBy,
  quickAmounts,
  type PayMethod,
  type Tender,
} from './payment'
import {
  defaultGuests,
  hasEmptyGuest,
  nextPart,
  partsFrom,
  splitAmounts,
  trimAssign,
  unassignedCount,
  unassignedText,
  type BillSplit,
} from './split'

const cash: PayMethod = {
  code: 'cash',
  name: 'Cash',
  kind: 'cash',
  reference_label: null,
  allows_change: true,
}
const visa: PayMethod = {
  code: 'visa',
  name: 'Visa',
  kind: 'card',
  reference_label: null,
  allows_change: false,
}
const methods = [cash, visa]
const tender = (m: PayMethod, amount: string): Tender => ({
  method: m.code,
  name: m.name,
  amount,
  reference: '',
})
const same = (a: string, b: string) => compare(a, b) === 0

describe('take payment (prototype payHTML)', () => {
  it('shows what is left, and change once cash is over', () => {
    expect(same(leftToPay('2500.00', [], methods), '2500')).toBe(true)
    expect(same(leftToPay('2500.00', [tender(visa, '1000.00')], methods), '1500')).toBe(true)
    expect(same(leftToPay('2500.00', [tender(cash, '3000')], methods), '-500')).toBe(true)
  })

  it('offers Exact, the next 1,000 and 5,000 and 20,000, without repeats', () => {
    expect(quickAmounts('2360.50').map(Number)).toEqual([2360.5, 3000, 5000, 20000])
    expect(quickAmounts('3000.00').map(Number)).toEqual([3000, 5000, 20000])
  })

  it('lets only cash be more than what is left', () => {
    expect(addAmount('5000', '2500.00', cash)).toBe('5000')
    expect(addAmount('5000', '2500.00', visa)).toBe('2500.00')
    expect(canAdd('0.00', '100', cash)).toBe(false)
    expect(canAdd('2500.00', '0', cash)).toBe(false)
  })

  it('turns Complete payment on once the entry covers what is left', () => {
    expect(canComplete('2500.00', '2000', cash)).toBe(false)
    expect(canComplete('2500.00', '2500.00', visa)).toBe(true)
    expect(canComplete('0.00', '0', cash)).toBe(true)
  })

  it('pays the full amount with the chosen method when nothing was added', () => {
    expect(finalTenders([], '2500.00', '2500.00', visa, 'ref')).toEqual([
      { method: 'visa', name: 'Visa', amount: '2500.00', reference: 'ref' },
    ])
  })

  it('adds the entry that pays the rest, and keeps tenders that already cover it', () => {
    const one = [tender(visa, '1000.00')]
    expect(finalTenders(one, '1500.00', '2000', cash, '')).toHaveLength(2)
    expect(finalTenders(one, '1500.00', '1000', cash, '')).toEqual(one)
    const paid = [tender(cash, '3000')]
    expect(finalTenders(paid, '-500.00', '0', cash, '')).toEqual(paid)
  })

  it('rounds only what cash covers, once cash is in play (cash_only rounding)', () => {
    const r = { step: 10, down: false }
    expect(same(leftToPay('2363.40', [], methods, r, false), '2363.40')).toBe(true)
    expect(same(leftToPay('2363.40', [], methods, r, true), '2360')).toBe(true)
    expect(same(leftToPay('2363.40', [tender(visa, '363.40')], methods, r, true), '2000')).toBe(true)
  })

  it('says how it was paid (prototype how)', () => {
    expect(paidBy(['Cash', 'Visa'])).toBe('Paid by cash and visa')
  })
})

const line = (id: string, unit: string, qty: number): CartLine => ({
  id,
  key: id,
  itemId: `dish-${id}`,
  code: '104',
  name: `Dish ${id}`,
  unit,
  qty,
  discountPercent: '0',
  options: [],
  note: '',
  stationId: 'kitchen',
  ticket: 'KOT-0038',
  taxRateId: 'vat',
  taxRate: '18.00',
})

describe('split the bill (prototype splitParts)', () => {
  const lines = [line('a', '450.00', 2), line('b', '300.00', 1)]

  it('floors each equal share to the cent; the last guest takes the rest', () => {
    expect(splitAmounts('equal', 3, '1000.00', lines, {})).toEqual(['333.33', '333.33', '333.34'])
  })

  it('waits for every item to have a guest', () => {
    expect(splitAmounts('by_item', 2, '1416.00', lines, { a: 0 })).toBeNull()
    expect(unassignedCount(lines, { a: 0 })).toBe(1)
    expect(unassignedText(1)).toBe('1 item not given to a guest yet.')
    expect(unassignedText(2)).toBe('2 items not given to a guest yet.')
  })

  it('shares service and tax in proportion to each guest’s items', () => {
    const parts = splitAmounts('by_item', 2, '1416.00', lines, { a: 0, b: 1 })
    expect(parts?.map(Number)).toEqual([1062, 354])
  })

  it('finds a guest with no item, and drops guests above the count', () => {
    expect(hasEmptyGuest(3, lines, { a: 0, b: 1 })).toBe(true)
    expect(hasEmptyGuest(2, lines, { a: 0, b: 1 })).toBe(false)
    expect(trimAssign({ a: 0, b: 2 }, 2)).toEqual({ a: 0 })
  })

  it('starts at the order’s guests, from 2 to 8', () => {
    expect(defaultGuests(0)).toBe(2)
    expect(defaultGuests(5)).toBe(5)
    expect(defaultGuests(12)).toBe(8)
  })

  it('pays the parts in order', () => {
    const parts = partsFrom(['500.00', '500.00'])
    expect(parts[0]).toEqual({ part: 1, label: 'Guest 1', amount: '500.00', paid: false })
    const split: BillSplit = {
      mode: 'equal',
      guests: 2,
      assign: {},
      parts: [{ ...parts[0]!, paid: true }, parts[1]!],
      locked: true,
    }
    expect(nextPart(split)?.label).toBe('Guest 2')
  })
})

const draft = (extra: Partial<DraftOrder> = {}): DraftOrder => ({
  id: 'o1',
  type: 'takeaway',
  no: 'ORD-0042',
  lines: [line('a', '450.00', 2)],
  note: '',
  openedAt: 0,
  discount: null,
  customer: emptyGuest(),
  guests: 2,
  buffet: null,
  ...extra,
})

describe('a split bill on the cart (prototype splitGuard, pay-done)', () => {
  beforeEach(async () => {
    useCart.setState({
      hydrated: false,
      orderType: 'takeaway',
      activeId: null,
      orders: {},
      flash: null,
      undo: null,
    })
    await hydrateCart('takeaway')
    openOrder(draft())
  })

  const unlocked = (): BillSplit => ({
    mode: 'equal',
    guests: 2,
    assign: {},
    parts: partsFrom(['531.00', '531.00']),
    locked: false,
  })

  it('removes a split not paid yet when the items change', () => {
    setSplit('o1', unlocked())
    expect(splitGuard('o1')).toBe(true)
    expect(activeOrder()?.split).toBeNull()
  })

  it('stops item changes once a part is paid', () => {
    const split = unlocked()
    setSplit('o1', { ...split, locked: true, parts: [{ ...split.parts[0]!, paid: true }, split.parts[1]!] })
    expect(splitGuard('o1')).toBe(false)
    expect(activeOrder()?.split?.locked).toBe(true)
  })

  it('keeps the order with its locked split after one part is paid', () => {
    const split = unlocked()
    const saved = { ...split, locked: true, parts: [{ ...split.parts[0]!, paid: true }, split.parts[1]!] }
    orderPaid('o1', false, saved, 'clear', true)
    expect(useCart.getState().orders.o1?.split).toEqual(saved)
  })

  it('takes the order off the terminal and opens a new one once all is paid', () => {
    orderPaid('o1', true, null, 'clear', true)
    expect(useCart.getState().orders.o1).toBeUndefined()
    expect(activeOrder()).toMatchObject({ type: 'takeaway', lines: [] })
  })
})
