/*
 * Dialog (spec §0.4; prototype showModal, head, closeModal and the backdrop rule).
 * Same DOM and classes: .backdrop > .modal[.wide|.xwide] > .m-head + .m-body + .m-foot.
 *
 * - Title + one-line subtitle + × at the top; footer: secondary left, primary right
 *   (put a <span className="spacer" /> between them).
 * - Esc closes it (the on-screen keyboard takes Esc first, when it is open).
 * - A backdrop tap closes it only when the tap also STARTED on the backdrop, so a tap
 *   that slides off a button never closes it.
 * - Opening it focuses [data-autofocus], else the footer's primary or go button, else the
 *   first button that isn't ×. Tab stays inside; closing gives focus back.
 *
 * Built from the prototype's own code rather than a Radix/shadcn dialog: Radix closes on
 * pointer-down outside and blocks every element outside the dialog, which would break the
 * backdrop rule and the on-screen keyboard (f00.md, session 4).
 */
import { useEffect, useId, useRef, type ReactNode } from 'react'
import { createPortal } from 'react-dom'
import { Icon } from './icons'

export type DialogSize = 'normal' | 'wide' | 'xwide'

export interface DialogProps {
  title: ReactNode
  sub?: ReactNode
  onClose: () => void
  size?: DialogSize
  footer?: ReactNode
  children?: ReactNode
}

/* Open dialogs, newest last: Esc closes only the top one. */
const stack: symbol[] = []

const FOCUSABLE =
  'button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

export function Dialog({ title, sub, onClose, size = 'normal', footer, children }: DialogProps) {
  const modalRef = useRef<HTMLDivElement>(null)
  const downOnBackdrop = useRef(false)
  const onCloseRef = useRef(onClose)
  const titleId = useId()

  useEffect(() => {
    onCloseRef.current = onClose
  })

  useEffect(() => {
    const id = Symbol('dialog')
    stack.push(id)
    const before = document.activeElement as HTMLElement | null
    const modal = modalRef.current
    const first =
      modal?.querySelector<HTMLElement>('[data-autofocus]') ??
      modal?.querySelector<HTMLElement>('.m-foot .btn.primary, .m-foot .btn.go') ??
      modal?.querySelector<HTMLElement>('button:not(.x)')
    first?.focus()

    const onKeyDown = (e: KeyboardEvent) => {
      if (stack[stack.length - 1] !== id) return
      if (e.key === 'Escape') {
        e.preventDefault()
        onCloseRef.current()
      } else if (e.key === 'Tab' && modal) {
        const items = [...modal.querySelectorAll<HTMLElement>(FOCUSABLE)]
        const head = items[0]
        const tail = items[items.length - 1]
        if (!head || !tail) return
        if (e.shiftKey && document.activeElement === head) {
          e.preventDefault()
          tail.focus()
        } else if (!e.shiftKey && document.activeElement === tail) {
          e.preventDefault()
          head.focus()
        }
      }
    }
    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.removeEventListener('keydown', onKeyDown)
      stack.splice(stack.indexOf(id), 1)
      if (before?.isConnected) before.focus()
    }
  }, [])

  return createPortal(
    <div
      className="backdrop"
      data-backdrop=""
      onPointerDown={(e) => {
        downOnBackdrop.current = e.target === e.currentTarget
      }}
      onClick={(e) => {
        if (e.target === e.currentTarget && downOnBackdrop.current) onClose()
      }}
    >
      <div
        ref={modalRef}
        className={`modal${size === 'normal' ? '' : ` ${size}`}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
      >
        <div className="m-head">
          <div>
            <h2 id={titleId}>{title}</h2>
            {sub ? <p>{sub}</p> : null}
          </div>
          <button type="button" className="x" aria-label="Close" onClick={onClose}>
            <Icon name="x" />
          </button>
        </div>
        <div className="m-body">{children}</div>
        {footer ? <div className="m-foot">{footer}</div> : null}
      </div>
    </div>,
    document.body,
  )
}
