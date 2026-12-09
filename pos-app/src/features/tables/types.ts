/* The floor plan as GET /api/tables sends it (spec §6; backend FloorController). */
import type { TableRef } from '@/features/orders/cartRules'

export type { TableRef }
export type TableShape = TableRef['shape']

/** The order sitting at a busy table: what its tile shows. */
export interface FloorOrder {
  id: string
  number: string
  /** open | bill_printed */
  status: string
  guests: number
  opened_at: string | null
  /** Decimal string, the server's total. */
  total: string
  /** Codes of every table it sits at, in floor order ("T7", "T8"). */
  tables: string[]
}

export interface FloorTable {
  id: string
  code: string
  seats: number
  shape: TableShape
  /** free | occupied | bill_printed */
  status: string
  order: FloorOrder | null
  /** Today's booking holding this table (F8): the tile shows Reserved while it has no order. */
  reserved?: FloorReservation | null
}

/** GET tables: the booking on a table today, as its tile shows it ("19:30, Perera"). */
export interface FloorReservation {
  id: string
  number: string
  time: string
  name: string
  guests: number
  /** Decimal string, or null when the booking has no advance. */
  advance: string | null
}

export interface FloorSection {
  id: string
  name: string
  tables: FloorTable[]
}

export interface Floor {
  sections: FloorSection[]
}

/** POST tables/{table}/seat and the other floor writes answer with the order's header. */
export interface SeatedOrder {
  id: string
  number: string
  label: string
  order_type: string
  status: string
  guests: number
  total: string
  /** What is left to pay (total + rounding − advance), from the server. */
  balance_due?: string
  /** A seated reservation's advance (F8). */
  advance?: {
    number: string
    amount: string
    reservation_id: string | null
    reservation: string | null
  } | null
}

/** GET /api/orders/{order} (backend OrderDetailResource). */
export interface OrderDetail extends SeatedOrder {
  note: string | null
  /** The order discount as the server has it (F9). */
  discount?: { type: 'percent' | 'amount'; value: string; reason_id: string | null } | null
  customer_name: string | null
  opened_at: string | null
  /** When its bill was last printed (F10): the cart's "Bill printed at 20:14". */
  bill_printed_at?: string | null
  /** A split bill with a part paid; a split not paid yet lives on the terminal (F10 D3). */
  split?: {
    mode: 'equal' | 'by_item'
    guests: number
    locked: boolean
    parts: Array<{ part: number; label: string; amount: string; paid: boolean }>
  } | null
  /** Table ids, the first (primary) table first. */
  tables: string[]
  lines: Array<{
    id: string
    menu_item_id: string
    kind: string
    guest_kind: 'adult' | 'child' | null
    code: string
    name: string
    quantity: number
    /** The dish's price at the time of sale, without its options. */
    unit_price: string
    modifiers: Array<{ id: string; name: string; price_delta: string }>
    note: string | null
    station_id: string | null
    /** pending | sent */
    status: string
    ticket: string | null
    tax_rate_id: string
    tax_rate: string
    discount_percent: string
  }>
}
