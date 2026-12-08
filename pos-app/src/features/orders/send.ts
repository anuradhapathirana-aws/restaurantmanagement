/*
 * Send to kitchen & bar (spec §5; prototype send, sendOrder, afterStep), the parts that need
 * no screen: what goes to the server and what its answer changes in the cart.
 *
 * - The order and its lines keep the ids made on this terminal (F5 D2), so a retry updates
 *   the same rows on the server.
 * - Only unsent lines go, without prices: the server prices them from its own menu.
 * - Buffet covers follow the counters: the session and the counts go, not the cover lines.
 */
import type { TicketPaper } from '@/features/kitchen/types'
import { BUFFET_TICKET, isSent, type DraftOrder } from './cartRules'

export interface SendLine {
  id: string
  menu_item_id: string
  quantity: number
  modifier_ids: string[]
  note: string | null
  discount_percent: string
  discount_approval_id: string | null
}

export interface SendBody {
  order_id: string
  order_type: string
  note: string | null
  guest: Record<string, string | number | boolean | null>
  buffet?: { session_id: string; adults: number; children: number }
  lines: SendLine[]
  /** Only for an order not on the server yet: a saved order's discount is saved at once (F9 D2). */
  discount?: { type: 'percent' | 'amount'; value: string; reason_id: string | null } | null
  discount_approval_id?: string | null
}

export interface SentOrder {
  order: {
    id: string
    number: string
    label: string
    order_type: string
    status: string
    guests: number
    subtotal: string
    discount_amount: string
    service_amount: string
    tax_amount: string
    total: string
    balance_due: string
  }
  lines: Array<{ id: string; kind: string; status: string; ticket: string | null }>
  tickets: TicketPaper[]
}

const text = (v: string): string | null => v.trim() || null

/** The guest fields the server takes for this type (OrderGuestRules); the rest are dropped there. */
function guestFields(order: DraftOrder): SendBody['guest'] {
  const c = order.customer
  switch (order.type) {
    case 'dine_in':
      return { customer_name: text(c.name), guests: order.guests || null }
    case 'buffet':
      return { customer_name: text(c.name) }
    case 'takeaway':
      return { customer_name: text(c.name), customer_phone: text(c.phone), save_guest: c.save }
    case 'pickup':
      return {
        customer_name: text(c.name),
        customer_phone: text(c.phone),
        pickup_at: text(c.time),
        save_guest: c.save,
      }
    case 'delivery':
      return {
        customer_name: text(c.name),
        customer_phone: text(c.phone),
        delivery_address: text(c.address),
        save_guest: c.save,
      }
    case 'pickme':
    case 'ubereats':
      // The context bar's "Rider note" sits in the name field, as in the prototype (F3).
      return { external_ref: text(c.ref), rider_note: text(c.name) }
    case 'room_service':
      return { room_booking_room_id: text(c.room), guests: order.guests || null }
  }
}

/** The lines the server doesn't have as sent: new ones, and no-station ones (still pending there). */
export const linesToSend = (order: DraftOrder): DraftOrder['lines'] =>
  order.lines.filter((l) => !isSent(l) && !l.guestKind)

/** What Send posts. `sessionId`: the buffet session on screen (the one running now if untouched). */
export function sendBody(order: DraftOrder, sessionId: string | null): SendBody {
  const body: SendBody = {
    order_id: order.id,
    order_type: order.type,
    note: text(order.note),
    guest: guestFields(order),
    lines: linesToSend(order).map((l) => ({
      id: l.id,
      menu_item_id: l.itemId,
      quantity: l.qty,
      modifier_ids: l.options.map((o) => o.id),
      note: text(l.note),
      discount_percent: l.discountPercent,
      discount_approval_id: l.discountApprovalId ?? null,
    })),
  }
  if (order.no === null) {
    const d = order.discount
    body.discount = d ? { type: d.type, value: d.value, reason_id: d.reasonId ?? null } : null
    body.discount_approval_id = d?.approvalId ?? null
  }
  if (order.buffet && sessionId) {
    body.buffet = { session_id: sessionId, adults: order.buffet.adults, children: order.buffet.children }
  }
  return body
}

/**
 * The server's answer in the cart: the order number, and each sent line's ticket ("KOT-0038").
 * Lines the server keeps pending (no station) stay "Buffet". Lines added while Send was on its
 * way are not in the answer and stay unsent.
 */
export function applySent(order: DraftOrder, sent: SentOrder): DraftOrder {
  const ticketOf = new Map(sent.lines.filter((l) => l.ticket).map((l) => [l.id, l.ticket as string]))
  return {
    ...order,
    no: sent.order.number,
    // A table's order (F6): the server now has these guests and this note.
    ...(order.base ? { base: { guests: sent.order.guests, note: order.note.trim() } } : {}),
    lines: order.lines.map((l) => {
      const ticket = ticketOf.get(l.id)
      if (ticket) return { ...l, ticket }
      return l.ticket === null && l.stationId === null ? { ...l, ticket: BUFFET_TICKET } : l
    }),
  }
}

/** "Sent: KOT-0038 to the kitchen, BOT-0015 to the bar." (prototype send). */
export function sentMessage(tickets: TicketPaper[]): string {
  if (!tickets.length) return 'Order saved.'
  return `Sent: ${tickets.map((t) => `${t.number} to the ${t.station.toLowerCase()}`).join(', ')}.`
}

/** View tickets' subtitle (prototype view-tickets). */
export function ticketsSubtitle(tickets: TicketPaper[], kdsOn: boolean): string {
  const printers = new Set(tickets.map((t) => t.printer?.address ?? ''))
  if (tickets.length > 1 && printers.size === 1 && !printers.has(''))
    return 'Printed on the counter printer, one slip per station. Hand each slip to the kitchen or the bar.'
  return `Printed over the local network${kdsOn ? ' and shown on the kitchen and bar screens' : ''}.`
}
