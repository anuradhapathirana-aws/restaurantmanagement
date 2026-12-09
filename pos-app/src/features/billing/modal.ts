/**
 * Which F9 dialog is open, and the calls that open one (kept out of the
 * component file so fast refresh works).
 */
import { create } from 'zustand'
import { ApiError } from '@/lib/api'
import { lineVoided, setSplit, useCart } from '@/stores/cart'
import { toast } from '@/stores/toast'
import type { CartLine, DraftOrder } from '@/features/orders/cartRules'
import { serverMessage, voidLine } from './api'
import { SPLIT_DISCOUNT, SPLIT_VOID_LINE, SPLIT_VOID_ORDER } from './split'
import type { ApprovalRequest, Reason } from './types'

/* ---------- which dialog is open ---------- */

export interface ApprovalStep {
  title?: string
  sub: string
  /** The chips, the one picked before first. */
  reasons: Reason[]
  /** What the server approves; the reason and PIN are added by the dialog. */
  request: Omit<ApprovalRequest, 'reason_id' | 'pin'>
  onApproved: (approver: string, reason: string, approvalId: string) => void | Promise<void>
}

export type BillingModal =
  | { kind: 'line'; orderId: string; lineId: string }
  | { kind: 'discount'; orderId: string }
  | { kind: 'void'; orderId: string }
  | { kind: 'approval'; step: ApprovalStep }
  | null

export const useBillingModal = create<{ modal: BillingModal }>(() => ({ modal: null }))
export const show = (modal: BillingModal): void => useBillingModal.setState({ modal })
export const close = (): void => show(null)

/** ✎ on a cart line (prototype edit-line). */
export const openLineEdit = (orderId: string, lineId: string): void => show({ kind: 'line', orderId, lineId })
/** A split bill with a part paid (F10): its discounts and voids are closed. */
export const splitLocked = (orderId: string): boolean => {
  const split = useCart.getState().orders[orderId]?.split
  return !!split && (split.locked || split.parts.some((p) => p.paid))
}

/** Discount on the function bar (prototype discount). */
export function openOrderDiscount(orderId: string): void {
  if (splitLocked(orderId)) toast(SPLIT_DISCOUNT)
  else show({ kind: 'discount', orderId })
}
/** Void on the function bar (prototype void). */
export function openVoidOrder(orderId: string): void {
  if (splitLocked(orderId)) toast(SPLIT_VOID_ORDER)
  else show({ kind: 'void', orderId })
}

export const failed = (error: unknown): void => {
  toast(
    error instanceof ApiError && error.kind !== 'network'
      ? serverMessage(error)
      : "Can't reach the hotel server.",
  )
}

/** × on a sent line (prototype remove-line → lineVoid): a manager approves, a VOID ticket prints. */
export function askLineVoid(
  order: DraftOrder,
  line: CartLine,
  station: string,
  voidReasons: Reason[],
  printVoid: boolean,
): void {
  // A split with a part paid stops the void; one not paid yet goes (prototype remove-line).
  if (splitLocked(order.id)) {
    toast(SPLIT_VOID_LINE)
    return
  }
  if (order.split) setSplit(order.id, null)
  show({
    kind: 'approval',
    step: {
      sub: `“${line.name}” was already sent on ${line.ticket ?? ''}. Voiding it prints a VOID ticket at the ${station}.`,
      reasons: voidReasons,
      request: { action: 'void_line', order_id: order.id, line_id: line.id },
      onApproved: async (by, _reason, id) => {
        try {
          const result = await voidLine(order.id, line.id, id)
          lineVoided(order.id, line.id)
          const ticket = result.tickets[0]
          toast(
            ticket && printVoid
              ? `Void approved by ${by}. ${ticket.number} printed at the ${ticket.station.toLowerCase()}.`
              : `Void approved by ${by}.`,
          )
        } catch (error) {
          failed(error)
        }
      },
    },
  })
}
