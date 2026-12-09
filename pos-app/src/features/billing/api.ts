/*
 * Billing's server calls (spec §9, §10). Reasons are cached on the terminal; approvals, voids and the
 * discount of an order already on the server are writes that must reach the server (F9 D2).
 * The PIN goes to the server only and is never kept here.
 */
import { useQuery } from '@tanstack/react-query'
import type { PinCheck } from '@/components/pos'
import { api, ApiError } from '@/lib/api'
import { useTerminal } from '@/stores/terminal'
import type { OrderDetail } from '@/features/tables/types'
import type { ApprovalRequest, BillPaper, PaymentBody, PaymentResult, Reasons, VoidResult } from './types'
import type { PayMethod } from './payment'

const NO_REASONS: Reasons = { discount: [], void_line: [], void_order: [] }

/** The reason chips; loaded again when the settings version changes (Admin → Reasons bumps it). */
export function useReasons(): Reasons {
  const version = useTerminal((s) => s.settings?.version ?? 0)
  const query = useQuery({
    queryKey: ['reasons', version],
    queryFn: async ({ signal }) => (await api<{ data: Reasons }>('reasons', { signal }))?.data ?? NO_REASONS,
    staleTime: Infinity,
    gcTime: Infinity,
  })
  return query.data ?? NO_REASONS
}

const WRONG_PIN = 'That PIN is not right. Try again.'

/** The server's first validation message, else its message. */
export function serverMessage(error: ApiError): string {
  const errors = (error.body as { errors?: Record<string, string[]> } | null)?.errors
  const first = errors ? Object.values(errors)[0]?.[0] : undefined
  return first ?? error.message
}

/** POST /api/approvals, as the approval dialog's check. */
export async function requestApproval(body: ApprovalRequest): Promise<PinCheck> {
  try {
    const res = await api<{ data: { id: string; approved_by: { name: string } } }>('approvals', {
      method: 'POST',
      body,
    })
    if (!res) return { ok: false, error: 'unreachable' }
    return { ok: true, approver: res.data.approved_by.name, id: res.data.id }
  } catch (error) {
    if (!(error instanceof ApiError) || error.kind === 'network') return { ok: false, error: 'unreachable' }
    const message = serverMessage(error)
    return message === WRONG_PIN ? { ok: false, error: 'wrong' } : { ok: false, error: 'refused', message }
  }
}

const data = async <T>(path: string, method: 'POST' | 'PUT', body: object): Promise<T> =>
  ((await api<{ data: T }>(path, { method, body })) as { data: T }).data

/** PUT orders/{order}/discount: null removes it. */
export const saveOrderDiscount = (
  orderId: string,
  discount: { type: 'percent' | 'amount'; value: string; reason_id: string | null } | null,
  approvalId: string | null,
): Promise<OrderDetail> =>
  data(`orders/${orderId}/discount`, 'PUT', { discount, discount_approval_id: approvalId })

/** PUT orders/{order}/lines/{line}/discount */
export const saveLineDiscount = (
  orderId: string,
  lineId: string,
  percent: string,
  approvalId: string | null,
): Promise<OrderDetail> =>
  data(`orders/${orderId}/lines/${lineId}/discount`, 'PUT', {
    discount_percent: percent,
    discount_approval_id: approvalId,
  })

export const voidLine = (orderId: string, lineId: string, approvalId: string): Promise<VoidResult> =>
  data(`orders/${orderId}/lines/${lineId}/void`, 'POST', { approval_id: approvalId })

export const voidOrder = (orderId: string, approvalId: string): Promise<VoidResult> =>
  data(`orders/${orderId}/void`, 'POST', { approval_id: approvalId })

/* ---------- payment, Print bill (spec §10, F10) ---------- */

/** The payment dialog's method chips; loaded again when the settings version changes. */
export function usePaymentMethods(): PayMethod[] {
  const version = useTerminal((s) => s.settings?.version ?? 0)
  const query = useQuery({
    queryKey: ['payment-methods', version],
    queryFn: async ({ signal }) =>
      (await api<{ data: PayMethod[] }>('payment-methods', { signal }))?.data ?? [],
    staleTime: Infinity,
    gcTime: Infinity,
  })
  return query.data ?? []
}

/** POST orders/{order}/bill: the order shows "Bill printed"; the bill prints at the counter. */
export const printBill = (
  orderId: string,
): Promise<{ order: OrderDetail; paper: BillPaper; printer: string | null }> =>
  data(`orders/${orderId}/bill`, 'POST', {})

/** POST orders/{order}/payments. The key is the attempt's, so a retry never pays twice. */
export const takePayment = async (
  orderId: string,
  body: PaymentBody,
  idempotencyKey: string,
): Promise<PaymentResult> =>
  (
    (await api<{ data: PaymentResult }>(`orders/${orderId}/payments`, {
      method: 'POST',
      body,
      idempotencyKey,
    })) as {
      data: PaymentResult
    }
  ).data
