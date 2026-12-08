import { describe, expect, it } from 'vitest'
import {
  barSection,
  contextNote,
  freeTables,
  floorSummary,
  inUse,
  isWide,
  mergedWith,
  minutesSince,
  moveDestinations,
  occupiedCount,
  seatedMessage,
  shapeNames,
  tableRefs,
  tileState,
  toggleMergeSelection,
} from './floor'
import type { Floor, FloorOrder, FloorTable } from './types'

const order = (id: string, tables: string[], extra: Partial<FloorOrder> = {}): FloorOrder => ({
  id,
  number: `A-${id}`,
  status: 'open',
  guests: 2,
  opened_at: '2026-12-08T10:00:00+05:30',
  total: '4180.00',
  tables,
  ...extra,
})

const table = (
  code: string,
  seats: number,
  shape: FloorTable['shape'],
  o: FloorOrder | null = null,
): FloorTable => ({
  id: `id-${code}`,
  code,
  seats,
  shape,
  status: o ? 'occupied' : 'free',
  order: o,
})

const merged = order('7', ['T7', 'T8'])
const FLOOR: Floor = {
  sections: [
    {
      id: 's1',
      name: 'Indoor',
      tables: [
        table('T1', 2, 'rect'),
        table('T2', 4, 'round', order('2', ['T2'])),
        table('T4', 6, 'u_shape'),
        table('T7', 6, 'long', merged),
        table('T8', 6, 't_shape', merged),
      ],
    },
    {
      id: 's2',
      name: 'Terrace',
      tables: [table('P1', 4, 'round', order('9', ['P1'], { status: 'bill_printed' }))],
    },
  ],
}

describe('floor plan text', () => {
  it('counts the floor as the prototype toolbar does', () => {
    expect(floorSummary(FLOOR)).toBe('4 occupied, 2 free, 1 waiting to pay, 0 reserved')
    expect(occupiedCount(FLOOR)).toBe(4)
    expect(floorSummary(undefined)).toBe('0 occupied, 0 free, 0 waiting to pay, 0 reserved')
  })

  it('says how many tables of a section are in use', () => {
    expect(inUse(FLOOR.sections[0]!.tables)).toBe('3 of 5 in use')
  })

  it('gives each tile its state', () => {
    const [t1, t2] = FLOOR.sections[0]!.tables
    expect(tileState(t1!)).toBe('free')
    expect(tileState(t2!)).toBe('occ')
    expect(tileState(FLOOR.sections[1]!.tables[0]!)).toBe('billed')
  })

  it('makes tables of 6 seats or more double width', () => {
    expect(isWide({ seats: 6 })).toBe(true)
    expect(isWide({ seats: 4 })).toBe(false)
  })

  it('names the tables a table is merged with', () => {
    expect(mergedWith(FLOOR.sections[0]!.tables[3]!)).toEqual(['T8'])
    expect(mergedWith(FLOOR.sections[0]!.tables[1]!)).toEqual([])
  })

  it('counts whole minutes since the order opened', () => {
    expect(minutesSince('2026-12-08T10:00:00+05:30', Date.parse('2026-12-08T10:24:59+05:30'))).toBe(24)
    expect(minutesSince(null, Date.now())).toBe(0)
  })
})

describe('table styles in text', () => {
  const refs = tableRefs(FLOOR, ['id-T7', 'id-T8'])

  it('lists each style once for merged tables', () => {
    expect(shapeNames([{ shape: 'round' }, { shape: 'rect' }, { shape: 'round' }])).toBe('Round + Rectangle')
  })

  it('writes the context bar note', () => {
    expect(contextNote(tableRefs(FLOOR, ['id-T4']), '10:05')).toBe(
      'Indoor, U-shape (curved) table, 6 seats, opened 10:05',
    )
    expect(contextNote(refs, '10:05')).toBe(
      'Indoor, Long (I-shape) + T-shape tables, merged, 12 seats, opened 10:05',
    )
  })

  it('writes the table-opened toast', () => {
    expect(seatedMessage(tableRefs(FLOOR, ['id-T4'])[0]!, 'A-0120')).toBe(
      'Table T4 opened: U-shape (curved) table, 6 seats. Order A-0120.',
    )
  })
})

describe('merge selection', () => {
  const [t1, t2, , t7, t8] = FLOOR.sections[0]!.tables

  it('adds and removes a table in tap order', () => {
    const sel = toggleMergeSelection(toggleMergeSelection([], t2!), t1!)
    expect(sel).toEqual(['T2', 'T1'])
    expect(toggleMergeSelection(sel, t2!)).toEqual(['T1'])
  })

  it('selects all the tables of a merged order', () => {
    expect(toggleMergeSelection(['T1'], t8!)).toEqual(['T1', 'T7', 'T8'])
    expect(toggleMergeSelection(['T7'], t8!)).toEqual(['T7', 'T8'])
    expect(toggleMergeSelection(['T7', 'T8'], t7!)).toEqual(['T8'])
  })
})

describe('move items destinations', () => {
  it('lists every other table, free or occupied', () => {
    const list = moveDestinations(FLOOR, ['T7', 'T8'])
    expect(list.map((d) => d.code)).toEqual(['T1', 'T2', 'T4', 'P1'])
    expect(list[2]!.text).toBe('T4, Indoor, U-shape (curved), 6 seats, free')
    expect(list[1]!.text).toBe('T2, Indoor, Round, 4 seats, occupied (adds to its bill)')
  })
})

describe('free-tables bar (spec §7)', () => {
  it('lists only the free tables of a section', () => {
    expect(freeTables(FLOOR.sections[0]!).map((t) => t.code)).toEqual(['T1', 'T4'])
    // Waiting to pay is busy too.
    expect(freeTables(FLOOR.sections[1]!)).toEqual([])
  })

  it('opens on the first section with a free table', () => {
    const terraceFirst: Floor = { sections: [FLOOR.sections[1]!, FLOOR.sections[0]!] }
    expect(barSection(terraceFirst, null)?.name).toBe('Indoor')
  })

  it('keeps the chosen section, even with no free table left', () => {
    expect(barSection(FLOOR, 's2')?.name).toBe('Terrace')
  })

  it('falls back when the chosen section is gone, and has none with no sections', () => {
    expect(barSection(FLOOR, 'gone')?.name).toBe('Indoor')
    const full: Floor = { sections: [FLOOR.sections[1]!] }
    expect(barSection(full, null)?.name).toBe('Terrace')
    expect(barSection({ sections: [] }, null)).toBeUndefined()
    expect(barSection(undefined, null)).toBeUndefined()
  })
})
