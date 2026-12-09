/*
 * A table's order in the cart (F6 D3, D4). Tapping an occupied table loads the order as the
 * server has it (GET orders/{id}), so any terminal can carry on with it. When this terminal
 * already holds a copy, what was done here and not sent yet stays: unsent dishes, and the
 * guests and note when they were changed here since the server last had them.
 */
import { add } from '@/lib/money'
import {
  BUFFET_TICKET,
  lineKey,
  type CartLine,
  type DraftOrder,
  type TableRef,
} from '@/features/orders/cartRules'
import { emptyGuest } from '@/features/orders/guest'
import type { OrderDetail, SeatedOrder } from './types'

/** The server's lines as cart lines: sent ones with their ticket, no-station ones as "Buffet". */
function serverLines(detail: OrderDetail): CartLine[] {
  return detail.lines.map((l) => {
    const options = l.modifiers.map((m) => ({ id: m.id, name: m.name, delta: m.price_delta }))
    const note = l.note ?? ''
    const ticket =
      l.status === 'sent' ? (l.ticket ?? BUFFET_TICKET) : l.station_id === null ? BUFFET_TICKET : null
    return {
      id: l.id,
      key: lineKey(l.menu_item_id, options, note),
      itemId: l.menu_item_id,
      code: l.code,
      name: l.name,
      unit: add(l.unit_price, ...options.map((o) => o.delta)),
      qty: l.quantity,
      discountPercent: l.discount_percent,
      options,
      note,
      stationId: l.station_id,
      ticket,
      taxRateId: l.tax_rate_id,
      taxRate: l.tax_rate,
      ...(l.guest_kind ? { guestKind: l.guest_kind } : {}),
    }
  })
}

/** A changed value is kept only when it was changed here since the server last had it. */
const keepLocal = <T>(local: T | undefined, base: T | undefined, server: T): T =>
  local !== undefined && base !== undefined && local !== base ? local : server

export function orderFromServer(detail: OrderDetail, tables: TableRef[], local?: DraftOrder): DraftOrder {
  const lines = serverLines(detail)
  const onServer = new Set(lines.map((l) => l.id))
  const unsentHere = (local?.lines ?? []).filter((l) => l.ticket === null && !onServer.has(l.id))
  const note = detail.note ?? ''
  return {
    id: detail.id,
    type: 'dine_in',
    no: detail.number,
    lines: [...lines, ...unsentHere],
    note: keepLocal(local?.note, local?.base?.note, note),
    openedAt: detail.opened_at ? Date.parse(detail.opened_at) : (local?.openedAt ?? Date.now()),
    // Saved on the server as soon as it is given (F9 D2), so the server's discount wins.
    discount: detail.discount
      ? { type: detail.discount.type, value: detail.discount.value, reasonId: detail.discount.reason_id }
      : null,
    customer: { ...emptyGuest(), name: detail.customer_name ?? '' },
    guests: keepLocal(local?.guests, local?.base?.guests, detail.guests),
    buffet: null,
    tables: tables.length ? tables : (local?.tables ?? []),
    base: { guests: detail.guests, note },
    billedAt:
      detail.status === 'bill_printed' && detail.bill_printed_at ? Date.parse(detail.bill_printed_at) : null,
    // A part paid: the server's split, locked. Otherwise a split made here stays (F10 D3).
    split: detail.split
      ? {
          mode: detail.split.mode,
          guests: detail.split.guests,
          assign: {},
          parts: detail.split.parts,
          locked: true,
        }
      : (local?.split ?? null),
    advance: advanceOf(detail),
  }
}

/** The order's advance as the cart keeps it (F8), or null. */
export const advanceOf = (order: SeatedOrder): DraftOrder['advance'] =>
  order.advance
    ? {
        number: order.advance.number,
        amount: order.advance.amount,
        reservationId: order.advance.reservation_id ?? '',
        reservation: order.advance.reservation,
      }
    : null

/** A table just seated: an empty order with the server's number and guests. */
export function seatedOrder(order: SeatedOrder, table: TableRef, now: number): DraftOrder {
  return {
    id: order.id,
    type: 'dine_in',
    no: order.number,
    lines: [],
    note: '',
    openedAt: now,
    discount: null,
    customer: emptyGuest(),
    guests: order.guests,
    buffet: null,
    tables: [table],
    base: { guests: order.guests, note: '' },
  }
}
