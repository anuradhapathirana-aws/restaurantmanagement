/*
 * Buffet orders (spec §4; prototype BUFFET, mkOrder's buffet, buffetSync, addItem's buffet
 * branch, bufcount, bufsession, remove-line). Pure functions over plain data, so the store,
 * the screen and the tests share them. The server writes the same cover lines at Send
 * (ApplyBuffetCovers, F5) and prices them again.
 */
import { priceFor, type GuestKind, type MenuIndex } from '@/features/menu/selectors'
import type { BuffetSession, MenuItem } from '@/features/menu/types'
import { lineInput } from './dishes'
import { BUFFET_TICKET, lineKey, type BuffetState, type CartLine, type DraftOrder } from './cartRules'

/** The counters run 0 to 99 (prototype bufcount; the server's ApplyBuffetCovers::MAX_GUESTS). */
export const MAX_BUFFET_GUESTS = 99

export const emptyBuffet = (): BuffetState => ({ sessionId: null, adults: 0, children: 0 })

const minutes = (hhmm: string): number => {
  const [h = 0, m = 0] = hhmm.split(':').map(Number)
  return h * 60 + m
}

/** "12:00 to 15:30" (the chip's tooltip). */
export const sessionHours = (s: BuffetSession): string => `${s.starts_at} to ${s.ends_at}`

/**
 * The session a new buffet order starts with (F4 decision D1): the one running now; else one
 * that ended less than graceMinutes ago (late tables still eat lunch); else the next to start
 * today; else the first of the day. With Lunch 12:00 to 15:30, Dinner 19:00 to 22:30 and 90
 * minutes, that switches at 17:00, as the prototype's "Lunch before 17:00".
 */
export function defaultSession(
  sessions: BuffetSession[],
  now: Date,
  graceMinutes: number,
): BuffetSession | null {
  const m = now.getHours() * 60 + now.getMinutes()
  const byStart = sessions.toSorted((a, b) => minutes(a.starts_at) - minutes(b.starts_at))
  return (
    sessions.find((s) => minutes(s.starts_at) <= m && m < minutes(s.ends_at)) ??
    sessions
      .filter((s) => minutes(s.ends_at) <= m && m < minutes(s.ends_at) + graceMinutes)
      .toSorted((a, b) => minutes(b.ends_at) - minutes(a.ends_at))[0] ??
    byStart.find((s) => minutes(s.starts_at) > m) ??
    byStart[0] ??
    null
  )
}

/** The order's session, or the default while the cashier hasn't changed anything. */
export function currentSession(
  order: DraftOrder,
  index: MenuIndex,
  now: Date,
  graceMinutes: number,
): BuffetSession | null {
  const id = order.buffet?.sessionId
  return (
    (id ? index.buffetSessions.find((s) => s.id === id) : undefined) ??
    defaultSession(index.buffetSessions, now, graceMinutes)
  )
}

/** The Buffet category the Buffet tab opens (prototype otype: S.cat = 'buf'). */
export function buffetCategory(index: MenuIndex): string | null {
  const first = index.buffetSessions[0]
  const cover =
    (first && index.byId.get(first.adult_item_id)) ?? index.menu.items.find((i) => i.kind === 'buffet_cover')
  return cover?.category_id ?? null
}

/** "LKR 3,500 adult, LKR 1,800 child": the session's Buffet prices. */
export function priceNote(index: MenuIndex, session: BuffetSession, money: (v: string) => string): string {
  const price = (id: string): string => {
    const item = index.byId.get(id)
    return money(item ? priceFor(item, 'buffet') : '0')
  }
  return `${price(session.adult_item_id)} adult, ${price(session.child_item_id)} child`
}

function coverLine(index: MenuIndex, item: MenuItem, kind: GuestKind, qty: number, id: string): CartLine {
  const input = lineInput(index, item, 'buffet')
  return {
    id,
    key: lineKey(item.id, [], ''),
    itemId: item.id,
    code: input.code,
    name: input.name,
    unit: input.price,
    qty,
    discountPercent: '0',
    options: [],
    note: '',
    stationId: null,
    ticket: BUFFET_TICKET,
    taxRateId: input.taxRateId,
    taxRate: input.taxRate,
    guestKind: kind,
  }
}

/**
 * Keeps the cover lines in step with the counters and the session (prototype buffetSync):
 * covers of other sessions go, a counter of 0 removes its line, and the covers sit at the
 * top, adults first. A line that stays keeps the price it was added at.
 */
export function syncCovers(
  order: DraftOrder,
  index: MenuIndex,
  session: BuffetSession,
  newId: () => string,
): DraftOrder {
  const b = order.buffet ?? emptyBuffet()
  const ids: Record<GuestKind, string> = { adult: session.adult_item_id, child: session.child_item_id }
  // A cover is a line made as one (guestKind), or any cover dish the menu knows: a cover of a
  // session switched off since is dropped too, so the guests are never charged twice.
  const others = order.lines.filter((l) => !l.guestKind && !index.covers.has(l.itemId))
  const covers: CartLine[] = []
  for (const [kind, n] of [
    ['adult', b.adults],
    ['child', b.children],
  ] as const) {
    if (!n) continue
    const existing = order.lines.find((l) => l.itemId === ids[kind])
    const item = index.byId.get(ids[kind])
    if (existing) covers.push({ ...existing, qty: n, guestKind: kind })
    else if (item) covers.push(coverLine(index, item, kind, n, newId()))
  }
  return { ...order, lines: [...covers, ...others], buffet: { ...b, sessionId: session.id } }
}

const withCount = (b: BuffetState, kind: GuestKind, n: number): BuffetState => {
  const v = Math.max(0, Math.min(MAX_BUFFET_GUESTS, n))
  return kind === 'adult' ? { ...b, adults: v } : { ...b, children: v }
}

/** Adults / Children − and + (prototype bufcount). */
export function changeCount(
  order: DraftOrder,
  index: MenuIndex,
  session: BuffetSession,
  kind: GuestKind,
  delta: number,
  newId: () => string,
): DraftOrder {
  const b = order.buffet ?? emptyBuffet()
  const next = withCount(b, kind, (kind === 'adult' ? b.adults : b.children) + delta)
  return syncCovers({ ...order, buffet: next, guests: next.adults + next.children }, index, session, newId)
}

/** A session chip (prototype bufsession). */
export function chooseSession(
  order: DraftOrder,
  index: MenuIndex,
  session: BuffetSession,
  newId: () => string,
): DraftOrder {
  return syncCovers(order, index, session, newId)
}

/**
 * A cover card on a buffet order raises that counter, like + (prototype addItem). A card of
 * another session switches the order to it: `switched` is then that session.
 */
export function tapCover(
  order: DraftOrder,
  index: MenuIndex,
  current: BuffetSession,
  itemId: string,
  qty: number,
  newId: () => string,
): { order: DraftOrder; line: CartLine; switched: BuffetSession | null } | null {
  const cover = index.covers.get(itemId)
  if (!cover) return null
  const switched = cover.session.id === current.id ? null : cover.session
  const b = order.buffet ?? emptyBuffet()
  const n = (cover.kind === 'adult' ? b.adults : b.children) + qty
  const next = withCount(b, cover.kind, n)
  const synced = syncCovers(
    { ...order, buffet: next, guests: next.adults + next.children },
    index,
    cover.session,
    newId,
  )
  const line = synced.lines.find((l) => l.itemId === itemId)
  return line ? { order: synced, line, switched } : null
}

/** × on a cover line (prototype remove-line, station none): its counter goes to 0. */
export function removeCover(order: DraftOrder, line: CartLine): DraftOrder {
  const lines = order.lines.filter((l) => l.id !== line.id)
  if (!order.buffet || !line.guestKind) return { ...order, lines }
  const b = withCount(order.buffet, line.guestKind, 0)
  return { ...order, lines, buffet: b, guests: b.adults + b.children }
}
