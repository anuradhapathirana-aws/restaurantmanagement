/*
 * Barcode scanner on a physical keyboard (spec §2.3; prototype scanKey, typedByHand).
 * A USB or Bluetooth scanner types the digits a few ms apart and ends with Enter:
 * 8 or more digits, each within 35 ms of the last, then Enter = a scan. Slower digits are
 * a person typing, and go to Add by code as before.
 */

export const SCAN_GAP_MS = 35
export const SCAN_MIN_DIGITS = 8

export interface ScannerHandlers {
  /** Digits a person typed: open Add by code with them (or add them to it). */
  onTyped: (digits: string) => void
  /** A complete barcode. */
  onScan: (code: string) => void
}

export class BarcodeScanner {
  private buf = ''
  private last = 0
  private timer: ReturnType<typeof setTimeout> | undefined
  private readonly handlers: ScannerHandlers
  private readonly now: () => number

  constructor(handlers: ScannerHandlers, now: () => number = () => performance.now()) {
    this.handlers = handlers
    this.now = now
  }

  private typedByHand(): void {
    clearTimeout(this.timer)
    const digits = this.buf
    this.buf = ''
    if (digits) this.handlers.onTyped(digits)
  }

  /** Feeds one key. Returns true when the key was taken (a digit, or the Enter that ends a scan). */
  key(key: string): boolean {
    const now = this.now()
    if (/^[0-9]$/.test(key)) {
      if (now - this.last > SCAN_GAP_MS && this.buf) this.typedByHand()
      this.buf += key
      this.last = now
      clearTimeout(this.timer)
      this.timer = setTimeout(() => this.typedByHand(), SCAN_GAP_MS + 5)
      return true
    }
    if (key === 'Enter' && this.buf.length >= SCAN_MIN_DIGITS && now - this.last <= SCAN_GAP_MS * 2) {
      clearTimeout(this.timer)
      const code = this.buf
      this.buf = ''
      this.handlers.onScan(code)
      return true
    }
    if (this.buf) this.typedByHand()
    return false
  }

  dispose(): void {
    clearTimeout(this.timer)
    this.buf = ''
  }
}

/** A scanner aimed while the search box has focus types the barcode there (spec §2.3). */
export const looksLikeBarcode = (text: string): boolean =>
  new RegExp(`^[0-9]{${SCAN_MIN_DIGITS},}$`).test(text)
