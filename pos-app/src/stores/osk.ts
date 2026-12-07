/*
 * On-screen keyboard state and keys (spec §0.4; prototype OSK_ROWS, openOsk, closeOsk,
 * oskKey). The component (components/pos/OnScreenKeyboard.tsx) draws it and wires the
 * focus and pointer rules.
 */
import { create } from 'zustand'

export type OskMode = 'abc' | 'sym' | 'tel'
export type TextField = HTMLInputElement | HTMLTextAreaElement

export const OSK_ROWS: Record<OskMode, string[][]> = {
  abc: [
    '1234567890'.split(''),
    'qwertyuiop'.split(''),
    'asdfghjkl'.split(''),
    ['shift', ...'zxcvbnm'.split(''), 'back'],
    ['sym', ',', 'space', '.', 'done'],
  ],
  sym: [
    '1234567890'.split(''),
    '-/:;()&@"'.split(''),
    ['.', ',', '?', '!', "'", '#', '%', '+', '*'],
    ['abc', '=', '_', 'space', 'back', 'done'],
  ],
  tel: [
    ['1', '2', '3'],
    ['4', '5', '6'],
    ['7', '8', '9'],
    [':', '0', '+', 'back'],
    ['abc', 'done'],
  ],
}

export const OSK_LABEL: Record<string, string> = {
  shift: '⇧ Shift',
  back: '⌫',
  sym: '?123',
  abc: 'ABC',
  space: 'Space',
  done: 'Done',
}

interface OskState {
  target: TextField | null
  mode: OskMode
  shift: boolean
  /** Bumped when the field's value changes, so the bar shows it. */
  tick: number
}

export const useOsk = create<OskState>(() => ({ target: null, mode: 'abc', shift: false, tick: 0 }))

/** Text fields the keyboard serves (prototype isText). */
export function isTextField(el: Element | null): el is TextField {
  if (!el) return false
  const editable = !(el as TextField).readOnly && !(el as TextField).disabled
  if (el instanceof HTMLTextAreaElement) return editable
  return (
    el instanceof HTMLInputElement && ['text', 'search', 'tel', 'email', ''].includes(el.type) && editable
  )
}

/** The name shown in the keyboard's bar. */
export const fieldLabel = (t: TextField): string => t.getAttribute('aria-label') || t.placeholder || 'Text'

export function openOsk(target: TextField): void {
  document.body.classList.add('osk-open')
  useOsk.setState({
    target,
    shift: false,
    mode: target instanceof HTMLInputElement && target.type === 'tel' ? 'tel' : 'abc',
  })
}

export function closeOsk(): void {
  const { target } = useOsk.getState()
  document.body.classList.remove('osk-open')
  useOsk.setState({ target: null })
  if (target && target.isConnected && document.activeElement === target) target.blur()
}

/* React tracks an input's value itself: set it through the native setter, then fire `input`, so onChange runs. */
function setFieldValue(t: TextField, value: string, caret: number): void {
  const proto = t instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype
  Object.getOwnPropertyDescriptor(proto, 'value')?.set?.call(t, value)
  try {
    t.setSelectionRange(caret, caret)
  } catch {
    /* some input types have no selection */
  }
  t.dispatchEvent(new Event('input', { bubbles: true }))
}

function insert(t: TextField, s: string): void {
  const a = t.selectionStart ?? t.value.length
  const b = t.selectionEnd ?? a
  setFieldValue(t, t.value.slice(0, a) + s + t.value.slice(b), a + s.length)
}

export function oskKey(key: string): void {
  const { target: t, mode, shift } = useOsk.getState()
  if (!t || !t.isConnected) {
    closeOsk()
    return
  }
  if (key === 'shift') useOsk.setState({ shift: !shift })
  else if (key === 'sym') useOsk.setState({ mode: 'sym' })
  else if (key === 'abc') useOsk.setState({ mode: 'abc' })
  else if (key === 'done') {
    /* Done in menu search behaves like Enter (fields marked data-osk-enter). */
    if (t.hasAttribute('data-osk-enter')) {
      t.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }))
    }
    closeOsk()
    return
  } else if (key === 'back') {
    const a = t.selectionStart ?? t.value.length
    const b = t.selectionEnd ?? a
    if (a === b && a > 0) setFieldValue(t, t.value.slice(0, a - 1) + t.value.slice(b), a - 1)
    else if (a !== b) setFieldValue(t, t.value.slice(0, a) + t.value.slice(b), a)
  } else if (key === 'space') insert(t, ' ')
  else {
    insert(t, shift && mode === 'abc' ? key.toUpperCase() : key)
    if (shift) useOsk.setState({ shift: false })
  }
  useOsk.setState((s) => ({ tick: s.tick + 1 }))
}
