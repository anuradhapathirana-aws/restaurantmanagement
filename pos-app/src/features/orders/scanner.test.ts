/* Barcode scanner vs a person typing (spec §2.3): 8+ digits, each within 35 ms, then Enter. */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { BarcodeScanner, looksLikeBarcode } from './scanner'

describe('BarcodeScanner', () => {
  let clock = 0
  const typed: string[] = []
  const scans: string[] = []
  let scanner: BarcodeScanner

  beforeEach(() => {
    vi.useFakeTimers()
    clock = 0
    typed.length = 0
    scans.length = 0
    scanner = new BarcodeScanner({ onTyped: (d) => typed.push(d), onScan: (c) => scans.push(c) }, () => clock)
  })
  afterEach(() => {
    scanner.dispose()
    vi.useRealTimers()
  })

  const type = (text: string, gap: number) => {
    for (const k of text) {
      clock += gap
      vi.advanceTimersByTime(gap)
      scanner.key(k)
    }
  }

  it('takes fast digits ending with Enter as a scan', () => {
    type('4792024000105', 5)
    clock += 5
    expect(scanner.key('Enter')).toBe(true)
    expect(scans).toEqual(['4792024000105'])
    expect(typed).toEqual([])
  })

  it('sends slow digits to Add by code, one keystroke at a time', () => {
    type('101', 120)
    vi.advanceTimersByTime(100)
    expect(typed).toEqual(['1', '0', '1'])
    expect(scans).toEqual([])
  })

  it('needs at least 8 digits for a scan', () => {
    type('1234567', 5)
    clock += 5
    expect(scanner.key('Enter')).toBe(false)
    expect(typed).toEqual(['1234567'])
    expect(scans).toEqual([])
  })

  it('ignores an Enter that comes too late after the digits', () => {
    type('47920240', 5)
    clock += 200
    expect(scanner.key('Enter')).toBe(false)
    expect(scans).toEqual([])
  })

  it('knows a barcode typed into the search box', () => {
    expect(looksLikeBarcode('4796004520031')).toBe(true)
    expect(looksLikeBarcode('101')).toBe(false)
    expect(looksLikeBarcode('kottu')).toBe(false)
  })
})
