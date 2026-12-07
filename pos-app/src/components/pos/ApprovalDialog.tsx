/*
 * Manager approval (spec §0.4; prototype approval, pinHTML, A.pin, A.reason,
 * A['approve-self']): one dialog for line voids, big discounts, order voids and shift close.
 *
 * - Reason chips, then a 4-dot PIN pad, with "Ask a manager to enter their PIN." under it.
 * - A signed-in manager approves without a PIN: "Approve as {name}".
 * - The server checks the PIN (F9 passes `verify`); the PIN is never kept on the terminal.
 * - "Demo PIN: 1234" is [demo only] and is not shown.
 */
import { useState } from 'react'
import { Button } from './Button'
import { Dialog } from './Dialog'
import { Keypad, PinDots } from './Keypad'
import { APPROVAL_TEXT, type PinCheck } from './approvalText'

export interface ApprovalDialogProps {
  title?: string
  sub?: string
  reasons: string[]
  /** The signed-in user's short name when they may approve themselves (approvals.grant), else null. */
  selfApprover: string | null
  verify: (pin: string, reason: string) => Promise<PinCheck>
  onApproved: (approver: string, reason: string) => void
  onClose: () => void
}

export function ApprovalDialog({
  title = APPROVAL_TEXT.title,
  sub,
  reasons,
  selfApprover,
  verify,
  onApproved,
  onClose,
}: ApprovalDialogProps) {
  const [reason, setReason] = useState(reasons[0] ?? '')
  const [entered, setEntered] = useState('')
  const [err, setErr] = useState('')
  const [checking, setChecking] = useState(false)

  const press = async (k: string) => {
    if (checking) return
    setErr('')
    const next =
      k === 'c' ? '' : k === 'b' ? entered.slice(0, -1) : entered.length < 4 ? entered + k : entered
    setEntered(next)
    if (next.length !== 4) return
    setChecking(true)
    const result = await verify(next, reason).catch((): PinCheck => ({ ok: false, error: 'unreachable' }))
    setChecking(false)
    if (result.ok) {
      onApproved(result.approver, reason)
      return
    }
    setErr(APPROVAL_TEXT[result.error])
    setEntered('')
  }

  return (
    <Dialog
      title={title}
      sub={sub}
      onClose={onClose}
      footer={
        selfApprover ? (
          <>
            <Button onClick={onClose}>Cancel</Button>
            <Button variant="primary" onClick={() => onApproved(selfApprover, reason)}>
              Approve as {selfApprover}
            </Button>
          </>
        ) : null
      }
    >
      <fieldset>
        <legend>Reason</legend>
        <div className="chips">
          {reasons.map((r) => (
            <button
              key={r}
              type="button"
              className={`optchip${reason === r ? ' on' : ''}`}
              onClick={() => setReason(r)}
            >
              {r}
            </button>
          ))}
        </div>
      </fieldset>
      {selfApprover ? (
        <p className="hint left">{APPROVAL_TEXT.self}</p>
      ) : (
        <>
          <PinDots count={entered.length} />
          <div className="err" role="alert" style={{ textAlign: 'center' }}>
            {err}
          </div>
          <Keypad onKey={(k) => void press(k)} />
          <div className="hint">{APPROVAL_TEXT.hint}</div>
        </>
      )}
    </Dialog>
  )
}
