/* Menu lookups (spec §2.1–§2.3): Popular in its order, search by name or code start, prices per type. */
import { describe, expect, it } from 'vitest'
import { indexMenu, priceFor, searchItems } from './selectors'
import { POPULAR, type Menu, type MenuItem } from './types'

const item = (id: string, code: string, name: string, extra: Partial<MenuItem> = {}): MenuItem => ({
  id,
  category_id: code.startsWith('1') ? 'sl' : 'hot',
  code,
  name,
  kind: 'dish',
  barcode: null,
  prices: { dine_in: '1650.00', takeaway: '1600.00' },
  station_id: 'k',
  available: true,
  tax_rate_id: 'vat',
  modifier_group_ids: [],
  ...extra,
})

const menu: Menu = {
  version: 3,
  categories: [
    { id: 'sl', name: 'Sri Lankan', colour_light: '#BF5F1A', colour_dark: '#E58C4C' },
    { id: 'hot', name: 'Tea & coffee', colour_light: '#76502F', colour_dark: '#C0956E' },
  ],
  popular: ['c', 'a'],
  stations: [{ id: 'k', code: 'kitchen', name: 'Kitchen' }],
  items: [
    item('a', '101', 'Chicken Kottu'),
    item('b', '102', 'Egg Kottu'),
    item('c', '501', 'Ceylon Tea', { barcode: '4792024000105' }),
  ],
  modifier_groups: [],
  tax_rates: [{ id: 'vat', name: 'VAT', rate: '18.00' }],
}

describe('menu index', () => {
  const index = indexMenu(menu)

  it('lists Popular in its own order and each category in menu order', () => {
    expect(index.byCategory.get(POPULAR)?.map((i) => i.code)).toEqual(['501', '101'])
    expect(index.byCategory.get('sl')?.map((i) => i.code)).toEqual(['101', '102'])
  })

  it('finds dishes by code and barcode', () => {
    expect(index.byCode.get('102')?.name).toBe('Egg Kottu')
    expect(index.byBarcode.get('4792024000105')?.name).toBe('Ceylon Tea')
  })

  it('searches by part of the name or the start of the code', () => {
    expect(searchItems(index, 'kottu').map((i) => i.code)).toEqual(['101', '102'])
    expect(searchItems(index, 'KOT').map((i) => i.code)).toEqual(['101', '102'])
    expect(searchItems(index, '10').map((i) => i.code)).toEqual(['101', '102'])
    expect(searchItems(index, '01')).toEqual([])
    expect(searchItems(index, '  ')).toEqual([])
  })

  it('uses the price for the order type', () => {
    expect(priceFor(menu.items[0]!, 'takeaway')).toBe('1600.00')
    expect(priceFor(menu.items[0]!, 'delivery')).toBe('1650.00')
  })
})
