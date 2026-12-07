/*
 * On-screen keyboard (spec §0.4; prototype #osk and its event handlers). Mounted once.
 * - Slides up when a text field gets focus, if Keys on.
 * - Its keys never take focus (pointerdown is cancelled), so the field keeps it.
 * - When a tap moves focus out of the field (e.g. onto a dialog's Confirm), it closes
 *   only after that tap ends: closing mid-tap moves the dialog and the tap would miss.
 * - Esc or Done closes it; Esc here runs before a dialog's Esc.
 */
import { useEffect } from 'react'
import { closeOsk, fieldLabel, isTextField, OSK_LABEL, OSK_ROWS, oskKey, openOsk, useOsk } from '@/stores/osk'
import { useTerminal } from '@/stores/terminal'

const FN_KEYS = ['shift', 'back', 'sym', 'abc']

export function OnScreenKeyboard() {
  const enabled = useTerminal((s) => s.osk)
  const { target, mode, shift } = useOsk()
  useOsk((s) => s.tick)

  useEffect(() => {
    if (!enabled) {
      closeOsk()
      return
    }
    let pointerDown = false
    let closePending = false
    const closeIfLeft = () => {
      const t = useOsk.getState().target
      if (t && document.activeElement !== t && !isTextField(document.activeElement)) closeOsk()
    }
    const onFocusIn = (e: FocusEvent) => {
      const el = e.target as Element
      if (isTextField(el)) openOsk(el)
      else if (!el.closest('#osk')) {
        if (pointerDown) closePending = true
        else closeOsk()
      }
    }
    const onPointerDown = () => {
      pointerDown = true
    }
    const onPointerUp = () =>
      setTimeout(() => {
        pointerDown = false
        if (closePending) {
          closePending = false
          closeIfLeft()
        }
      }, 0)
    const onFocusOut = () =>
      setTimeout(() => {
        if (pointerDown) closePending = true
        else closeIfLeft()
      }, 0)
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && useOsk.getState().target) {
        e.stopPropagation()
        closeOsk()
      }
    }
    /* Typing on a physical keyboard: keep the bar's value current. */
    const onInput = (e: Event) => {
      if (e.target === useOsk.getState().target) useOsk.setState((s) => ({ tick: s.tick + 1 }))
    }
    document.addEventListener('focusin', onFocusIn)
    document.addEventListener('pointerdown', onPointerDown, true)
    document.addEventListener('pointerup', onPointerUp, true)
    document.addEventListener('focusout', onFocusOut)
    document.addEventListener('input', onInput, true)
    window.addEventListener('keydown', onKeyDown, true)
    /* A field that already has focus when Keys is switched on. */
    if (isTextField(document.activeElement)) openOsk(document.activeElement)
    return () => {
      document.removeEventListener('focusin', onFocusIn)
      document.removeEventListener('pointerdown', onPointerDown, true)
      document.removeEventListener('pointerup', onPointerUp, true)
      document.removeEventListener('focusout', onFocusOut)
      document.removeEventListener('input', onInput, true)
      window.removeEventListener('keydown', onKeyDown, true)
    }
  }, [enabled])

  /* A field removed from the page (dialog closed) takes the keyboard with it. */
  useEffect(() => {
    if (target && !target.isConnected) closeOsk()
  })

  return (
    <div
      id="osk"
      hidden={!target}
      onPointerDown={(e) => {
        const key = (e.target as Element).closest<HTMLElement>('[data-k]')?.dataset.k
        if (!key) return
        e.preventDefault()
        oskKey(key)
      }}
    >
      {target ? (
        <div
          className={`osk-in${mode === 'tel' ? ' osk-tel' : ''}`}
          role="group"
          aria-label="On-screen keyboard"
        >
          <div className="osk-bar">
            <span className="lbl">{fieldLabel(target)}</span>
            <span className="val">{target.value || <span className="muted">Start typing</span>}</span>
          </div>
          {OSK_ROWS[mode].map((row, i) => (
            <div key={i} className="osk-row">
              {row.map((k) => {
                const cls = FN_KEYS.includes(k) ? 'fn' : k === 'space' ? 'space' : k === 'done' ? 'done' : ''
                const label = OSK_LABEL[k] ?? (shift && mode === 'abc' ? k.toUpperCase() : k)
                return (
                  <button
                    key={k}
                    type="button"
                    tabIndex={-1}
                    className={`${cls}${k === 'shift' && shift ? ' on' : ''}`}
                    data-k={k}
                    aria-label={k === 'back' ? 'Delete' : undefined}
                  >
                    {label}
                  </button>
                )
              })}
            </div>
          ))}
        </div>
      ) : null}
    </div>
  )
}
