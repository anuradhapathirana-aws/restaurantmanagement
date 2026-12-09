/*
 * Cart rules (spec §2.4, §2.7; prototype addLine, totals, unsentCount, cartHTML's help).
 * Pure functions over plain data, so the store, the screen and the tests share them.
 *
 * totals() takes the same steps as the server's OrderTotals (configuration-plan §5) with
 * lib/money.ts decimal strings, so the cart shows the server's numbers to the cent. The
 * server still computes the official result when the order is saved.
 */
import { add, compare, divide, multiply, round, subtract, type RoundingMode } from '@/lib/money'
import type { OrderTypeCode, Settings } from '@/lib/settings'
import type { BillSplit } from '@/features/billing/split'

export interface LineOption {
  id: string
  name: string
  /** Price change of this option: "350.00", "-150.00". */
  delta: string
}

export interface CartLine {
  id: string
  /** Same dish + options + note = same key: a repeat tap merges into the line. */
  key: string
  itemId: string
  code: string
  name: string
  /** Unit price including the options, copied when the dish is added. */
  unit: string
  qty: number
  /** Line discount in percent ("0" when none). */
  discountPercent: string
  /**
   * The manager's approval of a discount above the cashier limit (F9). Kept with the cart and
   * sent with Send: it records a decision for this line and this percent only, so it is safe in
   * the terminal database (owner's decision, F9 session 3).
   */
  discountApprovalId?: string | null
  options: LineOption[]
  note: string
  stationId: string | null
  /** KOT/BOT number once sent (F5). "Buffet" for dishes that go to no station. */
  ticket: string | null
  taxRateId: string
  taxRate: string
  /** A buffet order's cover line (spec §4): which counter it follows. */
  guestKind?: 'adult' | 'child'
}

export interface OrderDiscount {
  type: 'percent' | 'amount'
  value: string
  /** The reason chip (F9). */
  reasonId?: string | null
  /** The manager's approval, when above the cashier limit (F9; see CartLine.discountApprovalId). */
  approvalId?: string | null
}

export interface DraftOrder {
  id: string
  type: OrderTypeCode
  /** From the server when the order is first saved (Send, Hold, Print bill: decision D1). */
  no: string | null
  lines: CartLine[]
  note: string
  openedAt: number
  discount: OrderDiscount | null
  /** The context bar's fields (spec §3; prototype o.customer). */
  customer: GuestDetails
  /** Guests: the Dine-in stepper without tables (spec §3), adults + children on a buffet order (F4). */
  guests: number
  /** A buffet order's session and counters (spec §4); null on every other type. */
  buffet: BuffetState | null
  /** Dine-in with the Tables module: the tables it sits at, primary first (F6). */
  tables?: TableRef[]
  /**
   * The guests and note as the server last had them (an order opened from a table, F6 D4):
   * a change made here since then is kept when the order is opened again; otherwise the
   * server's newer values win (another terminal's Send, a merge).
   */
  base?: { guests: number; note: string }
  /** When the bill was printed (F10): the order shows "Bill printed" until something changes. */
  billedAt?: number | null
  /** A split bill (F10): on this terminal until a part is paid, then on the server too. */
  split?: BillSplit | null
  /** A seated reservation's advance (F8): "Advance ADV-000231 −5,000.00", then Balance due. */
  advance?: OrderAdvance | null
}

/** The advance on an order, as the server put it there when the reservation was seated. */
export interface OrderAdvance {
  number: string
  /** Decimal string. */
  amount: string
  reservationId: string
  /** "RS-0012": for "RS-0012 is reserved again with its advance." */
  reservation: string | null
}

/** A table as the cart keeps it on a dine-in order (F6). */
export interface TableRef {
  id: string
  code: string
  section: string
  seats: number
  shape: 'rect' | 'round' | 'u_shape' | 't_shape' | 'long'
}

export interface BuffetState {
  /** Null until the cashier changes something: the screen shows the session running now. */
  sessionId: string | null
  adults: number
  children: number
}

/** Prototype o.customer: every type's fields, so switching tabs keeps what was typed. */
export interface GuestDetails {
  name: string
  phone: string
  address: string
  /** PickMe / Uber Eats order no. */
  ref: string
  /** Pickup at, as typed ("20:15"). */
  time: string
  /** Room service: the booked room (F12). */
  room: string
  /** Save to guest list (spec §3.1). */
  save: boolean
}

/** What a tap adds: the dish as the menu has it now, with its price for this order type. */
export interface LineInput {
  itemId: string
  code: string
  name: string
  price: string
  stationId: string | null
  taxRateId: string
  taxRate: string
}

/** A line that went to a station (or a buffet line, which never does) can't change. */
export const isSent = (l: CartLine): boolean => l.ticket !== null && l.ticket !== BUFFET_TICKET

/** Dishes with no station are never sent; the prototype marks them "Buffet" at once (§4). */
export const BUFFET_TICKET = 'Buffet'

export const lineKey = (itemId: string, options: LineOption[], note: string): string =>
  `${itemId}|${options.map((o) => o.id).join(',')}|${note}`

export const unitPrice = (price: string, options: LineOption[]): string =>
  add(price, ...options.map((o) => o.delta))

export const lineAmount = (l: CartLine): string => {
  const gross = multiply(l.unit, l.qty)
  return subtract(gross, divide(multiply(gross, l.discountPercent), 100, 10))
}

export interface AddResult {
  order: DraftOrder
  line: CartLine
  /** A new line was made (not merged into an existing one). */
  created: boolean
}

/**
 * Add qty of a dish (§2.4): merge into an open line with the same options and note and no
 * discount; otherwise a new line at the end. Sent lines never change.
 */
export function addLine(
  order: DraftOrder,
  input: LineInput,
  qty: number,
  options: LineOption[],
  note: string,
  newId: () => string,
): AddResult {
  const key = lineKey(input.itemId, options, note)
  const unit = unitPrice(input.price, options)
  // A price or tax change since the line was added starts a new line at the new price.
  const existing = order.lines.find(
    (l) =>
      !isSent(l) &&
      compare(l.discountPercent, 0) === 0 &&
      l.key === key &&
      compare(l.unit, unit) === 0 &&
      l.taxRateId === input.taxRateId &&
      compare(l.taxRate, input.taxRate) === 0,
  )
  if (existing) {
    const line = { ...existing, qty: existing.qty + qty }
    return {
      order: { ...order, lines: order.lines.map((l) => (l === existing ? line : l)) },
      line,
      created: false,
    }
  }
  const line: CartLine = {
    id: newId(),
    key,
    itemId: input.itemId,
    code: input.code,
    name: input.name,
    unit,
    qty,
    discountPercent: '0',
    options,
    note,
    stationId: input.stationId,
    ticket: input.stationId === null ? BUFFET_TICKET : null,
    taxRateId: input.taxRateId,
    taxRate: input.taxRate,
  }
  return { order: { ...order, lines: [...order.lines, line] }, line, created: true }
}

/** How many of this dish already went to a station (the new-round toast, §2.4). */
export const sentQuantity = (order: DraftOrder, itemId: string): number =>
  order.lines.filter((l) => l.itemId === itemId && isSent(l)).reduce((n, l) => n + l.qty, 0)

/** Lines not sent yet: the Send badge and the step guide. Buffet lines count as sent. */
export const unsentCount = (order: DraftOrder): number => order.lines.filter((l) => l.ticket === null).length

/** The newest unsent, undiscounted line of a dish: the options dialog starts from its choices. */
export const lastOpenLine = (order: DraftOrder, itemId: string): CartLine | undefined =>
  order.lines.findLast((l) => l.itemId === itemId && l.ticket === null && compare(l.discountPercent, 0) === 0)

/** The tile badge: "2 in order", or "2 sent + 1" when the order has both (spec §2.2). */
export function tileBadges(order: DraftOrder | null): Map<string, string> {
  const inOrder = new Map<string, number>()
  const sent = new Map<string, number>()
  const fresh = new Map<string, number>()
  for (const l of order?.lines ?? []) {
    inOrder.set(l.itemId, (inOrder.get(l.itemId) ?? 0) + l.qty)
    const bag = isSent(l) ? sent : fresh
    bag.set(l.itemId, (bag.get(l.itemId) ?? 0) + l.qty)
  }
  const out = new Map<string, string>()
  for (const [id, n] of inOrder) {
    const s = sent.get(id)
    const f = fresh.get(id)
    out.set(id, s && f ? `${s} sent + ${f}` : `${n} in order`)
  }
  return out
}

/* ---------------- totals (configuration-plan §5; backend OrderTotals) ---------------- */

export interface TotalsRules {
  decimals: number
  roundingMode: RoundingMode
  taxPerLine: boolean
  pricesIncludeTax: boolean
  serviceTaxable: boolean
  cashRoundAll: boolean
  cashStep: number
  cashRoundDown: boolean
}

export const DEFAULT_RULES: TotalsRules = {
  decimals: 2,
  roundingMode: 'half_up',
  taxPerLine: false,
  pricesIncludeTax: false,
  serviceTaxable: true,
  cashRoundAll: false,
  cashStep: 1,
  cashRoundDown: false,
}

export function rulesFrom(settings: Settings): TotalsRules {
  return {
    decimals: settings.int('money.decimals'),
    roundingMode: settings.string('money.rounding_mode') as RoundingMode,
    taxPerLine: settings.string('tax.rounding_level') === 'per_line',
    pricesIncludeTax: settings.bool('tax.prices_include_tax'),
    serviceTaxable: settings.bool('tax.service_charge_taxable'),
    cashRoundAll:
      settings.bool('money.cash_rounding.enabled') &&
      settings.string('money.cash_rounding.applies_to') === 'all',
    cashStep: Math.max(1, settings.int('money.cash_rounding.step')),
    cashRoundDown: settings.string('money.cash_rounding.method') === 'down',
  }
}

export interface TaxLine {
  rate: string
  taxable: string
  tax: string
}

export interface Totals {
  subtotal: string
  lineDiscountTotal: string
  orderDiscount: string
  /** Line + order discount, rounded once: the cart's Discount row. */
  discount: string
  net: string
  service: string
  taxLines: Map<string, TaxLine>
  tax: string
  total: string
  /** Cash rounding of the bill (applies_to = all), else 0. */
  rounding: string
}

const WORK = 10
const sum = (values: string[]): string => add('0', ...values)
const max = (a: string, b: string) => (compare(a, b) >= 0 ? a : b)
const min = (a: string, b: string) => (compare(a, b) <= 0 ? a : b)

/** Splits an amount in proportion to the weights; the last share takes what is left. */
function shares(amount: string, weights: string[]): string[] {
  const total = sum(weights)
  let given = '0'
  return weights.map((w, i) => {
    const share =
      i === weights.length - 1
        ? subtract(amount, given)
        : compare(total, 0) === 0
          ? '0'
          : divide(multiply(amount, w), total, WORK)
    given = add(given, share)
    return share
  })
}

export function totals(
  lines: Array<Pick<CartLine, 'unit' | 'qty' | 'discountPercent' | 'taxRateId' | 'taxRate'>>,
  discount: OrderDiscount | null,
  serviceRate: string,
  rules: TotalsRules = DEFAULT_RULES,
): Totals {
  const r = (x: string) => round(x, rules.decimals, rules.roundingMode)
  const taxOn = (amount: string, rate: string) =>
    rules.pricesIncludeTax
      ? divide(multiply(amount, rate), add(100, rate), WORK)
      : divide(multiply(amount, rate), 100, WORK)

  // 1–2. Subtotal; line discounts rounded once on their sum.
  const gross = lines.map((l) => multiply(l.unit, l.qty))
  const raw = lines.map((l, i) => divide(multiply(gross[i] ?? '0', l.discountPercent), 100, WORK))
  const subtotal = sum(gross)
  const lineDiscount = r(sum(raw))

  // 3. Order discount on what is left, never more than that.
  const left = subtract(subtotal, lineDiscount)
  let orderDiscount =
    discount?.type === 'percent'
      ? min(r(divide(multiply(left, discount.value), 100, WORK)), left)
      : discount?.type === 'amount'
        ? min(discount.value, left)
        : '0'
  orderDiscount = max(orderDiscount, '0')

  // 4–5. Net and service.
  const net = subtract(subtotal, r(add(lineDiscount, orderDiscount)))
  const service = r(divide(multiply(net, serviceRate), 100, WORK))

  // 6. Tax per rate on each line's share of net and service (backend OrderTotals).
  const netShares = shares(
    net,
    gross.map((g, i) => subtract(g, raw[i] ?? '0')),
  )
  const serviceShares = rules.serviceTaxable ? shares(service, netShares) : netShares.map(() => '0')
  const groups = new Map<string, { rate: string; taxable: string; tax: string }>()
  lines.forEach((l, i) => {
    const taxable = add(netShares[i] ?? '0', serviceShares[i] ?? '0')
    const g = groups.get(l.taxRateId) ?? { rate: l.taxRate, taxable: '0', tax: '0' }
    g.taxable = add(g.taxable, taxable)
    if (rules.taxPerLine) g.tax = add(g.tax, r(taxOn(taxable, l.taxRate)))
    groups.set(l.taxRateId, g)
  })
  const taxLines = new Map<string, TaxLine>()
  let tax = '0'
  for (const [id, g] of groups) {
    const groupTax = rules.taxPerLine ? r(g.tax) : r(taxOn(g.taxable, g.rate))
    tax = add(tax, groupTax)
    taxLines.set(id, { rate: round(g.rate, 2), taxable: r(g.taxable), tax: groupTax })
  }

  // 7. Total; tax-inclusive prices already hold the tax.
  const total = r(add(net, service, rules.pricesIncludeTax ? '0' : tax))

  // 8. Cash rounding of the bill itself, only when it applies to every payment.
  let rounding = '0'
  if (rules.cashRoundAll) {
    const steps = divide(total, rules.cashStep, 0, rules.cashRoundDown ? 'down' : 'half_up')
    rounding = subtract(multiply(steps, rules.cashStep), total)
  }

  return {
    subtotal: r(subtotal),
    lineDiscountTotal: lineDiscount,
    orderDiscount: r(orderDiscount),
    discount: r(add(lineDiscount, orderDiscount)),
    net: r(net),
    service,
    taxLines,
    tax: r(tax),
    total,
    rounding: r(rounding),
  }
}

/** What to pay: the total plus any cash rounding. */
export const payable = (t: Totals): string => add(t.total, t.rounding)

/**
 * What is left to pay once a reservation's advance is taken off (spec §8; prototype payable):
 * never below 0. An advance bigger than the bill leaves 0, and the rest goes back to the guest (D5).
 */
export function balanceDue(t: Totals, advance: OrderAdvance | null | undefined): string {
  if (!advance) return payable(t)
  const left = subtract(payable(t), advance.amount)
  return compare(left, 0) > 0 ? left : '0.00'
}

/* ---------------- the helper line (spec §2.6 item 8) ---------------- */

export function helperLine(order: DraftOrder, canPay: boolean): string {
  const un = unsentCount(order)
  if (!order.lines.length) return 'Add a dish to send it to the kitchen or bar.'
  if (un) return `${un} new item${un === 1 ? '' : 's'} not sent yet. Send before taking payment.`
  if (!canPay) return 'Waiters send orders and print bills. A cashier takes payment.'
  if (order.billedAt) return 'Bill printed. Take payment when the guest is ready.'
  return 'Everything is sent. Print the bill or take payment.'
}
