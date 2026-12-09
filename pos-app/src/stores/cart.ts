/*
 * The order being taken on this terminal (spec §2; prototype S.orderType, S.activeId,
 * S.orders, snapshot/undo). Local working state: nothing here calls the server; Send,
 * Hold and Print bill (F5, F13, F10) save the order there.
 *
 * Every change is written to the terminal database (`cart`) at once, in order, so a
 * reload or power cut loses nothing (architecture-plan §3.3a). No PINs or approvals here.
 */
import { create } from 'zustand'
import { ulid } from 'ulid'
import { terminalDb } from '@/lib/db'
import type { OrderTypeCode } from '@/lib/settings'
import { toast } from '@/stores/toast'
import { useTerminal } from '@/stores/terminal'
import { goTo } from '@/app/navigate'
import { clearPick } from '@/features/tables/pick'
import {
  addLine,
  isSent,
  sentQuantity,
  type AddResult,
  type CartLine,
  type DraftOrder,
  type GuestDetails,
  type LineInput,
  type LineOption,
} from '@/features/orders/cartRules'
import { emptyGuest } from '@/features/orders/guest'
import { applySent, type SentOrder } from '@/features/orders/send'
import {
  changeCount,
  chooseSession,
  currentSession,
  emptyBuffet,
  removeCover,
  tapCover,
} from '@/features/orders/buffet'
import type { GuestKind, MenuIndex } from '@/features/menu/selectors'
import type { BuffetSession } from '@/features/menu/types'
import { SPLIT_ITEMS, SPLIT_REMOVED, type BillSplit } from '@/features/billing/split'

/** How long Undo works after a removal: orders.undo_seconds (prototype undo(): 6 s; 0 = no Undo). */
export const undoMs = (): number => (useTerminal.getState().settings?.int('orders.undo_seconds') ?? 6) * 1000

interface Saved {
  orderType: OrderTypeCode
  activeId: string | null
  orders: Record<string, DraftOrder>
}

interface UndoEntry {
  orderId: string
  lines: CartLine[]
  /** Buffet counters go back with the cover lines, so they never disagree. */
  buffet: DraftOrder['buffet']
  guests: number
  at: number
  /** Runs when Undo restores the lines: Clear on a table cancels the table's release (F6). */
  onUndo?: () => void
}

interface CartState extends Saved {
  hydrated: boolean
  /** The order whose Send is on its way: its Send button waits (no double send). */
  sending: string | null
  /** The line that just changed: it flashes and scrolls into view (n re-triggers it). */
  flash: { lineId: string; n: number } | null
  undo: UndoEntry | null
}

export const useCart = create<CartState>(() => ({
  hydrated: false,
  sending: null,
  orderType: 'dine_in',
  activeId: null,
  orders: {},
  flash: null,
  undo: null,
}))

const STATE_KEY = 'state'

/* Writes go one after another, so an older state never lands after a newer one. */
let writing: Promise<void> = Promise.resolve()
function persist(state: Saved): void {
  const snapshot: Saved = { orderType: state.orderType, activeId: state.activeId, orders: state.orders }
  writing = writing
    .then(() => terminalDb().put('cart', STATE_KEY, snapshot))
    .catch(() => {
      /* The database refused (storage full): the cart still works; the next change tries again. */
    })
}

useCart.subscribe((s, prev) => {
  if (!s.hydrated) return
  if (s.orders !== prev.orders || s.activeId !== prev.activeId || s.orderType !== prev.orderType) persist(s)
})

/** Loads the saved cart once (the order screen calls it). */
export async function hydrateCart(defaultType: OrderTypeCode): Promise<void> {
  if (useCart.getState().hydrated) return
  const saved = await terminalDb()
    .get<Saved>('cart', STATE_KEY)
    .catch(() => undefined)
  if (useCart.getState().hydrated) return
  // A dish tapped, or a table's order opened, while the saved cart was loading is kept on top of the saved orders.
  const now = useCart.getState()
  const tapped = now.activeId !== null || Object.values(now.orders).some((o) => o.lines.length > 0)
  useCart.setState({
    hydrated: true,
    orderType: tapped ? now.orderType : (saved?.orderType ?? defaultType),
    activeId: tapped ? now.activeId : (saved?.activeId ?? null),
    orders: { ...withGuest(saved?.orders), ...now.orders },
  })
}

/** Carts saved before F3 have no guest fields, and before F4 no buffet state: they load with empty ones. */
function withGuest(orders: Record<string, DraftOrder> | undefined): Record<string, DraftOrder> {
  const out: Record<string, DraftOrder> = {}
  for (const [id, o] of Object.entries(orders ?? {})) {
    out[id] = {
      ...o,
      customer: { ...emptyGuest(), ...o.customer },
      guests: o.guests ?? 0,
      buffet: o.buffet ?? (o.type === 'buffet' ? emptyBuffet() : null),
    }
  }
  return out
}

/** Resolves once every change so far is on disk (tests, and before a reload). */
export const cartSaved = (): Promise<void> => writing

export function activeOrder(
  s: Pick<CartState, 'orders' | 'activeId'> = useCart.getState(),
): DraftOrder | null {
  return (s.activeId && s.orders[s.activeId]) || null
}

/** Orders kept on this terminal that are not on screen: Open orders (F13) lists them. */
export function openOrderCount(s: Pick<CartState, 'orders' | 'activeId'>): number {
  return Object.values(s.orders).filter((o) => o.lines.length > 0 && o.id !== s.activeId).length
}

function emptyOrder(type: OrderTypeCode): DraftOrder {
  return {
    id: ulid(),
    type,
    no: null,
    lines: [],
    note: '',
    openedAt: Date.now(),
    discount: null,
    customer: emptyGuest(),
    guests: 0,
    buffet: type === 'buffet' ? emptyBuffet() : null,
  }
}

/** Use an empty draft of this type, or start one (prototype newDraft). */
function newDraft(s: CartState, type: OrderTypeCode): Partial<CartState> {
  const empty = Object.values(s.orders).find((o) => o.type === type && !o.lines.length)
  if (empty) return { activeId: empty.id }
  const o = emptyOrder(type)
  return { activeId: o.id, orders: { ...s.orders, [o.id]: o } }
}

function putOrder(s: CartState, order: DraftOrder): Partial<CartState> {
  return { orders: { ...s.orders, [order.id]: order } }
}

/**
 * Order-type tab (prototype otype): keep the order on screen when it is of that type,
 * else show an empty draft of it. Dine-in with Tables on shows no order until a table is picked.
 */
export function chooseOrderType(type: OrderTypeCode, tablesOn: boolean): void {
  useCart.setState((s) => {
    const cur = activeOrder(s)
    if (cur && cur.type === type) return { orderType: type }
    if (type === 'dine_in' && tablesOn) return { orderType: type, activeId: null }
    return { orderType: type, ...newDraft(s, type) }
  })
}

/**
 * Adds qty of a dish to the order on screen (prototype addAndShow): starts a draft when
 * there is none, flashes the line, and explains a new round when the dish was already sent.
 * The caller has checked Dine-in has a table.
 */
export function addToOrder(input: LineInput, qty: number, options: LineOption[] = [], note = ''): AddResult {
  let result: AddResult | null = null
  useCart.setState((s) => {
    let state: CartState = s
    if (!activeOrder(state)) state = { ...state, ...newDraft(state, s.orderType) }
    const order = activeOrder(state)
    if (!order) return {}
    result = addLine(order, input, qty, options, note, ulid)
    return {
      ...putOrder(state, result.order),
      activeId: order.id,
      flash: { lineId: result.line.id, n: (s.flash?.n ?? 0) + 1 },
    }
  })
  if (!result) throw new Error('No order to add to')
  const done: AddResult = result
  const sent = sentQuantity(done.order, input.itemId)
  if (done.created && sent)
    toast(`${input.name} × ${sent} already sent. Added × ${done.line.qty} as a new round.`)
  return done
}

/** Keeps the lines as they were, with the toast's Undo (prototype snapshot). */
function snapshot(order: DraftOrder, what: string, onUndo?: () => void): void {
  if (undoMs() <= 0) {
    toast(what)
    return
  }
  useCart.setState({
    undo: {
      orderId: order.id,
      lines: order.lines,
      buffet: order.buffet,
      guests: order.guests,
      at: Date.now(),
      ...(onUndo ? { onUndo } : {}),
    },
  })
  toast(what, { label: 'Undo', run: undoRemoval })
}

export function undoRemoval(): void {
  const u = useCart.getState().undo
  if (!u || Date.now() - u.at > undoMs()) {
    toast('Too late to undo.')
    return
  }
  u.onUndo?.()
  useCart.setState((s) => {
    const order = s.orders[u.orderId]
    if (!order) return { undo: null }
    // As the prototype's undo(): the restored order comes back on screen.
    return {
      ...putOrder(s, { ...order, lines: u.lines, buffet: u.buffet, guests: u.guests }),
      activeId: order.id,
      orderType: order.type,
      undo: null,
    }
  })
  if (useCart.getState().activeId === u.orderId) toast('Restored.')
}

function removeFrom(order: DraftOrder, line: CartLine): void {
  if (line.guestKind && order.buffet) {
    // A cover line: its counter goes to 0, with no Undo (prototype remove-line, station none).
    useCart.setState((s) => putOrder(s, removeCover(order, line)))
    toast(`${line.name} removed.`)
    return
  }
  if (line.ticket === null) snapshot(order, `${line.name} removed.`)
  useCart.setState((s) => putOrder(s, { ...order, lines: order.lines.filter((l) => l.id !== line.id) }))
  if (line.ticket !== null) toast(`${line.name} removed.`)
}

/** × on an unsent line. A sent line is a void: the screen asks a manager first (F9). */
export function removeLine(lineId: string): void {
  const order = activeOrder()
  const line = order?.lines.find((l) => l.id === lineId)
  if (!order || !line || isSent(line) || !splitGuard(order.id)) return
  removeFrom(useCart.getState().orders[order.id] ?? order, line)
}

/** − and + on an unsent line; − on 1 removes it with Undo. */
export function changeQty(lineId: string, delta: number): void {
  const order = activeOrder()
  const line = order?.lines.find((l) => l.id === lineId)
  if (!order || !line || line.ticket !== null || !splitGuard(order.id)) return
  const current = useCart.getState().orders[order.id] ?? order
  if (line.qty + delta <= 0) {
    removeFrom(current, line)
    return
  }
  const changed = { ...line, qty: Math.min(999, line.qty + delta) }
  useCart.setState((s) =>
    putOrder(s, { ...current, lines: current.lines.map((l) => (l.id === line.id ? changed : l)) }),
  )
}

/** Clear order: removes every unsent line, with Undo (spec §2.7). */
export function clearOrder(): void {
  const order = activeOrder()
  if (!order) return
  if (order.lines.length) snapshot(order, 'Order cleared.')
  useCart.setState((s) =>
    putOrder(s, {
      ...order,
      lines: order.lines.filter((l) => l.ticket !== null),
      discount: null,
      split: null,
    }),
  )
}

/* ---------- a table's order (spec §6, F6) ---------- */

/** A table's order opened on this terminal (seated, or loaded from the server): on screen now. */
export function openOrder(order: DraftOrder): void {
  useCart.setState((s) => ({ ...putOrder(s, order), activeId: order.id, orderType: order.type }))
}

/** The order moved to other tables (Move table, merge, separate). */
export function setOrderTables(orderId: string, tables: DraftOrder['tables']): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? putOrder(s, { ...order, tables }) : {}
  })
}

/** The order is no longer on this terminal: its table was released, or it was merged away. */
export function dropOrder(orderId: string): void {
  useCart.setState((s) => {
    if (!s.orders[orderId]) return {}
    const orders = { ...s.orders }
    delete orders[orderId]
    return { orders, activeId: s.activeId === orderId ? null : s.activeId }
  })
}

/**
 * Clear on a table's order with nothing sent (prototype clear): the dishes go, with Undo, and the
 * order leaves the screen. `release` frees the table; Undo before then calls `cancel` instead.
 */
export function clearForRelease(what: string, cancel: () => void): void {
  const order = activeOrder()
  if (!order) return
  snapshot(order, what, cancel)
  useCart.setState((s) => ({ ...putOrder(s, { ...order, lines: [], discount: null }), activeId: null }))
}

export function saveNote(text: string): void {
  const order = activeOrder()
  if (!order) return
  const note = text.trim()
  useCart.setState((s) => putOrder(s, { ...order, note }))
  toast(note ? 'Order note saved.' : 'Order note cleared.')
}

/* ---------- the context bar (spec §3, §3.1) ---------- */

type GuestText = Exclude<keyof GuestDetails, 'save'>

function changeGuest(change: (c: GuestDetails) => Partial<GuestDetails>): void {
  useCart.setState((s) => {
    const order = activeOrder(s)
    if (!order) return {}
    return putOrder(s, { ...order, customer: { ...order.customer, ...change(order.customer) } })
  })
}

/**
 * A field typed in the context bar; the cart title follows as the cashier types. A new phone
 * is a new guest: Save to guest list goes off, so one guest's OK never carries to another.
 */
export function setGuestField(field: GuestText, value: string): void {
  changeGuest(() => (field === 'phone' ? { phone: value, save: false } : { [field]: value }))
}

/** Save to guest list (only when the guest agrees). */
export function toggleSaveGuest(): void {
  changeGuest((c) => ({ save: !c.save }))
}

/** Use these details: the saved guest's name and address, and the chip on (prototype guest-use). */
export function applySavedGuest(guest: { name: string; address: string | null }): void {
  changeGuest(() => ({ name: guest.name, address: guest.address ?? '', save: true }))
}

/** Room service: the room to deliver to (prototype room-order; the rooms come with F12). */
export function chooseRoom(roomId: string): void {
  changeGuest(() => ({ room: roomId }))
}

/** Guests − / + (prototype guests: never below 1; the server allows up to 99). */
export function changeGuests(delta: number): void {
  useCart.setState((s) => {
    const order = activeOrder(s)
    if (!order) return {}
    return putOrder(s, { ...order, guests: Math.min(99, Math.max(1, order.guests + delta)) })
  })
}

/* ---------- buffet (spec §4) ---------- */

/** Adults / Children − and + (prototype bufcount). */
export function changeBuffetCount(
  index: MenuIndex,
  session: BuffetSession,
  kind: GuestKind,
  delta: number,
): void {
  const cur = activeOrder()
  if (cur && !splitGuard(cur.id)) return
  useCart.setState((s) => {
    const order = activeOrder(s)
    if (!order?.buffet) return {}
    return putOrder(s, changeCount(order, index, session, kind, delta, ulid))
  })
}

/** A session chip (prototype bufsession): the covers move to its dishes and prices. */
export function chooseBuffetSession(index: MenuIndex, session: BuffetSession): void {
  const cur = activeOrder()
  if (!cur?.buffet || !splitGuard(cur.id)) return
  const order = activeOrder() ?? cur
  useCart.setState((s) => putOrder(s, chooseSession(order, index, session, ulid)))
  toast(`${session.name} buffet prices applied.`)
}

/**
 * A cover card tapped on a buffet order raises that counter (prototype addItem's buffet
 * branch); a card of another session switches to it. False: not a buffet order, or not a
 * cover dish, so the caller adds it as an ordinary line.
 */
export function addBuffetCover(index: MenuIndex, itemId: string, qty: number, graceMinutes: number): boolean {
  if (!index.covers.has(itemId)) return false
  let state = useCart.getState()
  if (!activeOrder(state) && state.orderType === 'buffet') {
    useCart.setState(newDraft(state, 'buffet'))
    state = useCart.getState()
  }
  const order = activeOrder(state)
  if (!order?.buffet) return false
  const session = currentSession(order, index, new Date(), graceMinutes)
  const done = session ? tapCover(order, index, session, itemId, qty, ulid) : null
  if (!done) return false
  useCart.setState((s) => ({
    ...putOrder(s, done.order),
    flash: { lineId: done.line.id, n: (s.flash?.n ?? 0) + 1 },
  }))
  if (done.switched) toast(`${done.switched.name} buffet prices applied.`)
  return true
}

/* ---------- Send (spec §5) ---------- */

export function setSending(orderId: string | null): void {
  useCart.setState({ sending: orderId })
}

/** The server's answer to a Send: the order number and each line's ticket. */
export function applySentOrder(orderId: string, sent: SentOrder): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? putOrder(s, { ...applySent(order, sent), billedAt: null }) : {}
  })
}

export type AfterStep = 'stay' | 'clear' | 'tables'

/**
 * What the cart does after Send or Print bill (orders.after_send / after_bill; prototype
 * afterStep). The order stays open under Open orders. Returns the toast's extra sentence.
 * "tables" on a dine-in order with Tables on opens the floor plan.
 */
export function afterStep(orderId: string, step: AfterStep, tablesOn: boolean, label: string): string {
  const s = useCart.getState()
  const order = s.orders[orderId]
  if (step === 'stay' || !order || s.activeId !== orderId) return ''
  if (order.type === 'dine_in' && tablesOn) useCart.setState({ activeId: null })
  else useCart.setState((st) => newDraft(st, order.type))
  if (step === 'tables' && order.type === 'dine_in' && tablesOn) {
    clearPick()
    goTo('/tables')
  }
  return ` ${label} is under Open orders.`
}

/* ---------- line edit, discounts, voids (spec §9, F9) ---------- */

export interface LineEdit {
  qty: number
  note: string
  discountPercent: string
  discountApprovalId: string | null
}

/**
 * Apply on the line edit (prototype applyLine): an unsent line takes its quantity and note
 * (quantity 0 removes it); any line takes its discount. A sent line's discount reaches the
 * server first (F9 D2); the caller does that.
 */
export function editLine(orderId: string, lineId: string, edit: LineEdit): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    const line = order?.lines.find((l) => l.id === lineId)
    if (!order || !line) return {}
    const sent = line.ticket !== null
    if (!sent && edit.qty <= 0)
      return putOrder(s, { ...order, lines: order.lines.filter((l) => l !== line), split: null })
    const changed = {
      ...line,
      ...(sent ? {} : { qty: Math.min(999, edit.qty), note: edit.note.trim() }),
      discountPercent: edit.discountPercent,
      discountApprovalId: edit.discountApprovalId,
    }
    const discountChanged = changed.discountPercent !== line.discountPercent
    return putOrder(s, {
      ...order,
      lines: order.lines.map((l) => (l === line ? changed : l)),
      // A new discount changes every share: the split goes (prototype disc-apply).
      ...(discountChanged && !order.split?.locked ? { split: null } : {}),
    })
  })
}

/** The order discount (prototype disc-apply / disc-remove); null removes it. */
export function setOrderDiscount(orderId: string, discount: DraftOrder['discount']): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? putOrder(s, { ...order, discount, ...(order.split?.locked ? {} : { split: null }) }) : {}
  })
}

/** A sent line the server voided: it leaves the cart (prototype lineVoid). */
export function lineVoided(orderId: string, lineId: string): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? putOrder(s, { ...order, lines: order.lines.filter((l) => l.id !== lineId) }) : {}
  })
}

/**
 * The whole order voided (prototype void-do): it leaves this terminal. Dine-in with tables shows
 * no order; any other type opens a new empty order of the same type.
 */
export function orderVoided(orderId: string, tablesOn: boolean): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    if (!order) return {}
    const orders = { ...s.orders }
    delete orders[orderId]
    const rest = { ...s, orders }
    if (s.activeId !== orderId) return { orders }
    if (order.type === 'dine_in' && tablesOn) return { orders, activeId: null }
    return { orders, ...newDraft(rest, order.type) }
  })
}

/* ---------- payment, split bill, Print bill (spec §10, F10) ---------- */

/**
 * Before an item change (prototype splitGuard): a split with a part paid stops it; a split not
 * paid yet is removed, with a toast, and the change goes ahead.
 */
export function splitGuard(orderId: string): boolean {
  const order = useCart.getState().orders[orderId]
  if (!order?.split) return true
  if (order.split.locked || order.split.parts.some((p) => p.paid)) {
    toast(SPLIT_ITEMS)
    return false
  }
  useCart.setState((s) => putOrder(s, { ...order, split: null }))
  toast(SPLIT_REMOVED)
  return true
}

/** Split into n bills, or Undo split (null). */
export function setSplit(orderId: string, split: BillSplit | null): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? putOrder(s, { ...order, split }) : {}
  })
}

/** Print bill answered: the order shows "Bill printed at 20:14". */
export function markBillPrinted(orderId: string, at: number, no: string): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? putOrder(s, { ...order, billedAt: at, no: order.no ?? no }) : {}
  })
}

/**
 * A payment the server took. A split part: the parts as the server has them now, locked. The whole
 * bill: the order leaves this terminal (prototype pay-done): Dine-in with tables shows no order (or
 * the floor plan with orders.after_payment = tables); any other type opens a new empty order of the
 * same type.
 */
export function orderPaid(
  orderId: string,
  allPaid: boolean,
  split: BillSplit | null,
  after: 'clear' | 'tables',
  tablesOn: boolean,
): void {
  if (!allPaid) {
    setSplit(orderId, split)
    return
  }
  const order = useCart.getState().orders[orderId]
  orderVoided(orderId, tablesOn)
  if (after === 'tables' && order?.type === 'dine_in' && tablesOn) {
    clearPick()
    goTo('/tables')
  }
}

/** Take payment on a printed bill's order that is no longer on screen: bring it back first. */
export function showOrder(orderId: string): void {
  useCart.setState((s) => {
    const order = s.orders[orderId]
    return order ? { activeId: order.id, orderType: order.type } : {}
  })
}
