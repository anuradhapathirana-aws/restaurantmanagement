/*
 * GET /api/menu (backend MenuForTerminal): the outlet's menu as this terminal caches it.
 * Money is decimal strings; prices are already resolved per order type by the server.
 */
import type { OrderTypeCode } from '@/lib/settings'

export interface MenuCategory {
  id: string
  name: string
  colour_light: string
  colour_dark: string
}

export type MenuItemKind = 'dish' | 'drink' | 'retail' | 'buffet_cover' | 'other'

export interface MenuItem {
  id: string
  category_id: string
  /** The 3-digit code printed on the menu (spec §2.3). */
  code: string
  name: string
  kind: MenuItemKind
  barcode: string | null
  prices: Partial<Record<OrderTypeCode, string>>
  /** Null: goes to no station (buffet covers). */
  station_id: string | null
  available: boolean
  tax_rate_id: string
  modifier_group_ids: string[]
}

export interface ModifierOption {
  id: string
  name: string
  /** "+350.00", "-150.00" or "0.00". */
  price_delta: string
  is_default: boolean
}

export interface ModifierGroup {
  id: string
  name: string
  selection: 'single' | 'multi'
  min_select: number
  max_select: number | null
  options: ModifierOption[]
}

export interface Station {
  id: string
  /** kitchen | bar (the KOT and BOT stations of the prototype); later features may add more. */
  code: string
  name: string
}

export interface TaxRate {
  id: string
  name: string
  rate: string
}

/** A buffet session of the outlet (spec §4): its hours and its adult and child cover dishes. */
export interface BuffetSession {
  id: string
  /** "Lunch" */
  name: string
  /** "12:00" */
  starts_at: string
  ends_at: string
  adult_item_id: string
  child_item_id: string
}

export interface Menu {
  version: number
  categories: MenuCategory[]
  /** Item ids in their Popular order (an admin setting per outlet). */
  popular: string[]
  stations: Station[]
  items: MenuItem[]
  modifier_groups: ModifierGroup[]
  tax_rates: TaxRate[]
  /** In chip order. Missing in a menu cached before F4. */
  buffet_sessions?: BuffetSession[]
}

/** The Popular list shows as the first category; it has no row of its own on the server. */
export const POPULAR = 'popular'
