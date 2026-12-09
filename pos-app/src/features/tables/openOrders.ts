/*
 * What Open orders lists (prototype openOrders, upcomingRes; F8 D2), and the count on its
 * button: "Open orders (N)" counts the orders and the booked reservations.
 *
 * - Orders: those kept on this terminal with a dish or a table, and the floor plan's open orders
 *   this terminal doesn't hold (opened elsewhere), each once.
 * - Reservations: booked ones from today on, soonest first (Tables module only).
 */
import { useMemo } from 'react'
import { showOrder, useCart } from '@/stores/cart'
import { useTerminal } from '@/stores/terminal'
import { DEFAULT_RULES, payable, rulesFrom, totals } from '@/features/orders/cartRules'
import { orderLabel } from '@/features/orders/guest'
import { useFloor } from './api'
import { allTables } from './floor'
import { upcoming, type Reservation } from './reserve'
import { useReservations } from './reservations'
import type { FloorTable } from './types'

export interface OpenOrderRow {
  id: string
  label: string
  typeLabel: string
  number: string
  openedAt: number | null
  billed: boolean
  /** Decimal string. */
  total: string
  active: boolean
  /** This terminal holds it: show it. */
  local?: () => void
  /** Only on the floor plan: open its table. */
  table?: FloorTable & { section: string }
}

export function useOpenOrders(): { orders: OpenOrderRow[]; reservations: Reservation[]; tablesOn: boolean } {
  const config = useTerminal((s) => s.config)
  const settings = useTerminal((s) => s.settings)
  const tablesOn = config?.installation.modules.tables !== false
  const cart = useCart((s) => s.orders)
  const activeId = useCart((s) => s.activeId)
  const floor = useFloor(tablesOn)
  const reservations = useReservations(tablesOn)

  const orders = useMemo(() => {
    const types = config?.outlet.order_types ?? []
    const rules = settings ? rulesFrom(settings) : DEFAULT_RULES
    const typeOf = (code: string) => types.find((t) => t.type === code)
    const rows: OpenOrderRow[] = Object.values(cart)
      .filter((o) => o.lines.length > 0 || !!o.tables?.length)
      .map((o) => {
        const type = typeOf(o.type)
        const typeLabel = type?.label ?? o.type
        return {
          id: o.id,
          label: orderLabel(o, { typeLabel, tablesOn }),
          typeLabel,
          number: o.no ?? '',
          openedAt: o.openedAt,
          billed: !!o.billedAt,
          total: payable(totals(o.lines, o.discount, type?.service_charge_rate ?? '0', rules)),
          active: o.id === activeId,
          local: () => showOrder(o.id),
        }
      })
    const seen = new Set(rows.map((r) => r.id))
    const dineLabel = typeOf('dine_in')?.label ?? 'Dine-in'
    for (const t of allTables(floor.data)) {
      const o = t.order
      if (!o || seen.has(o.id)) continue
      seen.add(o.id)
      rows.push({
        id: o.id,
        label: `Table ${o.tables.join(' + ')}`,
        typeLabel: dineLabel,
        number: o.number,
        openedAt: o.opened_at ? Date.parse(o.opened_at) : null,
        billed: o.status === 'bill_printed',
        total: o.total,
        active: false,
        table: t,
      })
    }
    return rows
  }, [cart, activeId, floor.data, config, settings, tablesOn])

  return { orders, reservations: tablesOn ? upcoming(reservations.data ?? []) : [], tablesOn }
}

/** "Open orders (N)": orders and booked reservations. */
export function useOpenOrdersCount(): number {
  const { orders, reservations } = useOpenOrders()
  return orders.length + reservations.length
}
