/*
 * Money as decimal strings, never floats (CLAUDE.md, Money; spec §0.6).
 *
 * The API sends amounts as strings such as "1650.00". This module adds them up and
 * formats them for instant feedback only; the server recalculates every total with
 * brick/math BigDecimal and the same rounding mode (configuration-plan §5).
 * Internally a value is a BigInt with a decimal scale: 12.5 = { v: 125n, s: 1 }.
 */

export type RoundingMode = 'half_up' | 'half_even' | 'up' | 'down'

/** How money is shown: from the locale.* and money.* settings (lib/settings.ts). */
export interface MoneyFormat {
  symbol: string
  symbolPosition: 'before' | 'after'
  thousandSeparator: string
  decimalSeparator: string
  /** money.decimals: places for totals, payments and reports. */
  decimals: number
  roundingMode: RoundingMode
}

interface Dec {
  v: bigint
  s: number
}

const DECIMAL = /^([+-])?(\d+)(?:\.(\d+))?$/

const pow10 = (n: number): bigint => 10n ** BigInt(n)

function parse(value: string | number): Dec {
  if (typeof value === 'number') {
    if (!Number.isSafeInteger(value)) {
      throw new TypeError(`Money must be a decimal string, not the float ${value}`)
    }
    return { v: BigInt(value), s: 0 }
  }
  const m = DECIMAL.exec(value.trim())
  if (!m) {
    throw new TypeError(`Not a decimal amount: "${value}"`)
  }
  const frac = m[3] ?? ''
  const v = BigInt((m[2] ?? '0') + frac)
  return { v: m[1] === '-' ? -v : v, s: frac.length }
}

function rescale(d: Dec, s: number): bigint {
  return d.v * pow10(s - d.s)
}

function toText(d: Dec): string {
  const neg = d.v < 0n
  const digits = (neg ? -d.v : d.v).toString().padStart(d.s + 1, '0')
  const int = digits.slice(0, digits.length - d.s)
  const frac = d.s > 0 ? '.' + digits.slice(digits.length - d.s) : ''
  return (neg ? '-' : '') + int + frac
}

function roundDec(d: Dec, places: number, mode: RoundingMode): Dec {
  if (d.s <= places) {
    return { v: rescale(d, places), s: places }
  }
  const factor = pow10(d.s - places)
  const q = d.v / factor // BigInt division truncates toward zero
  const r = d.v % factor
  if (r === 0n) {
    return { v: q, s: places }
  }
  const sign = d.v < 0n ? -1n : 1n
  const twice = (r < 0n ? -r : r) * 2n
  let away: boolean
  switch (mode) {
    case 'down':
      away = false
      break
    case 'up':
      away = true
      break
    case 'half_up':
      away = twice >= factor
      break
    case 'half_even':
      away = twice > factor || (twice === factor && q % 2n !== 0n)
      break
  }
  return { v: away ? q + sign : q, s: places }
}

/** Exact sum. The result keeps the largest number of decimals of its inputs. */
export function add(...values: Array<string | number>): string {
  const ds = values.map(parse)
  const s = Math.max(0, ...ds.map((d) => d.s))
  return toText({ v: ds.reduce((sum, d) => sum + rescale(d, s), 0n), s })
}

/** Exact difference a − b. */
export function subtract(a: string | number, b: string | number): string {
  const x = parse(a)
  const y = parse(b)
  const s = Math.max(x.s, y.s)
  return toText({ v: rescale(x, s) - rescale(y, s), s })
}

/** Exact product, e.g. a unit price times a quantity. */
export function multiply(a: string | number, b: string | number): string {
  const x = parse(a)
  const y = parse(b)
  return toText({ v: x.v * y.v, s: x.s + y.s })
}

/** Round to `places` decimals with a rounding mode. Half up goes away from zero, like the server. */
export function round(value: string | number, places: number, mode: RoundingMode = 'half_up'): string {
  return toText(roundDec(parse(value), places, mode))
}

/** R(amount × rate / 100): a percentage such as a 10% service charge or 18% VAT. */
export function percentOf(
  amount: string | number,
  ratePercent: string | number,
  places: number,
  mode: RoundingMode = 'half_up',
): string {
  const x = parse(amount)
  const r = parse(ratePercent)
  return toText(roundDec({ v: x.v * r.v, s: x.s + r.s + 2 }, places, mode))
}

/** a ÷ b rounded to `places` decimals, e.g. a share of the service charge. Throws on b = 0. */
export function divide(
  a: string | number,
  b: string | number,
  places: number,
  mode: RoundingMode = 'half_up',
): string {
  const x = parse(a)
  const y = parse(b)
  if (y.v === 0n) throw new RangeError('Division by zero')
  // x / y = (x.v / 10^x.s) / (y.v / 10^y.s); scale the numerator so the quotient has `places` + 1 extra digits.
  const extra = 6
  let num = x.v * pow10(y.s + places + extra)
  let den = y.v * pow10(x.s)
  if (den < 0n) {
    num = -num
    den = -den
  }
  // Truncated quotient with enough digits; the remainder decides any tie exactly.
  const q = num / den
  const exact = num % den === 0n
  const scaled: Dec = { v: q, s: places + extra }
  if (exact) return toText(roundDec(scaled, places, mode))
  // Not exact: nudge past any tie, away from the truncation, so half modes round the right way.
  const nudged: Dec = { v: q * 10n + (num < 0n ? -1n : 1n), s: places + extra + 1 }
  return toText(roundDec(nudged, places, mode))
}

/** -1, 0 or 1. */
export function compare(a: string | number, b: string | number): -1 | 0 | 1 {
  const x = parse(a)
  const y = parse(b)
  const s = Math.max(x.s, y.s)
  const diff = rescale(x, s) - rescale(y, s)
  return diff < 0n ? -1 : diff > 0n ? 1 : 0
}

export const isZero = (value: string | number): boolean => compare(value, 0) === 0

function group(int: string, separator: string): string {
  return int.replace(/\B(?=(\d{3})+(?!\d))/g, separator)
}

function withSymbol(text: string, f: MoneyFormat): string {
  const neg = text.startsWith('-')
  const body = neg ? text.slice(1) : text
  const shown = f.symbolPosition === 'before' ? `${f.symbol} ${body}` : `${body} ${f.symbol}`
  return neg ? `-${shown}` : shown
}

/** The number alone, with separators: 12,084.38. */
export function formatNumber(value: string | number, f: MoneyFormat, places = f.decimals): string {
  const text = round(value, places, f.roundingMode)
  const neg = text.startsWith('-')
  const [int = '0', frac] = (neg ? text.slice(1) : text).split('.')
  const out = group(int, f.thousandSeparator) + (frac ? f.decimalSeparator + frac : '')
  return neg && /[1-9]/.test(out) ? `-${out}` : out
}

/** Totals, payments and reports: LKR 12,084.38. */
export function formatMoney(value: string | number, f: MoneyFormat): string {
  return withSymbol(formatNumber(value, f), f)
}

/** Dish tiles and lists: whole rupees, LKR 1,650. */
export function formatWhole(value: string | number, f: MoneyFormat): string {
  return withSymbol(formatNumber(value, f, 0), f)
}
