/*
 * Table reservations on the POS (spec §8; prototype RES_SLOTS, resConflict, resTablesFieldset,
 * resTablesProblem, resvHTML, resv-do, resDetailHTML, openOrdersHTML). Pure rules, so the dialogs
 * and the tests share them. The server checks all of them again (BookReservation); the POS only
 * mirrors them for instant feedback.
 */
import { compare, multiply } from '@/lib/money'
import { normalizePhone } from '@/features/orders/guest'
import type { Settings } from '@/lib/settings'
import { shapeNames } from './floor'
import type { TableRef } from './types'

/** GET /api/reservations (backend ReservationResource): a booking from today on. */
export interface Reservation {
  id: string
  number: string
  /** booked | seated | completed | cancelled | no_show */
  status: string
  /** Y-m-d */
  date: string
  /** H:i */
  time: string
  guests: number
  name: string
  phone: string
  guest_privacy: string
  note: string | null
  tables: Array<{ id: string; code: string; seats: number; shape: TableRef['shape'] }>
  advance: {
    id: string
    number: string
    amount: string
    method: string
    method_name: string
    status: string
  } | null
  booked_by: string
  booked_at: string
  seated_order_id: string | null
}

/** The advance receipt as the server prints it (backend AdvancePaper). */
export interface AdvancePaperData {
  number: string
  business: {
    name: string | null
    legal_name: string | null
    address: string | null
    phone: string | null
    tax_reg_no: string | null
    header_lines: string[]
    show_logo: boolean
  }
  /** [label, value]: Reservation, Guest, Phone, Date, Time, Guests, Table. */
  rows: Array<[string, string]>
  amount: string
  method: string
  note: string
  taken: string
}

/** The reservations.* settings (configuration-plan), read once per dialog. */
export interface ReserveRules {
  holdMinutes: number
  slots: string[]
  defaultTime: string
  maxGuests: number
  perGuest: string
  quickAmounts: string[]
}

export const minutesOf = (hhmm: string): number => {
  const [h = 0, m = 0] = hhmm.split(':').map(Number)
  return h * 60 + m
}

const pad2 = (n: number): string => String(n).padStart(2, '0')
const hhmm = (mins: number): string => `${pad2(Math.floor(mins / 60))}:${pad2(mins % 60)}`

/** Booking times from the first to the last slot, every slot_minutes (prototype RES_SLOTS). */
export function timeSlots(first: string, last: string, step: number): string[] {
  const out: string[] = []
  const end = minutesOf(last)
  for (let m = minutesOf(first); m <= end; m += Math.max(5, step)) out.push(hhmm(m))
  return out
}

export function reserveRules(settings: Settings | null): ReserveRules {
  if (!settings) {
    return {
      holdMinutes: 120,
      slots: timeSlots('11:00', '22:30', 30),
      defaultTime: '20:00',
      maxGuests: 30,
      perGuest: '1000.00',
      quickAmounts: ['5000.00', '10000.00'],
    }
  }
  const list = settings.get('reservations.advance_quick_amounts')
  return {
    holdMinutes: Math.round(Number(settings.string('reservations.hold_hours')) * 60),
    slots: timeSlots(
      settings.string('reservations.first_slot'),
      settings.string('reservations.last_slot'),
      settings.int('reservations.slot_minutes'),
    ),
    defaultTime: settings.string('reservations.default_time'),
    maxGuests: settings.int('reservations.max_guests'),
    perGuest: settings.string('reservations.advance_per_guest'),
    quickAmounts: Array.isArray(list) ? list.map(String) : [],
  }
}

/**
 * Is the table already held around this time by another booked reservation? A table is held
 * from hold_hours before to hold_hours after a booking (prototype resConflict; server
 * Reservations::clashing).
 */
export function clashes(
  tableId: string,
  date: string,
  time: string,
  reservations: Reservation[],
  holdMinutes: number,
  exceptId: string | null,
): boolean {
  const at = minutesOf(time)
  return reservations.some(
    (r) =>
      r.status === 'booked' &&
      r.id !== exceptId &&
      r.date === date &&
      r.tables.some((t) => t.id === tableId) &&
      Math.abs(minutesOf(r.time) - at) < holdMinutes,
  )
}

type Pickable = { id: string; code: string; seats: number; shape: TableRef['shape'] }

const seatsOf = (tables: Pickable[]): number => tables.reduce((n, t) => n + t.seats, 0)

/** "1 hour", "2 hours", "90 minutes": the legend's "Held 2 hours either side." */
export function holdLabel(minutes: number): string {
  if (minutes % 60) return `${minutes} minutes`
  const h = minutes / 60
  return `${h} hour${h === 1 ? '' : 's'}`
}

/**
 * The Tables legend (prototype resTablesFieldset): "T3 + T4, Round + Rectangle, seats 8",
 * "Seats 4, 6 guests: add a table" or "Tap a table below".
 */
export function seatNote(picked: Pickable[], guests: number): string {
  if (!picked.length) return 'Tap a table below.'
  const seats = seatsOf(picked)
  if (seats < guests) return `Seats ${seats}, ${guests} guests: add a table.`
  return `${picked.map((t) => t.code).join(' + ')}, ${shapeNames(picked)}, seats ${seats}`
}

/** The same table checks for a new booking and for Change tables (prototype resTablesProblem). */
export function tablesProblem(picked: Pickable[], guests: number, clash: (id: string) => boolean): string {
  if (!picked.length) return 'Choose a table.'
  const seats = seatsOf(picked)
  if (seats < guests) return `The selected tables seat ${seats}. Add a table for ${guests} guests.`
  if (picked.some((t) => clash(t.id))) return 'A selected table is already reserved around this time.'
  return ''
}

/** Guests first shown: the seats picked, at least 2, at most the most allowed (prototype resv-continue). */
export const defaultGuests = (seats: number, maxGuests: number): number =>
  Math.max(2, Math.min(seats || 2, maxGuests))

/** The advance first shown, and the first quick chip: advance_per_guest × guests. */
export const perGuestAdvance = (perGuest: string, guests: number): string => multiply(perGuest, guests)

/** Quick chips: the per-guest amount, then advance_quick_amounts, no repeats (prototype quick). */
export function advanceChips(perGuest: string, guests: number, quick: string[]): string[] {
  const out: string[] = []
  for (const v of [perGuestAdvance(perGuest, guests), ...quick]) {
    if (!out.some((o) => compare(o, v) === 0)) out.push(v)
  }
  return out
}

export interface ReserveForm {
  name: string
  phone: string
  date: string
  time: string
  guests: number
  /** Keyed advance, whole rupees as typed. */
  buf: string
}

/**
 * Take LKR x and reserve (prototype resv-do): the first problem, in the prototype's order, or ''.
 * `now` is the terminal's clock; a booking may start up to 30 minutes ago (late arrivals).
 */
export function reserveProblem(
  form: ReserveForm,
  tables: string,
  today: string,
  nowMinutes: number,
  countryCode: number,
): string {
  if (!form.name.trim()) return 'Enter the guest name.'
  if (!normalizePhone(form.phone, countryCode)) return 'Enter a phone number so the guest can be reached.'
  if (tables) return tables
  if (form.date === today && minutesOf(form.time) < nowMinutes - 30)
    return 'That time has already passed today.'
  if (!(Number(form.buf) > 0)) return 'Enter the advance amount.'
  return ''
}

/** "Wed 9 Dec" (prototype fmtDay). */
export function dayLabel(date: string): string {
  const [y, m, d] = date.split('-').map(Number)
  return new Date(y ?? 1970, (m ?? 1) - 1, d ?? 1).toLocaleDateString('en-GB', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
  })
}

/** "today" or "Wed 9 Dec": dialog subtitles. */
export const whenLabel = (date: string, today: string): string => (date === today ? 'today' : dayLabel(date))

/** The terminal's date as Y-m-d (prototype T0). */
export function isoDay(d: Date): string {
  return `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`
}

/** Booked reservations, soonest first (prototype upcomingRes). */
export const upcoming = (list: Reservation[]): Reservation[] =>
  list
    .filter((r) => r.status === 'booked')
    .sort((a, b) => `${a.date} ${a.time} ${a.number}`.localeCompare(`${b.date} ${b.time} ${b.number}`))

/** "T3 + T4, Round + Rectangle", or "No table yet" (prototype resDetailHTML). */
export const tablesLine = (r: Reservation): string =>
  r.tables.length ? `${r.tables.map((t) => t.code).join(' + ')}, ${shapeNames(r.tables)}` : 'No table yet'
