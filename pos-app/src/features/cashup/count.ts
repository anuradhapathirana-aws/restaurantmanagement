/*
 * Counting the drawer (spec §11; prototype cashupView, dsel, dstep, ck, cnext, cash-clear). Pure, so
 * the screen and the tests share it. Denominations are the cashup.denominations setting as decimal
 * strings ("5000.00"); amounts are lib/money.ts decimal strings. The server works the difference out
 * again on Close shift.
 */
import { editBuf } from '@/components/pos'
import type { KeypadKey } from '@/components/pos/keypadRules'
import { add, compare, multiply, subtract } from '@/lib/money'

/** How many of each denomination, by denomination ("5000.00" → 3). Absent means 0. */
export type Counts = Record<string, number>

export interface CountState {
  counts: Counts
  /** The denomination the keypad keys into. */
  sel: string
  /** What the keypad has typed for it since it was picked. */
  buf: string
}

/** The keypad takes up to 4 digits (prototype ck: editBuf(buf, k, 4)). */
export const COUNT_MAX_DIGITS = 4

export const emptyCount = (denominations: string[]): CountState => ({
  counts: {},
  sel: denominations[0] ?? '',
  buf: '',
})

/** "Note" from 20 up, "Coin" below (prototype: d >= 20). */
export const isNote = (denomination: string): boolean => compare(denomination, 20) >= 0

export const quantity = (state: CountState, denomination: string): number => state.counts[denomination] ?? 0

/** Tap a row: it becomes the one the keypad keys into (dsel). */
export const select = (state: CountState, denomination: string): CountState => ({
  ...state,
  sel: denomination,
  buf: '',
})

/** − or + on a row: never below 0, and the row is picked (dstep). */
export function step(state: CountState, denomination: string, by: 1 | -1): CountState {
  const next = Math.max(0, quantity(state, denomination) + by)
  return { counts: { ...state.counts, [denomination]: next }, sel: denomination, buf: '' }
}

/** A keypad key: the typed number replaces the picked row's count (ck). */
export function key(state: CountState, k: KeypadKey): CountState {
  const buf = editBuf(state.buf, k, COUNT_MAX_DIGITS)
  return { ...state, buf, counts: { ...state.counts, [state.sel]: Number(buf) || 0 } }
}

/** Next denomination, back to the first after the last (cnext). */
export function next(state: CountState, denominations: string[]): CountState {
  const i = denominations.indexOf(state.sel)
  return { ...state, sel: denominations[(i + 1) % denominations.length] ?? state.sel, buf: '' }
}

/** Clear all: the counts go, the picked row stays (cash-clear). */
export const clear = (state: CountState): CountState => ({ ...state, counts: {}, buf: '' })

export const rowAmount = (state: CountState, denomination: string): string =>
  multiply(denomination, quantity(state, denomination))

/** "Counted in drawer". */
export const counted = (state: CountState, denominations: string[]): string =>
  add('0', ...denominations.map((d) => rowAmount(state, d)))

export type VarianceKind = 'ok' | 'short' | 'over'

/** The Difference chip: under 1 either way is Balanced (prototype varCls). */
export function variance(countedCash: string, expected: string): { kind: VarianceKind; amount: string } {
  const diff = subtract(countedCash, expected)
  const amount = compare(diff, 0) < 0 ? subtract('0', diff) : diff
  if (compare(amount, 1) < 0) return { kind: 'ok', amount }
  return { kind: compare(diff, 0) < 0 ? 'short' : 'over', amount }
}

/** The rows Close shift sends: every denomination counted above 0. */
export const countRows = (
  state: CountState,
  denominations: string[],
): Array<{ denomination: string; quantity: number }> =>
  denominations
    .filter((d) => quantity(state, d) > 0)
    .map((d) => ({ denomination: d, quantity: quantity(state, d) }))
