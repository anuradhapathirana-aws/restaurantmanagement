/*
 * Pop-up keypad rules (spec §0.4; prototype keypadKeys, editBuf, lnp, dkey).
 * Keys are '0'–'9', '00', 'c' (clear) and 'b' (delete last digit).
 */

export type KeypadKey = string

/** Digits keypad: 1–9, then C 0 ⌫. Money keypads end with 00 0 ⌫ instead. */
export const DIGIT_KEYS: readonly KeypadKey[] = ['1', '2', '3', '4', '5', '6', '7', '8', '9', 'c', '0', 'b']
export const MONEY_KEYS: readonly KeypadKey[] = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '00', '0', 'b']

/** Maximum length and value per use (spec §0.4). */
export const KEYPAD_LIMITS = {
  code: { maxLength: 3 },
  quantity: { maxLength: 3, maxValue: 99 },
  percent: { maxLength: 3, maxValue: 100 },
  money: { maxLength: 7 },
} as const

/** The prototype's editBuf: C clears, ⌫ deletes, typing replaces leading zeros, too long is ignored. */
export function editBuf(buf: string, key: KeypadKey, maxLength = 7): string {
  if (key === 'c') return ''
  if (key === 'b') return buf.slice(0, -1)
  const next = (buf + key).replace(/^0+(?=\d)/, '')
  return next.length <= maxLength ? next : buf
}

export interface PressOptions {
  maxLength?: number
  /** Larger values become this value (quantity 99, percent 100). */
  maxValue?: number
  /** The shown value is the old one: the first digit replaces it (prototype line edit). */
  fresh?: boolean
}

export function pressKey(buf: string, key: KeypadKey, options: PressOptions = {}): string {
  const start = options.fresh && /\d/.test(key) ? '' : buf
  const next = editBuf(start, key, options.maxLength ?? 7)
  return options.maxValue !== undefined && Number(next) > options.maxValue ? String(options.maxValue) : next
}
