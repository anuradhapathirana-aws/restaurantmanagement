/*
 * Split the bill (spec §10; prototype splitParts, billSplitHTML, bsplit-*). Pure, the same maths as
 * the server (Billing\Support\SplitCalculator), so the preview shows the amounts the server saves:
 *
 * - Equal shares: the amount ÷ guests, cut down to the cent; the last guest takes the rest.
 * - By item: each guest's items × amount ÷ all items, to the cent; the last guest takes the rest.
 */
import { add, compare, divide, multiply, round, subtract } from '@/lib/money'
import type { CartLine } from '@/features/orders/cartRules'
import { lineAmount } from '@/features/orders/cartRules'

export type SplitMode = 'equal' | 'by_item'

export const MIN_GUESTS = 2
export const MAX_GUESTS = 8

export interface SplitPart {
  part: number
  label: string
  amount: string
  paid: boolean
}

/** A split bill on the cart. Unlocked until a part is paid, then the server keeps it (F10 D3). */
export interface BillSplit {
  mode: SplitMode
  guests: number
  /** Line id → guest (0-based), by item only. */
  assign: Record<string, number>
  parts: SplitPart[]
  /** A part is paid: no change to items, discounts or voids. */
  locked: boolean
}

/** Guests paying when the dialog opens: the order's guests, 2 to 8. */
export const defaultGuests = (guests: number): number =>
  Math.max(MIN_GUESTS, Math.min(guests || 2, MAX_GUESTS))

/** The parts, or null while an item has no guest (prototype splitParts). */
export function splitAmounts(
  mode: SplitMode,
  n: number,
  total: string,
  lines: CartLine[],
  assign: Record<string, number>,
): string[] | null {
  if (mode === 'equal') {
    // Each share floored to the cent; the last guest takes what's left.
    const each = divide(round(divide(multiply(total, 100), n, 10), 0, 'down'), 100, 2)
    return Array.from({ length: n }, (_, i) => (i < n - 1 ? each : subtract(total, multiply(each, n - 1))))
  }
  if (lines.some((l) => assign[l.id] === undefined)) return null
  const all = add('0', ...lines.map(lineAmount))
  const parts: string[] = []
  let given = '0'
  for (let g = 0; g < n; g++) {
    const mine = add('0', ...lines.filter((l) => assign[l.id] === g).map(lineAmount))
    const part =
      g < n - 1
        ? compare(all, 0) === 0
          ? '0.00'
          : divide(multiply(mine, total), all, 2)
        : subtract(total, given)
    parts.push(part)
    given = add(given, part)
  }
  return parts
}

export const unassignedCount = (lines: CartLine[], assign: Record<string, number>): number =>
  lines.filter((l) => assign[l.id] === undefined).length

/** By item: a guest with no item (prototype emptyGuest). */
export const hasEmptyGuest = (n: number, lines: CartLine[], assign: Record<string, number>): boolean =>
  Array.from({ length: n }, (_, g) => g).some((g) => !lines.some((l) => assign[l.id] === g))

/** "2 items not given to a guest yet." */
export const unassignedText = (count: number): string =>
  `${count} item${count === 1 ? '' : 's'} not given to a guest yet.`

export const EMPTY_GUEST = 'Every guest needs at least one item, or lower the number of guests.'

/** Assignments to guests above n are dropped when − lowers the count (prototype bsplit-n). */
export function trimAssign(assign: Record<string, number>, n: number): Record<string, number> {
  return Object.fromEntries(Object.entries(assign).filter(([, g]) => g < n))
}

export const partsFrom = (amounts: string[]): SplitPart[] =>
  amounts.map((amount, i) => ({ part: i + 1, label: `Guest ${i + 1}`, amount, paid: false }))

/** The next part to pay (prototype nextPart), or null. */
export const nextPart = (split: BillSplit | null | undefined): SplitPart | null =>
  split?.parts.find((p) => !p.paid) ?? null

/* The prototype's messages around a split bill. */
export const SPLIT_ITEMS =
  'Part of this bill is already paid. Take the remaining payments before changing it.'
export const SPLIT_REMOVED = 'Split removed because the order changed. Split it again before paying.'
export const SPLIT_DISCOUNT = 'Part of this bill is already paid. Discounts are closed for it.'
export const SPLIT_VOID_ORDER = 'Part of this bill is already paid, so it cannot be voided here.'
export const SPLIT_VOID_LINE = 'Part of this bill is already paid. Take the remaining payments first.'
export const SPLIT_AGAIN = 'This bill is already split and partly paid.'
