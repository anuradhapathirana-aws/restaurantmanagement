/*
 * Send to kitchen & bar, start to finish (spec §5; prototype send, view-tickets):
 *
 * 1. F3's missing-details message, if any, and nothing is sent.
 * 2. The Send is saved in the terminal outbox first (save first, then confirm), replacing an
 *    older Send of the same order that is still waiting: the new one carries every unsent line.
 * 3. The outbox sends it. The answer puts the order number and the ticket numbers in the cart,
 *    then the toast "Sent: KOT-0038 to the kitchen, BOT-0015 to the bar." + View tickets, then
 *    orders.after_send. The cart changes only after the server's answer (configuration-plan).
 * 4. Server unreachable: the order stays as it is with F5 D4's message, and the outbox sends
 *    it when the server is back (TerminalEffects), with the same toast then.
 */
import { create } from 'zustand'
import type { TicketPaper } from '@/features/kitchen/types'
import { terminalDb } from '@/lib/db'
import { flushOutbox, onOutbox } from '@/lib/outbox'
import { activeOrder, afterStep, applySentOrder, setSending, useCart, type AfterStep } from '@/stores/cart'
import { toast } from '@/stores/toast'
import { guestProblem } from './guest'
import { sendBody, sentMessage, type SendBody, type SentOrder } from './send'

export const SEND_PATH = 'orders/send'

export const WAITING_FOR_SERVER =
  "Can't reach the hotel server. The order is saved on this terminal and will be sent when it's back."

/** View tickets: the tickets of the last Send on this terminal, and whether the dialog is open. */
export const useSentTickets = create<{ last: TicketPaper[]; open: boolean }>(() => ({ last: [], open: false }))

export const openLastTickets = (): void => {
  if (useSentTickets.getState().last.length) useSentTickets.setState({ open: true })
}
export const closeTickets = (): void => useSentTickets.setState({ open: false })

/** Sends that the screen reports itself (the button); the rest are replays from the outbox. */
const onScreen = new Set<string>()

const unwrap = (body: unknown): SentOrder => (body as { data: SentOrder }).data

function sent(orderId: string, answer: SentOrder): void {
  applySentOrder(orderId, answer)
  if (answer.tickets.length) useSentTickets.setState({ last: answer.tickets })
}

onOutbox(SEND_PATH, {
  done(entry, body) {
    const answer = unwrap(body)
    sent((entry.body as SendBody).order_id, answer)
    if (!onScreen.has(entry.key)) toast(sentMessage(answer.tickets), { label: 'View tickets', run: openLastTickets })
  },
  failed(entry, error) {
    if (!onScreen.has(entry.key)) toast(error.message)
  },
})

export interface SendContext {
  sessionId: string | null
  countryCode: number
  /** The cart title, for "Takeaway Kasun is under Open orders." */
  label: string
  after: AfterStep
  tablesOn: boolean
}

export async function sendActiveOrder(ctx: SendContext): Promise<void> {
  const order = activeOrder()
  if (!order || useCart.getState().sending) return
  const problem = guestProblem(order, ctx.countryCode)
  if (problem) {
    toast(problem)
    return
  }

  setSending(order.id)
  try {
    const db = terminalDb()
    for (const older of await db.pending()) {
      if (older.path === SEND_PATH && (older.body as SendBody).order_id === order.id) await db.markDone(older.key)
    }
    const entry = await db.enqueue({ method: 'POST', path: SEND_PATH, body: sendBody(order, ctx.sessionId) })
    onScreen.add(entry.key)
    const result = (await flushOutbox()).get(entry.key) ?? { status: 'waiting' as const }
    onScreen.delete(entry.key)

    if (result.status === 'waiting') {
      toast(WAITING_FOR_SERVER)
      return
    }
    if (result.status === 'failed') {
      toast(result.error.message)
      return
    }
    const answer = unwrap(result.body)
    const left = afterStep(order.id, ctx.after, ctx.tablesOn, ctx.label)
    toast(`${sentMessage(answer.tickets)}${left}`, answer.tickets.length ? { label: 'View tickets', run: openLastTickets } : undefined)
  } catch {
    toast(WAITING_FOR_SERVER)
  } finally {
    setSending(null)
  }
}
