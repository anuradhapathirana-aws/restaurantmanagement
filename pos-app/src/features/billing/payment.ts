/*
 * The payment dialog's rules (spec §10; prototype payHTML, paidSum, tender-add, pay-done). Pure, so
 * the dialog and the tests share them. Amounts are lib/money.ts decimal strings. The server checks
 * the same rules again (Billing\Support\Tenders) and gives the official change and receipt.
 *
 * - Only cash can be more than what's left: it gives change. Other methods are capped at it.
 * - Complete with no tenders = one tender of the chosen method for the full amount.
 * - Cash rounding for cash payments only (money.cash_rounding, applies_to = cash_only): what cash
 *   has to cover is rounded to the step. Off by default, so the prototype shows none.
 */
import { add, compare, divide, multiply, round, subtract } from '@/lib/money'

export interface PayMethod {
  code: string
  name: string
  kind: 'cash' | 'card' | 'bank' | 'cheque' | 'voucher' | 'room_charge'
  reference_label: string | null
  /** Only cash: the amount may be more than what's left. */
  allows_change: boolean
}

export interface Tender {
  method: string
  name: string
  amount: string
  reference: string
}

export interface CashRounding {
  step: number
  down: boolean
}

/** The entry's placeholder for each reference field (prototype payref). */
export const REFERENCE_PLACEHOLDER: Record<string, string> = {
  voucher: 'e.g. GV-2026-0042',
  cheque: 'e.g. 004512, BOC',
  bank: 'e.g. bank reference',
}

export const max0 = (v: string): string => (compare(v, 0) > 0 ? v : '0')

export const paidSum = (tenders: Tender[]): string => add('0', ...tenders.map((t) => t.amount))

const roundCash = (amount: string, r: CashRounding): string =>
  multiply(round(divide(amount, r.step, 10), 0, r.down ? 'down' : 'half_up'), r.step)

/**
 * What still has to be paid. With cash rounding, once cash is in play (a cash tender, or cash
 * chosen to pay the rest), what cash covers is rounded.
 */
export function leftToPay(
  due: string,
  tenders: Tender[],
  methods: PayMethod[],
  rounding: CashRounding | null = null,
  cashNext = false,
): string {
  const left = subtract(due, paidSum(tenders))
  if (!rounding) return left
  const isCash = (code: string) => !!methods.find((m) => m.code === code)?.allows_change
  const cashIn = tenders.some((t) => isCash(t.method))
  if (!cashIn && !cashNext) return left
  const nonCash = add('0', ...tenders.filter((t) => !isCash(t.method)).map((t) => t.amount))
  const cashDue = subtract(due, nonCash)
  if (compare(cashDue, 0) <= 0) return left
  return add(left, subtract(roundCash(cashDue, rounding), cashDue))
}

/** The amount on the display: what was keyed, else what's left (prototype entry). */
export const entryOf = (buf: string, left: string): string => (buf ? buf : max0(left))

/** Exact, next 1,000, next 5,000, 20,000: only those at least what's left, no repeats, at most 4. */
export function quickAmounts(left: string): string[] {
  const up = (step: number) => multiply(round(divide(left, step, 10), 0, 'up'), step)
  const out: string[] = []
  for (const v of [left, up(1000), up(5000), '20000']) {
    if (compare(v, left) >= 0 && !out.some((o) => compare(o, v) === 0)) out.push(v)
  }
  return out.slice(0, 4)
}

/** Add LKR x as …: is there something to add (prototype canAdd)? */
export const canAdd = (left: string, entry: string, method: PayMethod | undefined): boolean =>
  !!method && method.kind !== 'room_charge' && compare(left, 0) > 0 && compare(entry, 0) > 0

/** The amount Add puts in: cash as keyed, any other method at most what's left. */
export const addAmount = (entry: string, left: string, method: PayMethod): string =>
  method.allows_change || compare(entry, left) <= 0 ? entry : left

/** Complete payment is on once it's paid, or the entry covers what's left (prototype done). */
export const canComplete = (left: string, entry: string, method: PayMethod | undefined): boolean =>
  compare(left, 0) <= 0 || (canAdd(left, entry, method) && compare(entry, left) >= 0)

/** Complete payment: the tenders to send, the current entry added when it pays the rest. */
export function finalTenders(
  tenders: Tender[],
  left: string,
  entry: string,
  method: PayMethod,
  reference: string,
): Tender[] {
  if (compare(left, 0) <= 0) return tenders
  if (!canAdd(left, entry, method) || compare(entry, left) < 0) return tenders
  return [
    ...tenders,
    { method: method.code, name: method.name, amount: addAmount(entry, left, method), reference },
  ]
}

/** "Paid by cash and visa" (prototype how). */
export const paidBy = (names: string[]): string =>
  `Paid by ${names.map((n) => n.toLowerCase()).join(' and ')}`
