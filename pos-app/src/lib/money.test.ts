import { describe, expect, it } from 'vitest'
import {
  add,
  compare,
  divide,
  formatMoney,
  formatNumber,
  formatWhole,
  isZero,
  multiply,
  percentOf,
  round,
  subtract,
  type MoneyFormat,
} from './money'

/* The setting defaults (configuration-plan §4): LKR before the amount, 2 decimals, half up. */
const LKR: MoneyFormat = {
  symbol: 'LKR',
  symbolPosition: 'before',
  thousandSeparator: ',',
  decimalSeparator: '.',
  decimals: 2,
  roundingMode: 'half_up',
}

describe('exact arithmetic on decimal strings', () => {
  it('adds without float errors', () => {
    expect(add('0.10', '0.20')).toBe('0.30')
    expect(add('1650.00', '1450.00', '450.00')).toBe('3550.00')
    expect(add()).toBe('0')
  })

  it('subtracts and multiplies a price by a quantity', () => {
    expect(subtract('3550.00', '1240.00')).toBe('2310.00')
    expect(subtract('10', '12.5')).toBe('-2.5')
    expect(multiply('1650.00', 2)).toBe('3300.00')
  })

  it('refuses floats and non-numbers', () => {
    expect(() => add(0.1)).toThrow(TypeError)
    expect(() => add('12,50')).toThrow(TypeError)
  })

  it('compares', () => {
    expect(compare('10.00', '10')).toBe(0)
    expect(compare('9.99', '10')).toBe(-1)
    expect(isZero('0.00')).toBe(true)
  })
})

describe('prototype totals (default settings)', () => {
  it('reproduces a Dine-in bill: 10% service, then 18% VAT on net + service', () => {
    // Chicken Kottu ×2, Devilled Chicken, Lion Lager ×2, Watalappan: 3300 + 1850 + 2400 + 550
    const net = add(multiply('1650.00', 2), '1850.00', multiply('1200.00', 2), '550.00')
    const service = percentOf(net, '10.00', 2)
    const vat = percentOf(add(net, service), '18.00', 2)

    expect(net).toBe('8100.00')
    expect(service).toBe('810.00')
    expect(vat).toBe('1603.80')
    expect(formatMoney(add(net, service, vat), LKR)).toBe('LKR 10,513.80')
  })

  it('rounds VAT half up to the cent, like Math.round in the prototype', () => {
    // 18% of 67,135.42 = 12,084.3756
    expect(percentOf('67135.42', '18', 2)).toBe('12084.38')
  })
})

describe('rounding modes (money.rounding_mode)', () => {
  it.each([
    ['half_up', '2.345', '2.35'],
    ['half_up', '-2.345', '-2.35'],
    ['half_even', '2.345', '2.34'],
    ['half_even', '2.355', '2.36'],
    ['up', '2.341', '2.35'],
    ['down', '2.349', '2.34'],
    ['down', '-2.349', '-2.34'],
  ] as const)('%s rounds %s to %s', (mode, value, expected) => {
    expect(round(value, 2, mode)).toBe(expected)
  })

  it('pads to the number of places', () => {
    expect(round('5', 2)).toBe('5.00')
    expect(round('0.5', 0)).toBe('1')
  })
})

describe('formatting (spec §0.6)', () => {
  it('shows tiles and lists in whole rupees', () => {
    expect(formatWhole('1650.00', LKR)).toBe('LKR 1,650')
    expect(formatWhole('450.50', LKR)).toBe('LKR 451')
  })

  it('shows totals with the decimals setting', () => {
    expect(formatMoney('12084.375', LKR)).toBe('LKR 12,084.38')
    expect(formatMoney('1234567.5', LKR)).toBe('LKR 1,234,567.50')
    expect(formatMoney('-250', LKR)).toBe('-LKR 250.00')
    expect(formatMoney('-0.001', LKR)).toBe('LKR 0.00')
  })

  it('follows the locale settings', () => {
    const eu: MoneyFormat = {
      ...LKR,
      symbol: '€',
      symbolPosition: 'after',
      thousandSeparator: '.',
      decimalSeparator: ',',
    }
    expect(formatMoney('12084.38', eu)).toBe('12.084,38 €')
    expect(formatNumber('1650', { ...LKR, decimals: 0 })).toBe('1,650')
  })
})

describe('divide', () => {
  it('divides exactly and rounds with the mode', () => {
    expect(divide('10', '3', 2)).toBe('3.33')
    expect(divide('20', '3', 2)).toBe('6.67')
    expect(divide('-20', '3', 2)).toBe('-6.67')
    expect(divide('1', '8', 2, 'half_up')).toBe('0.13')
    expect(divide('1', '8', 2, 'half_even')).toBe('0.12')
    expect(divide('1.0000001', '8', 2, 'half_even')).toBe('0.13')
    expect(divide('5', '-2', 0, 'down')).toBe('-2')
    expect(divide('1180', '5', 0)).toBe('236')
  })

  it('refuses division by zero', () => {
    expect(() => divide('1', '0', 2)).toThrow(RangeError)
  })
})
