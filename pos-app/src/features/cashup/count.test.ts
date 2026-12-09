/*
 * Spec §11: counting the drawer (prototype cashupView, dsel, dstep, ck, cnext, cash-clear) and the
 * count kept on the terminal for its shift (F11 D6). The server works the difference out again on
 * Close shift (backend CashupTest).
 */
import { beforeEach, describe, expect, it } from 'vitest'
import { terminalDb } from '@/lib/db'
import * as C from './count'
import { clearSavedCount, loadCount, updateCount, useCount } from './store'

const DENOMS = [
  '5000.00',
  '2000.00',
  '1000.00',
  '500.00',
  '100.00',
  '50.00',
  '20.00',
  '10.00',
  '5.00',
  '2.00',
  '1.00',
]

const keys = (state: C.CountState, ...ks: string[]) => ks.reduce(C.key, state)

describe('counting the drawer', () => {
  it('starts on the first note with nothing counted', () => {
    const s = C.emptyCount(DENOMS)
    expect(s.sel).toBe('5000.00')
    expect(C.counted(s, DENOMS)).toBe('0.00')
  })

  it('calls 20 and up a note, below 20 a coin', () => {
    expect(C.isNote('20.00')).toBe(true)
    expect(C.isNote('10.00')).toBe(false)
  })

  it('keys a count into the picked row, up to 4 digits; C clears and ⌫ deletes', () => {
    let s = C.select(C.emptyCount(DENOMS), '1000.00')
    s = keys(s, '1', '2')
    expect(C.quantity(s, '1000.00')).toBe(12)
    s = keys(s, '3', '4', '5')
    expect(C.quantity(s, '1000.00')).toBe(1234)
    s = keys(s, 'b')
    expect(C.quantity(s, '1000.00')).toBe(123)
    s = keys(s, 'c')
    expect(C.quantity(s, '1000.00')).toBe(0)
  })

  it('starts typing afresh after picking another row', () => {
    let s = keys(C.select(C.emptyCount(DENOMS), '100.00'), '7')
    s = keys(C.select(s, '100.00'), '2')
    expect(C.quantity(s, '100.00')).toBe(2)
  })

  it('steps with − and +, never below 0, and picks the row', () => {
    let s = C.step(C.emptyCount(DENOMS), '50.00', 1)
    s = C.step(s, '50.00', 1)
    expect(C.quantity(s, '50.00')).toBe(2)
    expect(s.sel).toBe('50.00')
    s = C.step(C.step(C.step(s, '50.00', -1), '50.00', -1), '50.00', -1)
    expect(C.quantity(s, '50.00')).toBe(0)
  })

  it('moves to the next denomination and wraps after the last', () => {
    expect(C.next(C.emptyCount(DENOMS), DENOMS).sel).toBe('2000.00')
    expect(C.next(C.select(C.emptyCount(DENOMS), '1.00'), DENOMS).sel).toBe('5000.00')
  })

  it('adds up the drawer and clears it all', () => {
    let s = keys(C.select(C.emptyCount(DENOMS), '1000.00'), '3')
    s = keys(C.select(s, '100.00'), '2')
    s = keys(C.select(s, '5.00'), '1')
    expect(C.rowAmount(s, '1000.00')).toBe('3000.00')
    expect(C.counted(s, DENOMS)).toBe('3205.00')
    expect(C.countRows(s, DENOMS)).toEqual([
      { denomination: '1000.00', quantity: 3 },
      { denomination: '100.00', quantity: 2 },
      { denomination: '5.00', quantity: 1 },
    ])
    const cleared = C.clear(s)
    expect(C.counted(cleared, DENOMS)).toBe('0.00')
    expect(cleared.sel).toBe('5.00')
  })

  it('shows Balanced under 1 either way, else Short or Over by the amount', () => {
    expect(C.variance('13205.00', '13205.00').kind).toBe('ok')
    expect(C.variance('13204.50', '13205.00').kind).toBe('ok')
    expect(C.variance('13200.00', '13205.00')).toEqual({ kind: 'short', amount: '5.00' })
    expect(C.variance('13300.00', '13205.00')).toEqual({ kind: 'over', amount: '95.00' })
  })
})

describe('the count kept on the terminal (F11 D6)', () => {
  beforeEach(async () => {
    useCount.setState({ shiftId: null, counts: {}, sel: '', buf: '' })
    await terminalDb().remove('cashup', 'count')
  })

  const settle = () => new Promise((r) => setTimeout(r, 20))

  it('keeps the count of the open shift across a restart', async () => {
    await loadCount('shift-1', DENOMS)
    updateCount((s) => C.step(s, '1000.00', 1))
    await settle()

    useCount.setState({ shiftId: null, counts: {}, sel: '', buf: '' })
    await loadCount('shift-1', DENOMS)
    expect(useCount.getState().counts).toEqual({ '1000.00': 1 })
    expect(useCount.getState().sel).toBe('1000.00')
  })

  it('drops the count of another shift', async () => {
    await loadCount('shift-1', DENOMS)
    updateCount((s) => C.step(s, '1000.00', 1))
    await settle()

    useCount.setState({ shiftId: null, counts: {}, sel: '', buf: '' })
    await loadCount('shift-2', DENOMS)
    expect(useCount.getState().counts).toEqual({})
  })

  it('forgets the count once the shift is closed', async () => {
    await loadCount('shift-1', DENOMS)
    updateCount((s) => C.step(s, '1000.00', 1))
    clearSavedCount()
    await settle()
    expect(await terminalDb().get('cashup', 'count')).toBeUndefined()
  })
})
