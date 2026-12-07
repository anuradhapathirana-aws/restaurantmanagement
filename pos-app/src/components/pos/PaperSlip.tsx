/*
 * Printed-paper preview (spec §0.4; prototype .paper, paperTicket, paperBill, paperReport):
 * an 80mm slip in the paper / ink colours and a monospace font. Receipts and reports carry
 * the hotel's full logo in greyscale (branding setting, never a built-in image).
 * F5 (tickets), F8 (advance receipts), F10 (bills, receipts) and F11 (X/Z reports) fill it.
 */
import type { ReactNode } from 'react'
import { useTerminal } from '@/stores/terminal'

export function PaperSlip({
  logo = false,
  printedTo,
  children,
}: {
  logo?: boolean
  printedTo?: string
  children: ReactNode
}) {
  const branding = useTerminal((s) => s.config?.branding)
  const slip = (
    <div className="paper">
      {logo && branding?.logo_url ? (
        <div className="p-c">
          <img className="paper-logo" src={branding.logo_url} alt={branding.name} />
        </div>
      ) : null}
      {children}
    </div>
  )
  if (!printedTo) return slip
  return (
    <div>
      {slip}
      <div className="printed-to">{printedTo}</div>
    </div>
  )
}

/** Centred line; `big` for the ticket or receipt number. */
export function PaperLine({ big = false, children }: { big?: boolean; children: ReactNode }) {
  return <div className={big ? 'p-c p-big' : 'p-c'}>{children}</div>
}

/** Label left, amount right (prototype row()). */
export function PaperRow({
  label,
  value,
  big = false,
}: {
  label: ReactNode
  value: ReactNode
  big?: boolean
}) {
  return (
    <div className={`p-row${big ? ' p-big' : ''}`}>
      <span>{label}</span>
      <span>{value}</span>
    </div>
  )
}

/** Indented option or note under an item. */
export function PaperMod({ children }: { children: ReactNode }) {
  return <div className="p-mod">{children}</div>
}

export function PaperRule() {
  return <hr />
}
