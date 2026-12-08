/*
 * Spec §9: the cashier discount limit (prototype discOver, dkey) and the cart's line edit and
 * void rules (prototype applyLine, lineVoid, void-do). The server checks the limit again
 * (backend DiscountAndVoidTest has the same cases).
 */
import { beforeEach, describe, expect, it } from 'vitest'
import {
  activeOrder,
  editLine,
  hydrateCart,
  lineVoided,
  openOrder,
  orderVoided,
  setOrderDiscount,
  useCart,
} from '@/stores/cart'
import type { CartLine, DraftOrder, Totals } from '@/features/orders/cartRules'
import { emptyGuest } from '@/features/orders/guest'
import { discountBase, discountMax, isOverLimit } from './discount'

describe('cashier limit (prototype discOver)', () => {
  it.each<[string, string, boolean]>([
    ['10', '1300.00', false],
    ['10.5', '1300.00', true],
    ['0', '1300.00', false],
  ])('percent %s%% of %s is over 10%%: %s', (value, base, over) => {
    expect(isOverLimit('percent', value, base, '10')).toBe(over)
  })

  it('compares an amount with the limit share of what is left after line discounts', () => {
    expect(isOverLimit('amount', '130', '1300.00', '10')).toBe(false)
    expect(isOverLimit('amount', '131', '1300.00', '10')).toBe(true)
  })

  it('works the order discount on the subtotal less line discounts', () => {
    expect(discountBase({ subtotal: '1300.00', lineDiscountTotal: '90.00' } as Totals)).toBe('1210.00')
  })

  it('lets the keypad go to 100% or the whole LKR left (prototype dkey)', () => {
    expect(discountMax('percent', '1210.00')).toBe(100)
    expect(discountMax('amount', '1210.75')).toBe(1210)
  })
})

const line = (id: string, extra: Partial<CartLine> = {}): CartLine => ({
  id,
  key: id,
  itemId: `dish-${id}`,
  code: '104',
  name: 'Egg Hoppers',
  unit: '450.00',
  qty: 2,
  discountPercent: '0',
  options: [],
  note: '',
  stationId: 'kitchen',
  ticket: null,
  taxRateId: 'vat',
  taxRate: '18.00',
  ...extra,
})

const draft = (extra: Partial<DraftOrder> = {}): DraftOrder => ({
  id: 'o1',
  type: 'takeaway',
  no: null,
  lines: [line('a'), line('b', { ticket: 'KOT-0038' })],
  note: '',
  openedAt: 0,
  discount: null,
  customer: emptyGuest(),
  guests: 0,
  buffet: null,
  ...extra,
})

describe('line edit and voids (cart store)', () => {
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

  const lineOf = (id: string) => activeOrder()?.lines.find((l) => l.id === id)

  it('changes an unsent line quantity, note and discount, with its approval', () => {
    editLine('o1', 'a', { qty: 3, note: ' no chili ', discountPercent: '20', discountApprovalId: 'APR-1' })
    expect(lineOf('a')).toMatchObject({
      qty: 3,
      note: 'no chili',
      discountPercent: '20',
      discountApprovalId: 'APR-1',
    })
  })

  it('removes an unsent line at quantity 0', () => {
    editLine('o1', 'a', { qty: 0, note: '', discountPercent: '0', discountApprovalId: null })
    expect(lineOf('a')).toBeUndefined()
  })

  it('changes only the discount of a sent line', () => {
    editLine('o1', 'b', { qty: 9, note: 'late', discountPercent: '5', discountApprovalId: null })
    expect(lineOf('b')).toMatchObject({ qty: 2, note: '', discountPercent: '5' })
  })

  it('keeps the order discount with its reason and approval, and removes it', () => {
    setOrderDiscount('o1', { type: 'percent', value: '25', reasonId: 'r1', approvalId: 'APR-2' })
    expect(activeOrder()?.discount).toEqual({
      type: 'percent',
      value: '25',
      reasonId: 'r1',
      approvalId: 'APR-2',
    })
    setOrderDiscount('o1', null)
    expect(activeOrder()?.discount).toBeNull()
  })

  it('drops a voided line from the cart', () => {
    lineVoided('o1', 'b')
    expect(activeOrder()?.lines.map((l) => l.id)).toEqual(['a'])
  })

  it('opens a new empty order of the same type after a void', () => {
    orderVoided('o1', true)
    const next = activeOrder()
    expect(useCart.getState().orders.o1).toBeUndefined()
    expect(next).toMatchObject({ type: 'takeaway', lines: [] })
  })

  it('shows no order after voiding a dine-in order with tables on', () => {
    openOrder(draft({ id: 'o2', type: 'dine_in' }))
    orderVoided('o2', true)
    expect(useCart.getState().activeId).toBeNull()
  })
})
