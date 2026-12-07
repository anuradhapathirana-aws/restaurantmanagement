import { describe, expect, it } from 'vitest'
import { editBuf, KEYPAD_LIMITS, pressKey } from './keypadRules'

const type = (keys: string[], options = {}) => keys.reduce((buf, k) => pressKey(buf, k, options), '')

describe('keypad (prototype editBuf)', () => {
  it('clears and deletes', () => {
    expect(editBuf('125', 'c')).toBe('')
    expect(editBuf('125', 'b')).toBe('12')
    expect(editBuf('', 'b')).toBe('')
  })

  it('replaces leading zeros', () => {
    expect(type(['0', '0', '5'])).toBe('5')
    expect(type(['0', '00'])).toBe('0')
    expect(type(['5', '00'])).toBe('500')
  })

  it('ignores a key that would make the value too long', () => {
    expect(type(['1', '2', '3', '4'], KEYPAD_LIMITS.code)).toBe('123')
    expect(type(['9', '9', '9', '9', '9', '9', '9', '9'], KEYPAD_LIMITS.money)).toBe('9999999')
  })

  it('caps a quantity at 99 and a percent at 100', () => {
    expect(type(['1', '5', '0'], KEYPAD_LIMITS.quantity)).toBe('99')
    expect(type(['1', '5', '0'], KEYPAD_LIMITS.percent)).toBe('100')
  })

  it('replaces the shown value on the first digit when fresh', () => {
    expect(pressKey('2', '5', { ...KEYPAD_LIMITS.quantity, fresh: true })).toBe('5')
    expect(pressKey('2', 'b', { ...KEYPAD_LIMITS.quantity, fresh: true })).toBe('')
  })
})
