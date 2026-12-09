/*
 * Pay, Print bill and Split, start to finish (spec §10; prototype pay, pay-part, pay-done, bill,
 * split, bsplit-do, bsplit-undo). Kept out of the components so fast refresh works.
 *
 * - Pay and Print bill send any unsent items first (the prototype's sendOrder), then go on only
 *   once nothing is left unsent: payment and the bill need the server.
 * - The payment and the bill are writes the server must confirm; the cart changes after its answer.
 * - A split stays on this terminal until its first part is paid (F10 D3).
 */
import type { QueryClient } from '@tanstack/react-query'
import { goTo } from '@/app/navigate'
import { ApiError } from '@/lib/api'
import { compare } from '@/lib/money'
import {
  activeOrder,
  afterStep,
  markBillPrinted,
  orderPaid,
  setSplit,
  showOrder,
  useCart,
  type AfterStep,
} from '@/stores/cart'
import { toast } from '@/stores/toast'
import { unsentCount, type DraftOrder } from '@/features/orders/cartRules'
import { sendActiveOrder, type SendContext } from '@/features/orders/sendFlow'
import { FLOOR_KEY } from '@/features/tables/api'
import { printBill, takePayment } from './api'
import { failed } from './modal'
import { closePay, showPay } from './payModal'
import { paidBy, type Tender } from './payment'
import { nextPart, partsFrom, SPLIT_AGAIN, type BillSplit, type SplitMode, type SplitPart } from './split'
import type { PaymentBody } from './types'

export interface PayContext {
  send: SendContext
  /** The cart title, "Table T2". */
  label: string
  /** The title as the order shows it now: a first Send gives it its number ("Takeaway A-0119"). */
  labelOf: (order: DraftOrder) => string
  /** The bill's balance as the cart shows it (Pay LKR x). */
  due: string
  tablesOn: boolean
  afterBill: AfterStep
  qc: QueryClient
}

/** Sends the order's unsent items (kept on screen); true once nothing is left unsent. */
async function sendFirst(orderId: string, send: SendContext): Promise<boolean> {
  const order = useCart.getState().orders[orderId]
  if (!order) return false
  if (!unsentCount(order)) return true
  await sendActiveOrder({ ...send, after: 'stay' })
  const now = useCart.getState().orders[orderId]
  return !!now && unsentCount(now) === 0
}

/** Take payment: the next unpaid part of a split bill, or the whole bill (prototype pay → openPay). */
function openPayment(orderId: string, label: string, due: string): void {
  const order = useCart.getState().orders[orderId]
  if (!order) return
  if (order.split) {
    const part = nextPart(order.split)
    if (part) showPay({ kind: 'pay', orderId, label, part, due: part.amount })
    return
  }
  showPay({ kind: 'pay', orderId, label, part: null, due })
}

/** The order's title after any Send (prototype orderLabel, read when the dialog draws). */
const labelNow = (orderId: string, ctx: PayContext): string => {
  const order = useCart.getState().orders[orderId]
  return order ? ctx.labelOf(order) : ctx.label
}

/** Pay LKR x on the cart. */
export async function startPayment(ctx: PayContext): Promise<void> {
  const order = activeOrder()
  if (!order || !(await sendFirst(order.id, ctx.send))) return
  openPayment(order.id, labelNow(order.id, ctx), ctx.due)
}

/** Pay on one part of a split bill (prototype pay-part). */
export const payPart = (orderId: string, label: string, part: SplitPart): void =>
  showPay({ kind: 'pay', orderId, label, part, due: part.amount })

/** Take payment on the printed bill: its order comes back on screen, then payment starts. */
export function payFromBill(orderId: string, label: string, due: string): void {
  showOrder(orderId)
  goTo('/order')
  openPayment(orderId, label, due)
}

export interface CompleteArgs {
  orderId: string
  label: string
  part: SplitPart | null
  due: string
  tenders: Tender[]
  after: 'clear' | 'tables'
  tablesOn: boolean
  qc: QueryClient
  money2: (v: string) => string
  /** The attempt's Idempotency-Key: a retry of the same payment reuses it. */
  key: string
}

/**
 * Complete payment (prototype pay-done). Not done: the dialog stays open with the message; after
 * 'retry' (no answer from the server) the same key goes again, so the guest is never charged twice.
 */
export async function completePayment(a: CompleteArgs): Promise<'done' | 'retry' | 'refused'> {
  const order = useCart.getState().orders[a.orderId]
  const split = order?.split ?? null
  const body: PaymentBody = {
    amount_due: a.due,
    tenders: a.tenders.map((t) => ({ method: t.method, amount: t.amount, reference: t.reference || null })),
    ...(a.part ? { part: a.part.part } : {}),
    // The split goes with its first part's payment; the server keeps it from then on (F10 D3).
    ...(a.part && split && !split.locked
      ? {
          split: {
            mode: split.mode,
            guests: split.guests,
            ...(split.mode === 'by_item' ? { assign: split.assign } : {}),
          },
        }
      : {}),
  }

  let result
  try {
    result = await takePayment(a.orderId, body, a.key)
  } catch (error) {
    failed(error)
    return error instanceof ApiError && error.kind !== 'network' ? 'refused' : 'retry'
  }

  const allPaid = result.order.status === 'paid'
  const saved: BillSplit | null = result.split
    ? {
        mode: result.split.mode,
        guests: result.split.guests,
        assign: split?.assign ?? {},
        parts: result.split.parts,
        locked: true,
      }
    : null
  const tables = order?.tables?.map((t) => t.code) ?? []
  orderPaid(a.orderId, allPaid, saved, a.after, a.tablesOn)
  if (a.tablesOn) void a.qc.invalidateQueries({ queryKey: FLOOR_KEY })

  const r = result.receipt
  const how = compare(r.change, 0) > 0 ? `Change to give: ${a.money2(r.change)}` : paidBy(r.methods)
  showPay({ kind: 'paid', sub: `${how}. Receipt ${r.number}.`, paper: r.paper, allPaid })
  if (!allPaid) {
    const left = saved?.parts.filter((p) => !p.paid).length ?? 0
    toast(`${a.part?.label ?? 'Part'} paid. ${left} still to pay.`)
  } else {
    toast(
      order?.type === 'dine_in' && tables.length
        ? `Paid. Table ${tables.join(' + ')} is free again.`
        : 'Paid. Ready for the next order.',
    )
  }
  return 'done'
}

/** Print bill (prototype bill). */
export async function printTheBill(ctx: PayContext): Promise<void> {
  const order = activeOrder()
  if (!order || !(await sendFirst(order.id, ctx.send))) return
  let result
  try {
    result = await printBill(order.id)
  } catch (error) {
    failed(error)
    return
  }
  markBillPrinted(order.id, Date.now(), result.order.number)
  if (ctx.tablesOn) void ctx.qc.invalidateQueries({ queryKey: FLOOR_KEY })
  const label = labelNow(order.id, ctx)
  const left = afterStep(order.id, ctx.afterBill, ctx.tablesOn, label)
  const printed = result.printer ? `Printed on the ${result.printer.toLowerCase()}. ` : ''
  showPay({
    kind: 'bill',
    orderId: order.id,
    label,
    sub: `${printed}The table now shows “Bill printed”.${left}`,
    paper: result.paper,
    due: result.order.balance_due ?? result.paper.total,
  })
}

/** Split on the function bar (prototype split). */
export function openSplit(orderId: string, label: string, total: string): void {
  const order = useCart.getState().orders[orderId]
  if (!order) return
  if (order.split?.locked || order.split?.parts.some((p) => p.paid)) {
    toast(SPLIT_AGAIN)
    return
  }
  showPay({ kind: 'split', orderId, label, total })
}

/** Split into n bills (prototype bsplit-do). */
export function applySplit(
  orderId: string,
  mode: SplitMode,
  guests: number,
  assign: Record<string, number>,
  amounts: string[],
): void {
  setSplit(orderId, { mode, guests, assign, parts: partsFrom(amounts), locked: false })
  closePay()
  toast(`Bill split into ${amounts.length}. Take each payment from the cart.`)
}

/** Undo split (prototype bsplit-undo). */
export function undoSplit(orderId: string): void {
  setSplit(orderId, null)
  toast('Split removed. One bill again.')
}
