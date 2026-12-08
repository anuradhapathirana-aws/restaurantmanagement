/*
 * The cashier discount limit and the discount keypads (spec §9; prototype discOver, dkey, lnp).
 * The server checks the limit again; this only decides what the dialog says and asks.
 */
import { compare, divide, multiply, subtract } from '@/lib/money'
import type { Settings } from '@/lib/settings'
import type { Totals } from '@/features/orders/cartRules'

export type DiscountKind = 'percent' | 'amount'

/** discounts.cashier_limit_percent (10). */
export const cashierLimit = (settings: Settings | null): string =>
  settings?.string('discounts.cashier_limit_percent') || '10'

/** What an order discount works on: the subtotal less the line discounts. */
export const discountBase = (t: Totals): string => subtract(t.subtotal, t.lineDiscountTotal)

/**
 * Above the limit: a percent over it, or an amount over that share of what is left after line
 * discounts (prototype discOver).
 */
export function isOverLimit(kind: DiscountKind, value: string, base: string, limit: string): boolean {
  if (compare(value, 0) <= 0) return false
  return kind === 'percent'
    ? compare(value, limit) > 0
    : compare(value, divide(multiply(base, limit), 100, 4)) > 0
}

/** The largest value the keypad takes: 100%, or the whole LKR left (prototype dkey). */
export function discountMax(kind: DiscountKind, base: string): number {
  return kind === 'percent' ? 100 : Math.max(0, Math.floor(Number(base)))
}
