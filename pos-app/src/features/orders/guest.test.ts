/*
 * Spec §3 and §3.1: the cart title per type (prototype orderLabelRaw) and the guest rules the
 * server checks at Send (backend OrderGuestRulesTest has the same cases).
 */
import { beforeEach, describe, expect, it } from 'vitest'
import {
  activeOrder,
  applySavedGuest,
  changeGuests,
  chooseOrderType,
  hydrateCart,
  setGuestField,
  toggleSaveGuest,
  useCart,
} from '@/stores/cart'
import type { DraftOrder, GuestDetails } from './cartRules'
import { canSaveGuest, emptyGuest, guestProblem, normalizePhone, orderLabel } from './guest'
import type { OrderTypeCode } from '@/lib/settings'

const order = (
  type: OrderTypeCode,
  customer: Partial<GuestDetails> = {},
  no: string | null = null,
): DraftOrder => ({
  id: 'o1',
  type,
  no,
  lines: [],
  note: '',
  openedAt: 0,
  discount: null,
  customer: { ...emptyGuest(), ...customer },
  guests: 0,
  buffet: null,
})

const LABELS: Record<OrderTypeCode, string> = {
  dine_in: 'Dine-in',
  buffet: 'Buffet',
  takeaway: 'Takeaway',
  pickup: 'Pickup',
  delivery: 'Delivery',
  pickme: 'PickMe',
  ubereats: 'Uber Eats',
  room_service: 'Room service',
}
const title = (o: DraftOrder, tablesOn = true) => orderLabel(o, { typeLabel: LABELS[o.type], tablesOn })

describe('cart title (prototype orderLabelRaw)', () => {
  it.each<[DraftOrder, string]>([
    [order('takeaway'), 'Takeaway'],
    [order('takeaway', { name: 'Kasun' }), 'Takeaway Kasun'],
    [order('takeaway', {}, 'A-0131'), 'Takeaway A-0131'],
    [order('pickup', { name: 'Kasun', time: '20:15' }), 'Pickup Kasun at 20:15'],
    [order('pickup', { time: '20:15' }), 'Pickup  at 20:15'],
    [order('delivery', { name: 'Dilani' }), 'Delivery Dilani'],
    [order('pickme', { ref: 'PM-58213', name: 'Rider pickup' }), 'PickMe PM-58213'],
    [order('ubereats', { ref: 'UE-7F3K' }), 'Uber Eats UE-7F3K'],
    [order('room_service'), 'Room service'],
    [order('dine_in', { name: '5' }), 'Dine-in'],
  ])('%#: %o → %s', (o, expected) => {
    expect(title(o)).toBe(expected)
  })

  it('shows the typed table no. or name on Dine-in without tables', () => {
    expect(title(order('dine_in', { name: '5' }), false)).toBe('Dine-in 5')
    expect(title(order('dine_in'), false)).toBe('Dine-in')
  })

  it('shows the picked room for Room service', () => {
    expect(
      orderLabel(order('room_service'), {
        typeLabel: 'Room service',
        tablesOn: true,
        roomLabel: 'Room 201, S. Fernando',
      }),
    ).toBe('Room 201, S. Fernando')
  })
})

describe('guest rules (spec §3.1)', () => {
  // The same cases as the backend's PhoneNumberTest: the POS must agree with the server.
  it.each<[string, string]>([
    ['077 123 4567', '+94771234567'],
    ['0771234567', '+94771234567'],
    ['+94 77 123 4567', '+94771234567'],
    ['0094771234567', '+94771234567'],
    ['94771234567', '+94771234567'],
    ['771234567', '+94771234567'],
    ['(077) 123-4567', '+94771234567'],
    ['+44 20 7946 0958', '+442079460958'],
    ['+960 777 1234', '+9607771234'],
    ['00960 777 1234', '+9607771234'],
    ['+94 1234567', ''],
    ['+44 1234', ''],
    ['077 123 45', ''],
    ['', ''],
    ['call me', ''],
    ['+1234567890123456', ''],
  ])('normalises %s as the server does', (typed, expected) => {
    expect(normalizePhone(typed, 94)).toBe(expected)
  })

  it('uses the country code it is given', () => {
    expect(normalizePhone('020 7946 0958', 44)).toBe('+442079460958')
  })

  it('saves a guest only with a name and a phone the server accepts', () => {
    expect(canSaveGuest({ ...emptyGuest(), name: 'Kasun', phone: '0771234567' }, 94)).toBe(true)
    expect(canSaveGuest({ ...emptyGuest(), name: ' ', phone: '0771234567' }, 94)).toBe(false)
    expect(canSaveGuest({ ...emptyGuest(), name: 'Kasun', phone: '0771' }, 94)).toBe(false)
    expect(canSaveGuest({ ...emptyGuest(), name: 'Kasun', phone: '+94 1234567' }, 94)).toBe(false)
  })

  it.each<[DraftOrder, string]>([
    [order('delivery'), 'Enter a phone number and address for the rider.'],
    [order('delivery', { phone: '0771234567' }), 'Enter a phone number and address for the rider.'],
    [
      order('delivery', { phone: '0771', address: 'Galle Road' }),
      'Enter a phone number and address for the rider.',
    ],
    [order('delivery', { phone: '0771234567', address: 'Galle Road' }), ''],
    [order('pickme'), 'Enter the PickMe order no.'],
    [order('ubereats', { name: 'Rider pickup' }), 'Enter the Uber Eats order no.'],
    [order('pickme', { ref: 'PM-1' }), ''],
    [order('pickup', { time: '25:00' }), 'Enter the pickup time as hours and minutes, e.g. 20:15.'],
    [order('pickup', { time: '7:05' }), ''],
    [order('pickup'), ''],
    [order('takeaway'), ''],
  ])('%#: blocks Send with the server message', (o, problem) => {
    expect(guestProblem(o, 94)).toBe(problem)
  })
})

describe('context bar actions (cart store)', () => {
  beforeEach(async () => {
    useCart.setState({
      hydrated: false,
      orderType: 'dine_in',
      activeId: null,
      orders: {},
      flash: null,
      undo: null,
    })
    await hydrateCart('takeaway')
  })

  it('keeps each order type its own details when switching tabs', () => {
    chooseOrderType('takeaway', true)
    setGuestField('name', 'Kasun')
    chooseOrderType('delivery', true)
    expect(activeOrder()?.customer.name).toBe('')
    setGuestField('address', 'No. 12, Galle Road')
    chooseOrderType('takeaway', true)
    expect(activeOrder()?.customer).toMatchObject({ name: 'Kasun', address: '' })
  })

  it('fills the saved guest and turns Save to guest list on', () => {
    chooseOrderType('takeaway', true)
    setGuestField('phone', '0771234567')
    applySavedGuest({ name: 'Kasun Perera', address: null })
    expect(activeOrder()?.customer).toMatchObject({ name: 'Kasun Perera', address: '', save: true })
    toggleSaveGuest()
    expect(activeOrder()?.customer.save).toBe(false)
  })

  it('turns Save to guest list off when the phone changes: a new number is a new guest', () => {
    chooseOrderType('takeaway', true)
    setGuestField('name', 'Kasun')
    setGuestField('phone', '0771234567')
    toggleSaveGuest()
    setGuestField('name', 'Kasun P')
    expect(activeOrder()?.customer.save).toBe(true)
    setGuestField('phone', '0779999999')
    expect(activeOrder()?.customer.save).toBe(false)
  })

  it('never takes the guests below 1 or above 99', () => {
    chooseOrderType('dine_in', false)
    changeGuests(-1)
    expect(activeOrder()?.guests).toBe(1)
    for (let i = 0; i < 120; i++) changeGuests(1)
    expect(activeOrder()?.guests).toBe(99)
  })
})
