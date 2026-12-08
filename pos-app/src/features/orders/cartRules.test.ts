/*
 * The cart's maths and merge rules (spec §2.4, §2.7). The totals samples are the same as
 * the backend's OrderTotalsTest, whose numbers come from the prototype's own totals():
 * the cart must show the server's result to the cent.
 */
import { describe, expect, it } from 'vitest'
import {
  addLine,
  DEFAULT_RULES,
  helperLine,
  lastOpenLine,
  tileBadges,
  totals,
  unsentCount,
  type CartLine,
  type DraftOrder,
  type LineInput,
  type OrderDiscount,
} from './cartRules'

type Sample = Array<[string, number, string?]>

const lines = (sample: Sample) =>
  sample.map(([unit, qty, disc]) => ({
    unit,
    qty,
    discountPercent: disc ?? '0',
    taxRateId: 'vat',
    taxRate: '18.00',
  }))

const run = (sample: Sample, service: string, discount: OrderDiscount | null = null, rules = DEFAULT_RULES) =>
  totals(lines(sample), discount, service, rules)

describe('totals', () => {
  const cases: Array<[string, Sample, string, OrderDiscount | null, string[]]> = [
    [
      'dine-in, two dishes',
      [
        ['1650', 2],
        ['1450', 1],
      ],
      '10',
      null,
      ['4750.00', '0.00', '0.00', '475.00', '940.50', '6165.50'],
    ],
    [
      'takeaway, no service',
      [
        ['1650', 1],
        ['350', 3],
      ],
      '0',
      null,
      ['2700.00', '0.00', '0.00', '0.00', '486.00', '3186.00'],
    ],
    [
      'options and a line discount',
      [
        ['2000', 1, '10'],
        ['750', 3],
        ['550', 1],
      ],
      '10',
      null,
      ['4800.00', '200.00', '0.00', '460.00', '910.80', '5970.80'],
    ],
    [
      'two line discounts',
      [
        ['1850', 3, '15'],
        ['950', 1, '10'],
        ['2600', 1],
      ],
      '10',
      null,
      ['9100.00', '927.50', '0.00', '817.25', '1618.16', '10607.91'],
    ],
    [
      'percent order discount',
      [
        ['1650', 2],
        ['2400', 1],
      ],
      '10',
      { type: 'percent', value: '10' },
      ['5700.00', '0.00', '570.00', '513.00', '1015.74', '6658.74'],
    ],
    [
      'amount order discount',
      [
        ['1950', 1],
        ['1450', 2],
      ],
      '0',
      { type: 'amount', value: '500' },
      ['4850.00', '0.00', '500.00', '0.00', '783.00', '5133.00'],
    ],
    [
      'line and order discount',
      [
        ['1750', 2, '5'],
        ['1200', 4],
      ],
      '10',
      { type: 'percent', value: '7.5' },
      ['8300.00', '175.00', '609.38', '751.56', '1488.09', '9755.27'],
    ],
    [
      'amount discount above what is left',
      [['450', 1]],
      '0',
      { type: 'amount', value: '1000' },
      ['450.00', '0.00', '450.00', '0.00', '0.00', '0.00'],
    ],
    [
      'percent discount above 100',
      [['450', 1]],
      '0',
      { type: 'percent', value: '150' },
      ['450.00', '0.00', '450.00', '0.00', '0.00', '0.00'],
    ],
    [
      'buffet',
      [
        ['4500', 3],
        ['2200', 2],
        ['1200', 2],
      ],
      '10',
      null,
      ['20300.00', '0.00', '0.00', '2030.00', '4019.40', '26349.40'],
    ],
    [
      'odd cents',
      [
        ['333.33', 3, '12.5'],
        ['199.99', 7],
      ],
      '10',
      { type: 'percent', value: '3' },
      ['2399.92', '125.00', '68.25', '220.67', '436.92', '2864.26'],
    ],
  ]

  it.each(cases)(
    'matches the prototype and the server to the cent: %s',
    (_name, sample, service, discount, expected) => {
      const t = run(sample, service, discount)
      expect([t.subtotal, t.lineDiscountTotal, t.orderDiscount, t.service, t.tax, t.total]).toEqual(expected)
      expect(t.rounding).toBe('0.00')
    },
  )

  it('splits tax per rate', () => {
    const t = totals(
      [
        { unit: '1000', qty: 1, discountPercent: '0', taxRateId: 'vat', taxRate: '18.00' },
        { unit: '500', qty: 2, discountPercent: '0', taxRateId: 'exempt', taxRate: '0.00' },
      ],
      { type: 'percent', value: '10' },
      '10',
    )
    expect(t.net).toBe('1800.00')
    expect(t.taxLines.get('vat')).toEqual({ rate: '18.00', taxable: '990.00', tax: '178.20' })
    expect(t.taxLines.get('exempt')).toEqual({ rate: '0.00', taxable: '990.00', tax: '0.00' })
    expect(t.total).toBe('2158.20')
  })

  it('rounds tax on each line with per_line', () => {
    const perLine = { ...DEFAULT_RULES, taxPerLine: true }
    expect(
      run(
        [
          ['0.03', 1],
          ['0.03', 1],
        ],
        '0',
      ).tax,
    ).toBe('0.01')
    expect(
      run(
        [
          ['0.03', 1],
          ['0.03', 1],
        ],
        '0',
        null,
        perLine,
      ).tax,
    ).toBe('0.02')
    expect(
      run(
        [
          ['10.05', 1],
          ['10.05', 1],
        ],
        '0',
        null,
        perLine,
      ).tax,
    ).toBe('3.62')
  })

  it('takes tax out of tax-inclusive prices', () => {
    const t = run([['1180', 1]], '0', null, { ...DEFAULT_RULES, pricesIncludeTax: true })
    expect([t.tax, t.total]).toEqual(['180.00', '1180.00'])
  })

  it('leaves the service charge untaxed when it is set so', () => {
    const t = run([['1000', 1]], '10', null, { ...DEFAULT_RULES, serviceTaxable: false })
    expect([t.service, t.tax, t.total]).toEqual(['100.00', '180.00', '1280.00'])
  })

  it('rounds the bill to the cash step only when it applies to every payment', () => {
    const all = { ...DEFAULT_RULES, cashRoundAll: true, cashStep: 5 }
    const down = { ...DEFAULT_RULES, cashRoundAll: true, cashStep: 10, cashRoundDown: true }
    expect(
      run(
        [
          ['1650', 2],
          ['1450', 1],
        ],
        '10',
        null,
        all,
      ).rounding,
    ).toBe('-0.50')
    expect(
      run(
        [
          ['1650', 2],
          ['1450', 1],
        ],
        '10',
        null,
        down,
      ).rounding,
    ).toBe('-5.50')
  })

  it('follows money.rounding_mode', () => {
    const tax = (roundingMode: typeof DEFAULT_RULES.roundingMode) =>
      totals([{ unit: '1.00', qty: 1, discountPercent: '0', taxRateId: 'r', taxRate: '12.50' }], null, '0', {
        ...DEFAULT_RULES,
        roundingMode,
      }).tax
    expect([tax('half_up'), tax('half_even'), tax('down'), tax('up')]).toEqual([
      '0.13',
      '0.12',
      '0.12',
      '0.13',
    ])
  })

  it('gives an empty order all zeros', () => {
    const t = run([], '10')
    expect([t.subtotal, t.service, t.tax, t.total]).toEqual(['0.00', '0.00', '0.00', '0.00'])
  })
})

describe('adding dishes', () => {
  const kottu: LineInput = {
    itemId: 'kottu',
    code: '101',
    name: 'Chicken Kottu',
    price: '1650.00',
    stationId: 'kitchen',
    taxRateId: 'vat',
    taxRate: '18.00',
  }
  const cover: LineInput = {
    ...kottu,
    itemId: 'cover',
    code: '801',
    name: 'Lunch buffet, adult',
    stationId: null,
  }
  const empty: DraftOrder = {
    id: 'o1',
    type: 'takeaway',
    no: null,
    lines: [],
    note: '',
    openedAt: 0,
    discount: null,
    customer: { name: '', phone: '', address: '', ref: '', time: '', room: '', save: false },
    guests: 0,
    buffet: null,
  }
  let n = 0
  const id = () => `l${++n}`
  const egg = [{ id: 'egg', name: 'Egg', delta: '-150.00' }]

  it('merges a repeat tap into the same line', () => {
    const a = addLine(empty, kottu, 1, [], '', id)
    const b = addLine(a.order, kottu, 1, [], '', id)
    expect(b.created).toBe(false)
    expect(b.order.lines).toHaveLength(1)
    expect(b.order.lines[0]?.qty).toBe(2)
  })

  it('starts a new line when the price or tax rate changed since the line was added', () => {
    const a = addLine(empty, kottu, 1, [], '', id)
    const b = addLine(a.order, { ...kottu, price: '1750.00' }, 1, [], '', id)
    const c = addLine(
      b.order,
      { ...kottu, price: '1750.00', taxRateId: 'vat2', taxRate: '15.00' },
      1,
      [],
      '',
      id,
    )
    expect(b.created).toBe(true)
    expect(c.created).toBe(true)
    expect(c.order.lines.map((l) => [l.unit, l.qty, l.taxRate])).toEqual([
      ['1650.00', 1, '18.00'],
      ['1750.00', 1, '18.00'],
      ['1750.00', 1, '15.00'],
    ])
  })

  it('makes a separate line for other options or another note, with the option prices', () => {
    const a = addLine(empty, kottu, 1, [], '', id)
    const b = addLine(a.order, kottu, 1, egg, '', id)
    const c = addLine(b.order, kottu, 1, egg, 'no onion', id)
    expect(c.order.lines.map((l) => [l.unit, l.qty])).toEqual([
      ['1650.00', 1],
      ['1500.00', 1],
      ['1500.00', 1],
    ])
  })

  it('never merges into a sent or discounted line, and starts a new round', () => {
    const a = addLine(empty, kottu, 2, [], '', id)
    const sent: DraftOrder = {
      ...a.order,
      lines: a.order.lines.map((l): CartLine => ({ ...l, ticket: 'KOT-0038' })),
    }
    const b = addLine(sent, kottu, 1, [], '', id)
    expect(b.created).toBe(true)
    expect(unsentCount(b.order)).toBe(1)
    expect(tileBadges(b.order).get('kottu')).toBe('2 sent + 1')

    const discounted: DraftOrder = {
      ...a.order,
      lines: a.order.lines.map((l) => ({ ...l, discountPercent: '10' })),
    }
    expect(addLine(discounted, kottu, 1, [], '', id).created).toBe(true)
  })

  it('marks dishes for no station as Buffet, never unsent, and still merges them', () => {
    const a = addLine(empty, cover, 2, [], '', id)
    const b = addLine(a.order, cover, 1, [], '', id)
    expect(b.order.lines).toHaveLength(1)
    expect(b.line).toMatchObject({ ticket: 'Buffet', qty: 3 })
    expect(unsentCount(b.order)).toBe(0)
    expect(tileBadges(b.order).get('cover')).toBe('3 in order')
  })

  it('opens the options dialog from the newest unsent line', () => {
    const a = addLine(empty, kottu, 1, [], '', id)
    const b = addLine(a.order, kottu, 1, egg, 'spicy', id)
    expect(lastOpenLine(b.order, 'kottu')).toMatchObject({ note: 'spicy', options: egg })
  })

  it('says what is next under the actions', () => {
    const a = addLine(empty, kottu, 1, [], '', id)
    const b = addLine(a.order, { ...kottu, itemId: 'tea' }, 1, [], '', id)
    expect(helperLine(empty, true)).toBe('Add a dish to send it to the kitchen or bar.')
    expect(helperLine(a.order, true)).toBe('1 new item not sent yet. Send before taking payment.')
    expect(helperLine(b.order, true)).toBe('2 new items not sent yet. Send before taking payment.')
    const sent = { ...b.order, lines: b.order.lines.map((l) => ({ ...l, ticket: 'KOT-1' })) }
    expect(helperLine(sent, true)).toBe('Everything is sent. Print the bill or take payment.')
    expect(helperLine(sent, false)).toBe('Waiters send orders and print bills. A cashier takes payment.')
  })
})
