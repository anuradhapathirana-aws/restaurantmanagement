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
}

export type ApprovalAction = 'discount' | 'void_line' | 'void_order'

/** POST /api/approvals: what the manager approves. */
export interface ApprovalRequest {
  action: ApprovalAction
  order_id: string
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
