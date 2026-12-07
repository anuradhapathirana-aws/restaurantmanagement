/*
 * Pop-up keypad, its display box and the 4-dot PIN display (spec §0.4; prototype
 * keypadKeys, .np-display, dots). Same DOM, classes and labels as the prototype.
 * Rules for what each key does live in keypadRules.ts.
 */
import { DIGIT_KEYS, MONEY_KEYS, type KeypadKey } from './keypadRules'

const LABEL: Record<string, string> = { c: 'C', b: '⌫' }
const ARIA: Record<string, string> = { c: 'Clear', b: 'Delete last digit' }

export function Keypad({
  onKey,
  variant = 'digits',
  big = false,
  disabled = false,
}: {
  onKey: (key: KeypadKey) => void
  /** money: 00 0 ⌫ on the last row instead of C 0 ⌫. */
  variant?: 'digits' | 'money'
  big?: boolean
  disabled?: boolean
}) {
  const keys = variant === 'money' ? MONEY_KEYS : DIGIT_KEYS
  return (
    <div className={`keypad${big ? ' big' : ''}`}>
      {keys.map((k) => (
        <button key={k} type="button" aria-label={ARIA[k]} disabled={disabled} onClick={() => onKey(k)}>
          {LABEL[k] ?? k}
        </button>
      ))}
    </div>
  )
}

/** The value above the keys, with a small unit: pcs, %, LKR, code. */
export function NumpadDisplay({ value, unit }: { value: string; unit?: string }) {
  return (
    <div className="np-display" aria-live="polite">
      {value || '0'}
      {unit ? <small>{unit}</small> : null}
    </div>
  )
}

/** One dot per PIN digit: 4 by default, security.pin_length on the sign-in screen. */
export function PinDots({ count, length = 4 }: { count: number; length?: number }) {
  return (
    <div className="pin-dots" aria-label={`${count} of ${length} digits entered`}>
      {Array.from({ length }, (_, i) => (
        <i key={i} className={i < count ? 'on' : ''} />
      ))}
    </div>
  )
}
