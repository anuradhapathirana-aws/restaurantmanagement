/*
 * Lookups over the cached menu, built once per menu version (prototype ITEM, BY_CODE,
 * BY_BARCODE, inCat, itemsHTML's search). Never per tap.
 */
import type { OrderTypeCode } from '@/lib/settings'
import {
  POPULAR,
  type BuffetSession,
  type Menu,
  type MenuItem,
  type ModifierGroup,
  type Station,
  type TaxRate,
} from './types'

export interface MenuIndex {
  menu: Menu
  byId: Map<string, MenuItem>
  byCode: Map<string, MenuItem>
  byBarcode: Map<string, MenuItem>
  groups: Map<string, ModifierGroup>
  stations: Map<string, Station>
  taxRates: Map<string, TaxRate>
  /** Category id (or POPULAR) → its dishes in menu order. */
  byCategory: Map<string, MenuItem[]>
  /** The outlet's buffet sessions in chip order. */
  buffetSessions: BuffetSession[]
  /** Cover dish id → its session and guest kind. */
  covers: Map<string, { session: BuffetSession; kind: GuestKind }>
}

export type GuestKind = 'adult' | 'child'

export function indexMenu(menu: Menu): MenuIndex {
  const byId = new Map(menu.items.map((i) => [i.id, i]))
  const byCategory = new Map<string, MenuItem[]>()
  byCategory.set(
    POPULAR,
    menu.popular.flatMap((id) => byId.get(id) ?? []),
  )
  for (const c of menu.categories) byCategory.set(c.id, [])
  for (const item of menu.items) byCategory.get(item.category_id)?.push(item)
  const buffetSessions = menu.buffet_sessions ?? []
  const covers = new Map<string, { session: BuffetSession; kind: GuestKind }>()
  for (const s of buffetSessions) {
    covers.set(s.adult_item_id, { session: s, kind: 'adult' })
    covers.set(s.child_item_id, { session: s, kind: 'child' })
  }
  return {
    menu,
    byId,
    byCode: new Map(menu.items.map((i) => [i.code, i])),
    byBarcode: new Map(menu.items.flatMap((i) => (i.barcode ? [[i.barcode, i] as const] : []))),
    groups: new Map(menu.modifier_groups.map((g) => [g.id, g])),
    stations: new Map(menu.stations.map((s) => [s.id, s])),
    taxRates: new Map(menu.tax_rates.map((t) => [t.id, t])),
    byCategory,
    buffetSessions,
    covers,
  }
}

/** Name contains the text, or the code starts with it (prototype itemsHTML). */
export function searchItems(index: MenuIndex, query: string): MenuItem[] {
  const q = query.trim().toLowerCase()
  if (!q) return []
  return index.menu.items.filter((i) => i.name.toLowerCase().includes(q) || i.code.startsWith(q))
}

/** The dish's price for this order type; the server already resolved it. */
export function priceFor(item: MenuItem, type: OrderTypeCode): string {
  return item.prices[type] ?? item.prices.dine_in ?? '0.00'
}

/** kitchen, bar, or null for a dish that goes to no station (buffet covers). */
export function stationOf(index: MenuIndex, item: MenuItem): Station | null {
  return item.station_id ? (index.stations.get(item.station_id) ?? null) : null
}

export function itemGroups(index: MenuIndex, item: MenuItem): ModifierGroup[] {
  return item.modifier_group_ids.flatMap((id) => index.groups.get(id) ?? [])
}
