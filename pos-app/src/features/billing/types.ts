/* Billing on the order screen (spec §9): reason chips, approvals, discounts and voids. */
import type { TicketPaper } from '@/features/kitchen/types'
import type { OrderDetail } from '@/features/tables/types'

export interface Reason {
  id: string
  label: string
}

/** GET /api/reasons: the active chips of each dialog, in order. */
export interface Reasons {
  discount: Reason[]
  void_line: Reason[]
  void_order: Reason[]
  /** F8: Cancelled in time, Hotel cancelled, Goodwill. */
  reservation_cancel?: Reason[]
  /** F11: End of day, Shift change, Drawer swap. */
  close_shift?: Reason[]
}

export type ApprovalAction = 'discount' | 'void_line' | 'void_order' | 'refund_advance' | 'close_shift'

/** POST /api/approvals: what the manager approves. */
export interface ApprovalRequest {
  action: ApprovalAction
  /** Every action but refund_advance and close_shift. */
  order_id?: string
  /** refund_advance (F8): the advance to refund. */
  advance_id?: string
  line_id?: string
  reason_id: string
  /** Absent: the signed-in manager approves it themselves. */
  pin?: string
  discount?: { type: 'percent' | 'amount'; value: string }
  /** Only for an order the server has never seen (a void of an order never sent, F9 D3). */
  amount?: string
}

/** A void's answer: the order now, the VOID tickets and the approver's name. */
export interface VoidResult {
  order: OrderDetail & { status: string }
  tickets: TicketPaper[]
  approved_by: string
}

/* ---------- payment, Print bill (spec §10, F10) ---------- */

/** What a bill or receipt says (backend Billing\Support\BillPaper): amounts are decimal strings. */
export interface BillPaper {
  kind: 'bill' | 'receipt'
  number: string
  /** "Receipt B01-001087" or "Bill, order A-0119". */
  heading: string
  time: string
  date: string
  label: string
  guests: number
  staff: string
  terminal: string
  business: {
    name: string | null
    legal_name: string | null
    address: string | null
    phone: string | null
    tax_reg_no: string | null
    header_lines: string[]
    show_logo: boolean
  }
  lines: Array<{
    quantity: number
    name: string
    amount: string
    options: string[]
    discount_percent: string | null
    discount_amount: string | null
  }>
  subtotal: string
  item_discounts: string | null
  order_discount: { label: string; amount: string } | null
  service: { label: string; amount: string } | null
  taxes: Array<{ label: string; amount: string }>
  total: string
  rounding: string | null
  /** F8: "Advance paid ADV-000231", BALANCE LKR, and "Advance returned" when the advance was bigger (D5). */
  advance: { number: string; amount: string; returned: string | null } | null
  balance: string | null
  part: { label: string; amount: string } | null
  tenders: Array<{ name: string; amount: string }>
  change: string | null
  footer: string | null
}

export interface PaymentBody {
  /** What the dialog showed: the server refuses when its own amount differs. */
  amount_due: string
  part?: number
  split?: { mode: 'equal' | 'by_item'; guests: number; assign?: Record<string, number> }
  tenders: Array<{ method: string; amount: string; reference?: string | null }>
}

export interface PaymentResult {
  receipt: {
    id: string
    number: string
    total: string
    change: string
    part: number | null
    /** "Cash", "Visa": for "Paid by cash and visa". */
    methods: string[]
    paper: BillPaper
  }
  order: OrderDetail & { status: string }
  split: {
    mode: 'equal' | 'by_item'
    guests: number
    locked: boolean
    parts: Array<{ part: number; label: string; amount: string; paid: boolean }>
  } | null
}
