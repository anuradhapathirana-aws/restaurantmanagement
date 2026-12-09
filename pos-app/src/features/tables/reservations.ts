/*
 * Table reservations' server calls and which reservation dialog is open (spec §8; prototype
 * resv-new … res-cancel-do). Every booking change is a server write: the server holds the
 * tables, takes the advance on this till's shift and prints the advance receipt. With the
 * server out of reach nothing changes here.
 */
import { useQuery, type QueryClient } from '@tanstack/react-query'
import { create } from 'zustand'
import { goTo } from '@/app/navigate'
import { api, ApiError } from '@/lib/api'
import { openOrder, useCart } from '@/stores/cart'
import { toast } from '@/stores/toast'
import { serverMessage } from '@/features/billing/api'
import type { Formatters } from '@/features/orders/format'
import { floorOf, getOrder, refreshFloor } from './api'
import { allTables, seatedMessage, tableRef, tableRefs } from './floor'
import { orderFromServer, seatedOrder } from './order'
import { clearPick, startReserving } from './pick'
import type { AdvancePaperData, Reservation } from './reserve'
import type { SeatedOrder } from './types'

export const RESERVATIONS_KEY = ['reservations'] as const

/** Booked reservations from today on (Open orders → Reservations, the clash check). */
export function useReservations(enabled = true) {
  return useQuery({
    queryKey: RESERVATIONS_KEY,
    queryFn: async ({ signal }) =>
      (await api<{ data: Reservation[] }>('reservations', { signal }))?.data ?? [],
    enabled,
    // A missed broadcast is caught up within a minute.
    refetchInterval: 60_000,
  })
}

export const NO_SERVER = "Can't reach the hotel server. Nothing was changed. Try again when it's back."

/** The server's own message (its first validation error), else the offline one. */
export const problemOf = (error: unknown): string =>
  error instanceof ApiError && error.kind !== 'network' ? serverMessage(error) : NO_SERVER

/* ---------- which dialog is open ---------- */

export type ReservationModal =
  | { kind: 'reserve'; tableIds: string[] }
  | { kind: 'reserved'; reservation: Reservation; paper: AdvancePaperData }
  | { kind: 'detail'; id: string; fromTable?: string }
  | { kind: 'tables'; id: string; fromTable?: string }
  | { kind: 'receipt'; paper: AdvancePaperData }
  | { kind: 'cancel'; id: string }
  | { kind: 'refund'; id: string }
  | { kind: 'open' }
  | null

export const useReservationModal = create<{ modal: ReservationModal }>(() => ({ modal: null }))
export const showReservation = (modal: ReservationModal): void => useReservationModal.setState({ modal })
export const closeReservation = (): void => showReservation(null)

/** Open orders (D2), from the cart's button. */
export const openOpenOrders = (): void => showReservation({ kind: 'open' })

/** Reserve a table (prototype resv-new): step 1 on the floor plan, from its toolbar or Open orders. */
export function startReservation(): void {
  closeReservation()
  startReserving()
  goTo('/tables')
  toast('Tap the tables to reserve, then tap Continue.')
}

/* ---------- writes ---------- */

const send = async <T>(path: string, method: 'POST' | 'PUT', body: object = {}): Promise<T> =>
  ((await api<{ data: T }>(path, { method, body })) as { data: T }).data

const refresh = (qc: QueryClient): void => {
  void qc.invalidateQueries({ queryKey: RESERVATIONS_KEY })
  void refreshFloor(qc)
}

/** The list as this terminal has it, with one booking replaced (before the refetch lands). */
function putLocal(qc: QueryClient, r: Reservation): void {
  qc.setQueryData<Reservation[]>(RESERVATIONS_KEY, (list) => {
    const rest = (list ?? []).filter((x) => x.id !== r.id)
    return r.status === 'booked' ? [...rest, r] : rest
  })
}

/* One write at a time: a double tap never books or seats twice. */
let busy = false
async function once<T>(run: () => Promise<T>): Promise<T | undefined> {
  if (busy) return undefined
  busy = true
  try {
    return await run()
  } finally {
    busy = false
  }
}

export interface BookBody {
  name: string
  phone: string
  save_guest: boolean
  date: string
  time: string
  guests: number
  table_ids: string[]
  note: string
  advance: string
  method: string
}

/**
 * Take LKR x and reserve (prototype resv-do): "Table reserved" with the advance receipt, and
 * "Advance of LKR 4,000 taken. RS-0012 is under Open orders." Resolves the error line's text,
 * or '' once booked.
 */
export async function book(qc: QueryClient, body: BookBody, fmt: Formatters): Promise<string> {
  const result = await once(async () => {
    try {
      const r = await send<{ reservation: Reservation; paper: AdvancePaperData }>(
        'reservations',
        'POST',
        body,
      )
      putLocal(qc, r.reservation)
      showReservation({ kind: 'reserved', reservation: r.reservation, paper: r.paper })
      toast(`Advance of ${fmt.money(body.advance)} taken. ${r.reservation.number} is under Open orders.`)
      return ''
    } catch (error) {
      return problemOf(error)
    } finally {
      refresh(qc)
    }
  })
  return result ?? ''
}

/** Guests arrived, seat them: a dine-in order on the booked tables with the advance on it. */
export async function seat(qc: QueryClient, r: Reservation, fmt: Formatters): Promise<void> {
  await once(async () => {
    try {
      const order = await send<SeatedOrder>(`reservations/${r.id}/seat`, 'POST')
      closeReservation()
      await refreshFloor(qc)
      const local = useCart.getState().orders[order.id]
      try {
        const detail = await getOrder(order.id)
        openOrder(orderFromServer(detail, tableRefs(floorOf(qc), detail.tables), local))
      } catch {
        openOrder(
          orderFromServer(
            {
              ...order,
              note: r.note,
              customer_name: r.name,
              opened_at: null,
              tables: r.tables.map((t) => t.id),
              lines: [],
            },
            tableRefs(
              floorOf(qc),
              r.tables.map((t) => t.id),
            ),
            local,
          ),
        )
      }
      clearPick()
      toast(
        `${r.name} seated at ${r.tables.map((t) => t.code).join(' + ')}. Advance ${fmt.money(r.advance?.amount ?? '0')} is on the bill.`,
      )
      goTo('/order')
    } catch (error) {
      toast(problemOf(error))
    } finally {
      refresh(qc)
    }
  })
}

/** Give table to a walk-in: the table leaves the booking and a new order sits there. */
export async function giveToWalkIn(qc: QueryClient, r: Reservation, tableId: string): Promise<void> {
  await once(async () => {
    try {
      const res = await send<{ order: SeatedOrder; reservation: Reservation }>(
        `reservations/${r.id}/walk-in`,
        'POST',
        {
          table_id: tableId,
        },
      )
      closeReservation()
      const table = allTables(floorOf(qc)).find((t) => t.id === tableId)
      if (table) {
        const ref = tableRef(table)
        openOrder(seatedOrder(res.order, ref, Date.now()))
        toast(seatedMessage(ref, res.order.number))
      }
      toast(`${r.number} (${r.name}) needs a new table. Set it from Open orders.`)
      clearPick()
      goTo('/order')
    } catch (error) {
      toast(problemOf(error))
    } finally {
      refresh(qc)
    }
  })
}

/** No-show: the advance is kept and the tables are free. */
export async function markNoShow(qc: QueryClient, r: Reservation, fmt: Formatters): Promise<void> {
  await once(async () => {
    try {
      putLocal(qc, await send<Reservation>(`reservations/${r.id}/no-show`, 'POST'))
      closeReservation()
      toast(
        `${r.number} marked as no-show. The advance of ${fmt.money(r.advance?.amount ?? '0')} is kept and the table is free.`,
      )
    } catch (error) {
      toast(problemOf(error))
    } finally {
      refresh(qc)
    }
  })
}

/** Cancel booking: Keep advance, or Refund once a manager approved it (approvalId). */
export async function cancelBooking(
  qc: QueryClient,
  r: Reservation,
  approvalId: string | null,
  fmt: Formatters,
): Promise<void> {
  await once(async () => {
    try {
      const res = await send<{ reservation: Reservation; approved_by: string | null }>(
        `reservations/${r.id}/cancel`,
        'POST',
        approvalId ? { refund: true, approval_id: approvalId } : { refund: false },
      )
      putLocal(qc, res.reservation)
      closeReservation()
      toast(
        approvalId
          ? `${r.number} cancelled. ${fmt.money(r.advance?.amount ?? '0')} refunded by ${(r.advance?.method_name ?? '').toLowerCase()}, approved by ${res.approved_by ?? ''}.`
          : `${r.number} cancelled. The advance is kept as a cancellation fee.`,
      )
    } catch (error) {
      toast(problemOf(error))
    } finally {
      refresh(qc)
    }
  })
}

/** Save tables (D3): "RS-0012 is now at T5 + T6. Reprint the advance receipt if the guest needs it." */
export async function changeTables(
  qc: QueryClient,
  r: Reservation,
  tableIds: string[],
  fromTable?: string,
): Promise<string> {
  const result = await once(async () => {
    try {
      const done = await send<Reservation>(`reservations/${r.id}/tables`, 'PUT', { table_ids: tableIds })
      putLocal(qc, done)
      const keep = fromTable && done.tables.some((t) => t.id === fromTable) ? fromTable : undefined
      showReservation({ kind: 'detail', id: r.id, ...(keep ? { fromTable: keep } : {}) })
      toast(
        `${r.number} is now at ${done.tables.map((t) => t.code).join(' + ')}. Reprint the advance receipt if the guest needs it.`,
      )
      return ''
    } catch (error) {
      return problemOf(error)
    } finally {
      refresh(qc)
    }
  })
  return result ?? ''
}

/** Advance receipt: prints it again and shows the slip ("ADV-000231, reprint"). */
export async function reprintAdvance(r: Reservation): Promise<void> {
  await once(async () => {
    try {
      const res = await send<{ paper: AdvancePaperData }>(`reservations/${r.id}/advance-receipt`, 'POST')
      showReservation({ kind: 'receipt', paper: res.paper })
    } catch (error) {
      toast(problemOf(error))
    }
  })
}
