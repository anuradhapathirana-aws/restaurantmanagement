/*
 * Manager approval (spec §0.4; prototype approval, pinHTML, A.pin, A.reason,
 * A['approve-self']): one dialog for line voids, big discounts, order voids and shift close.
 *
 * - Reason chips, then a 4-dot PIN pad, with "Ask a manager to enter their PIN." under it.
 * - A signed-in manager approves without a PIN: "Approve as {name}". The server still records
 *   it, so `verify` runs with no PIN (F9).
 * - The server checks the PIN (`verify`); the PIN is never kept on the terminal.
 * - "Demo PIN: 1234" is [demo only] and is not shown.
 */
import { useRef, useState } from 'react'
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
  /** pin null: the signed-in manager approves it themselves. */
  verify: (pin: string | null, reason: string) => Promise<PinCheck>
  /** id: the approval the server wrote, when it wrote one. */
  onApproved: (approver: string, reason: string, id?: string) => void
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
  // Refs, not state: two fast taps in one frame must both see the latest digits, and a
  // tap while the PIN is being checked must not start a second check.
  const pin = useRef('')
  const checking = useRef(false)

  /** Asks the server; true when it approved. A wrong PIN or a refusal shows its message. */
  const check = async (typed: string | null): Promise<boolean> => {
    checking.current = true
    const result = await verify(typed, reason).catch((): PinCheck => ({ ok: false, error: 'unreachable' }))
    checking.current = false
    if (result.ok) {
      onApproved(result.approver, reason, result.id)
      return true
    }
    setErr(result.error === 'refused' ? result.message : APPROVAL_TEXT[result.error])
    return false
  }

  const press = async (k: string) => {
    if (checking.current) return
    setErr('')
    const now = pin.current
    const next = k === 'c' ? '' : k === 'b' ? now.slice(0, -1) : now.length < 4 ? now + k : now
    pin.current = next
    setEntered(next)
    if (next.length !== 4) return
    if (await check(next)) return
    pin.current = ''
    setEntered('')
  }

  const approveSelf = () => {
    if (checking.current) return
    setErr('')
    void check(null)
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
            <Button variant="primary" onClick={approveSelf}>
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
        <>
          <p className="hint left">{APPROVAL_TEXT.self}</p>
          {err ? (
            <div className="err" role="alert">
              {err}
            </div>
          ) : null}
        </>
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
