/*
 * Guest details and the cart title (spec §3, §3.1; prototype orderLabelRaw, phoneKey,
 * guestExtraHTML, guestProblem). The server checks the same rules at Send
 * (OrderGuestRules, F5); the POS copies them only for instant feedback.
 */
import type { OrderTypeCode } from '@/lib/settings'
import type { DraftOrder, GuestDetails } from './cartRules'

export const emptyGuest = (): GuestDetails => ({
  name: '',
  phone: '',
  address: '',
  ref: '',
  time: '',
  room: '',
  save: false,
})

/** The fewest digits after this country's code (backend PhoneNumber::MIN_DIGITS). */
export const PHONE_MIN_DIGITS = 9
/** The fewest digits of a foreign number typed with + or 00 (PhoneNumber::MIN_FOREIGN_DIGITS). */
const PHONE_MIN_FOREIGN_DIGITS = 8
const PHONE_MAX_DIGITS = 15

/** privacy.phone_country_code, sent with the terminal's settings. */
export const DEFAULT_COUNTRY_CODE = 94

const NON_DIGITS = /\D/g
const PICKUP_TIME = /^([01]?\d|2[0-3]):[0-5]\d$/

/**
 * The backend's PhoneNumber::normalize, step for step: "077 123 4567" → "+94771234567";
 * '' when it can't be a phone number. The chip, the Send check and the lookup all use it,
 * so the POS never accepts a number the server refuses.
 */
export function normalizePhone(raw: string, countryCode: number): string {
  const typed = raw.trim()
  const digits = typed.replace(NON_DIGITS, '')
  const code = String(countryCode)
  let intl: string
  if (typed.startsWith('+')) intl = digits
  else if (digits.startsWith('00')) intl = digits.slice(2)
  else if (digits.startsWith('0')) intl = code + digits.slice(1)
  else if (digits.length > PHONE_MIN_DIGITS && digits.startsWith(code)) intl = digits
  else intl = code + digits
  if (intl.length > PHONE_MAX_DIGITS) return ''
  const short = intl.startsWith(code)
    ? intl.length - code.length < PHONE_MIN_DIGITS
    : intl.length < PHONE_MIN_FOREIGN_DIGITS
  return short ? '' : `+${intl}`
}

/** The types whose bar offers Save to guest list and the saved-guest hint. */
export const PERSONAL_TYPES: ReadonlySet<OrderTypeCode> = new Set(['takeaway', 'pickup', 'delivery'])

/** Save to guest list needs a name and a phone (the chip is disabled without them). */
export const canSaveGuest = (c: GuestDetails, countryCode: number): boolean =>
  !!(c.name.trim() && normalizePhone(c.phone, countryCode))

/** What the server will refuse at Send, word for word (spec §3.1); '' when the details are fine. */
export function guestProblem(order: Pick<DraftOrder, 'type' | 'customer'>, countryCode: number): string {
  const c = order.customer
  if (order.type === 'delivery' && (!normalizePhone(c.phone, countryCode) || !c.address.trim()))
    return 'Enter a phone number and address for the rider.'
  if (order.type === 'pickme' && !c.ref.trim()) return 'Enter the PickMe order no.'
  if (order.type === 'ubereats' && !c.ref.trim()) return 'Enter the Uber Eats order no.'
  if (order.type === 'pickup' && c.time.trim() && !PICKUP_TIME.test(c.time.trim()))
    return 'Enter the pickup time as hours and minutes, e.g. 20:15.'
  return ''
}

export interface LabelContext {
  /** The tab's label from the outlet's order types ("Takeaway"). */
  typeLabel: string
  tablesOn: boolean
  /** Room service: "Room 201, S. Fernando" once the room is picked (F12). */
  roomLabel?: string | null
  /** Buffet: the session's name, "Lunch". */
  buffetSession?: string | null
}

/**
 * The cart title (prototype orderLabelRaw): "Takeaway Kasun", "Pickup Kasun at 20:15",
 * "PickMe PM-58213", "Lunch buffet". With no name it shows the order no. once saved (F2 decision D1).
 */
export function orderLabel(order: DraftOrder, ctx: LabelContext): string {
  const c = order.customer
  const no = order.no ?? ''
  const nameOrNo = c.name.trim() || no
  const label = (() => {
    switch (order.type) {
      case 'dine_in':
        // Dine-in with tables shows the table, "Table T7 + T8" (F6); without, the typed table no. or name.
        if (order.tables?.length) return `Table ${order.tables.map((t) => t.code).join(' + ')}`
        return ctx.tablesOn ? ctx.typeLabel : `${ctx.typeLabel} ${nameOrNo}`
      case 'buffet':
        return ctx.buffetSession ? `${ctx.buffetSession} buffet ${nameOrNo}` : `${ctx.typeLabel} ${nameOrNo}`
      case 'pickup':
        return `${ctx.typeLabel} ${nameOrNo}${c.time.trim() ? ` at ${c.time.trim()}` : ''}`
      case 'room_service':
        return ctx.roomLabel ?? ctx.typeLabel
      case 'pickme':
      case 'ubereats':
        return `${ctx.typeLabel} ${c.ref.trim() || no}`
      default:
        return `${ctx.typeLabel} ${nameOrNo}`
    }
  })()
  return label.trimEnd()
}
