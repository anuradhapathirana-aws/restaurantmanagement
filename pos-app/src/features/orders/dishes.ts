/*
 * Turning menu dishes into cart lines and dialog state (spec §2.3, §2.5): the price for the
 * order type, tax copied at the time of sale, option choices and the code keypad rule.
 */
import type { CSSProperties } from 'react'
import { KEYPAD_LIMITS, editBuf } from '@/components/pos'
import type { OrderTypeCode } from '@/lib/settings'
import { priceFor, type MenuIndex } from '@/features/menu/selectors'
import { POPULAR, type MenuItem, type ModifierGroup } from '@/features/menu/types'
import type { LineInput, LineOption } from './cartRules'

export interface CodeState {
  buf: string
  qty: number
  /** "2 × Ceylon Tea" after Add & next. */
  added: string
}

export interface OptionsState {
  item: MenuItem
  /** Chosen option ids per group, in the group's order. */
  sel: Record<string, string[]>
  note: string
  qty: number
}

/** The dish as a cart line input: its price for this order type, its station and tax rate. */
export function lineInput(index: MenuIndex, item: MenuItem, type: OrderTypeCode): LineInput {
  return {
    itemId: item.id,
    code: item.code,
    name: item.name,
    price: priceFor(item, type),
    stationId: item.station_id,
    taxRateId: item.tax_rate_id,
    taxRate: index.taxRates.get(item.tax_rate_id)?.rate ?? '0',
  }
}

/** The code display's rule (prototype ckey): 3 digits, C clears, ⌫ deletes. */
export const codeKey = (buf: string, key: string): string => editBuf(buf, key, KEYPAD_LIMITS.code.maxLength)

/** Single groups start on the default (else first) option; multi groups on their defaults. */
export function initialSelection(groups: ModifierGroup[], previous?: LineOption[]): Record<string, string[]> {
  const sel: Record<string, string[]> = {}
  for (const g of groups) {
    const prevIds = previous?.map((o) => o.id).filter((id) => g.options.some((o) => o.id === id))
    if (previous) {
      sel[g.id] =
        g.selection === 'single' ? [prevIds?.[0] ?? g.options[0]?.id ?? ''].filter(Boolean) : (prevIds ?? [])
      continue
    }
    const defaults = g.options.filter((o) => o.is_default).map((o) => o.id)
    sel[g.id] = g.selection === 'single' ? [defaults[0] ?? g.options[0]?.id ?? ''].filter(Boolean) : defaults
  }
  return sel
}

/** The chosen options in menu order (groups, then options), with their price changes. */
export function chosenOptions(groups: ModifierGroup[], sel: Record<string, string[]>): LineOption[] {
  return groups.flatMap((g) =>
    g.options
      .filter((o) => sel[g.id]?.includes(o.id))
      .map((o) => ({ id: o.id, name: o.name, delta: o.price_delta })),
  )
}

/** Category colours: light and dark from the menu (D4); Popular keeps its token. */

export function categoryColours(index: MenuIndex, categoryId: string): CSSProperties {
  if (categoryId === POPULAR) return { '--cl': 'var(--cat-pop)', '--cd': 'var(--cat-pop)' } as CSSProperties
  const c = index.menu.categories.find((x) => x.id === categoryId)
  return {
    '--cl': c?.colour_light ?? 'var(--primary)',
    '--cd': c?.colour_dark ?? 'var(--primary)',
  } as CSSProperties
}
