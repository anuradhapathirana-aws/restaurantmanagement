/*
 * The floor plan's server data and writes (spec §6; F6 D2). GET tables is a TanStack Query,
 * kept live by OrderChanged and FloorChanged (TerminalEffects). Seating, moving, merging and
 * releasing are server writes, so every terminal sees the table taken at once; with the server
 * out of reach they are refused and nothing changes here.
 */
import { useQuery, type QueryClient } from '@tanstack/react-query'
import { goTo } from '@/app/navigate'
import { api, ApiError } from '@/lib/api'
import {
  activeOrder,
  clearForRelease,
  dropOrder,
  openOrder,
  setOrderTables,
  undoMs,
  useCart,
} from '@/stores/cart'
import { toast } from '@/stores/toast'
import type { DraftOrder } from '@/features/orders/cartRules'
import { allTables, seatedMessage, tableCodes, tableRef, tableRefs } from './floor'
import { orderFromServer, seatedOrder } from './order'
import { clearPick, usePick } from './pick'
import type { Floor, FloorTable, OrderDetail, SeatedOrder } from './types'

export const FLOOR_KEY = ['tables', 'floor'] as const

const EMPTY: Floor = { sections: [] }

export function useFloor(enabled = true) {
  return useQuery({
    queryKey: FLOOR_KEY,
    queryFn: async ({ signal }) => (await api<{ data: Floor }>('tables', { signal }))?.data ?? EMPTY,
    enabled,
    // A missed broadcast is caught up within a minute.
    refetchInterval: 60_000,
  })
}

/* F6 D2: the server must answer. Wording approved by the owner (D2, and session 2 for move and release). */
export const NO_SERVER_SEAT = "Can't reach the hotel server. Tables can't be opened until it's back."
export const NO_SERVER_MOVE = "Can't reach the hotel server. Nothing was moved. Try again when it's back."
export const NO_SERVER_RELEASE =
  "Can't reach the hotel server. The table was not released. Try again when it's back."

export const messageOf = (error: unknown, offline: string): string =>
  error instanceof ApiError && error.kind !== 'network' ? error.message : offline

export const floorOf = (qc: QueryClient): Floor | undefined => qc.getQueryData<Floor>(FLOOR_KEY)
export const refreshFloor = (qc: QueryClient): Promise<void> => qc.invalidateQueries({ queryKey: FLOOR_KEY })

/* One floor write at a time: a double tap never seats twice. */
let busy = false
async function once(run: () => Promise<void>): Promise<void> {
  if (busy) return
  busy = true
  try {
    await run()
  } finally {
    busy = false
  }
}

const post = async <T>(path: string, body: object = {}): Promise<T> =>
  ((await api<{ data: T }>(path, { method: 'POST', body })) as { data: T }).data

export const getOrder = async (id: string): Promise<OrderDetail> =>
  ((await api<{ data: OrderDetail }>(`orders/${id}`)) as { data: OrderDetail }).data

const OPEN = new Set(['open', 'bill_printed'])

/**
 * This terminal's copy of an order the floor plan changed: loaded again, keeping what was not
 * sent yet; dropped when the order is no longer open (merged away, released).
 */
async function refreshLocal(qc: QueryClient, orderId: string): Promise<void> {
  const local = useCart.getState().orders[orderId]
  if (!local) return
  try {
    const detail = await getOrder(orderId)
    if (!OPEN.has(detail.status)) {
      dropOrder(orderId)
      return
    }
    const fresh = orderFromServer(detail, tableRefs(floorOf(qc), detail.tables), local)
    useCart.setState((s) => ({ orders: { ...s.orders, [orderId]: fresh } }))
  } catch {
    // Opening the table loads it again.
  }
}

/**
 * Tap a free table (prototype seat), on the floor plan or the free-tables bar: a new order sits
 * there at once, then Order. Resolves true once seated.
 */
export async function seatTable(qc: QueryClient, table: FloorTable & { section: string }): Promise<boolean> {
  let seated = false
  await once(async () => {
    try {
      const order = await post<SeatedOrder>(`tables/${table.id}/seat`)
      const ref = tableRef(table)
      openOrder(seatedOrder(order, ref, Date.now()))
      clearPick()
      toast(seatedMessage(ref, order.number))
      goTo('/order')
      seated = true
    } catch (error) {
      toast(messageOf(error, NO_SERVER_SEAT))
    } finally {
      void refreshFloor(qc)
    }
  })
  return seated
}

/** Tap an occupied table: its order as the server has it, then Order (F6 D4). */
export function openTable(qc: QueryClient, table: FloorTable): Promise<void> {
  const orderId = table.order?.id
  if (!orderId) return Promise.resolve()
  return once(async () => {
    const local = useCart.getState().orders[orderId]
    try {
      const detail = await getOrder(orderId)
      openOrder(orderFromServer(detail, tableRefs(floorOf(qc), detail.tables), local))
    } catch (error) {
      if (error instanceof ApiError && error.kind === 'network' && local) {
        // Out of reach: carry on with this terminal's copy.
        openOrder(local)
      } else {
        toast(messageOf(error, NO_SERVER_SEAT))
        void refreshFloor(qc)
        return
      }
    }
    clearPick()
    goTo('/order')
  })
}

/** Move table: "Order A-0119 moved from T2 to T4." */
export function moveOrderToTable(
  qc: QueryClient,
  pick: { orderId: string; number: string },
  table: FloorTable & { section: string },
): Promise<void> {
  return once(async () => {
    try {
      const result = await post<{ from: string; to: string }>(`orders/${pick.orderId}/move-table`, {
        table_id: table.id,
      })
      setOrderTables(pick.orderId, [tableRef(table)])
      if (useCart.getState().orders[pick.orderId])
        useCart.setState({ activeId: pick.orderId, orderType: 'dine_in' })
      clearPick()
      toast(`Order ${pick.number} moved from ${result.from} to ${result.to}.`)
      goTo('/order')
    } catch (error) {
      toast(messageOf(error, NO_SERVER_MOVE))
    } finally {
      void refreshFloor(qc)
    }
  })
}

async function release(qc: QueryClient, order: DraftOrder, quiet: boolean): Promise<void> {
  const codes = tableCodes(order.tables ?? [])
  try {
    const r = await post<{ reservation?: string | null }>(`orders/${order.id}/release`)
    dropOrder(order.id)
    // A seated reservation's empty table: the booking is Reserved again (prototype restoreReservation).
    const back = r?.reservation ? ` ${r.reservation} is reserved again with its advance.` : ''
    if (!quiet || back) toast(`Table ${codes} released.${back}`)
  } catch (error) {
    toast(messageOf(error, NO_SERVER_RELEASE))
  } finally {
    void refreshFloor(qc)
  }
}

/**
 * Clear on a table's order with nothing sent (prototype clear): with dishes, "Order cleared and
 * table T4 released." and Undo; the table is freed when Undo is no longer offered, so Undo needs
 * no server. With no dishes (Release table), "Table T4 released." at once.
 */
export function clearTableOrder(qc: QueryClient): void {
  const order = activeOrder()
  if (!order?.tables?.length) return
  if (!order.lines.length) {
    void once(() => release(qc, order, false))
    return
  }
  let cancelled = false
  const timer = window.setTimeout(
    () => {
      if (!cancelled) void release(qc, order, true)
    },
    Math.max(0, undoMs()),
  )
  clearForRelease(`Order cleared and table ${tableCodes(order.tables)} released.`, () => {
    cancelled = true
    window.clearTimeout(timer)
  })
}

/** Merge tables: "Tables T7 + T8 merged. One bill: LKR x." */
export function mergeTables(qc: QueryClient, money: (v: string) => string): Promise<void> {
  return once(async () => {
    const codes = usePick.getState().mergeSel
    const tables = allTables(floorOf(qc))
    const chosen = codes.flatMap((c) => tables.filter((t) => t.code === c))
    try {
      const order = await post<SeatedOrder>('tables/merge', { table_ids: chosen.map((t) => t.id) })
      usePick.setState({ mode: null, mergeSel: [] })
      const inFloorOrder = tables.filter((t) => codes.includes(t.code))
      toast(`Tables ${tableCodes(inFloorOrder)} merged. One bill: ${money(order.total)}.`)
      const orders = new Set(chosen.flatMap((t) => (t.order ? [t.order.id] : [])))
      orders.add(order.id)
      await Promise.all([...orders].map((id) => refreshLocal(qc, id)))
    } catch (error) {
      toast(messageOf(error, NO_SERVER_MOVE))
    } finally {
      void refreshFloor(qc)
    }
  })
}

/** Move items: the order as the server has it (F6 D3), for the dialog. */
export async function loadOrderForMove(table: FloorTable): Promise<OrderDetail | null> {
  if (!table.order) return null
  try {
    return await getOrder(table.order.id)
  } catch (error) {
    toast(messageOf(error, NO_SERVER_MOVE))
    return null
  }
}

/** Move items to a table: "3 items moved from T2 to T4." */
export async function moveItems(
  qc: QueryClient,
  orderId: string,
  tableId: string,
  moves: Array<{ line_id: string; quantity: number }>,
): Promise<boolean> {
  let done = false
  await once(async () => {
    try {
      const r = await post<{ count: number; from: string; to: string; to_order: SeatedOrder }>(
        `orders/${orderId}/move-items`,
        { table_id: tableId, moves },
      )
      toast(`${r.count} item${r.count === 1 ? '' : 's'} moved from ${r.from || 'the table'} to ${r.to}.`)
      await Promise.all([refreshLocal(qc, orderId), refreshLocal(qc, r.to_order.id)])
      done = true
    } catch (error) {
      toast(messageOf(error, NO_SERVER_MOVE))
    } finally {
      void refreshFloor(qc)
    }
  })
  return done
}

/** Separate tables: "T8 free again. All items stay on T7." */
export async function separateTables(qc: QueryClient, orderId: string): Promise<boolean> {
  let done = false
  await once(async () => {
    try {
      const r = await post<{ freed: string; kept: string }>(`orders/${orderId}/separate-tables`)
      toast(`${r.freed} free again. All items stay on ${r.kept}.`)
      await refreshLocal(qc, orderId)
      done = true
    } catch (error) {
      toast(messageOf(error, NO_SERVER_MOVE))
    } finally {
      void refreshFloor(qc)
    }
  })
  return done
}
