/*
 * The three steps on the glass card (prototype loginView `right`): pick a name, PIN,
 * open a shift. Each returns the card's direct children, as the prototype's CSS expects
 * (.login-main > *, .login-main > .back).
 */
import { Icon } from '@/components/pos/icons'
import { Keypad, NumpadDisplay, PinDots } from '@/components/pos/Keypad'
import type { KeypadKey } from '@/components/pos/keypadRules'
import { formatClock } from '@/app/clockFormat'
import type { StaffMember } from '../types'
import { StaffAvatar } from './StaffAvatar'

export function BackToStaff({ onBack }: { onBack: () => void }) {
  return (
    <button type="button" className="btn ghost sm back" onClick={onBack}>
      <Icon name="back" />
      All staff
    </button>
  )
}

export function PickStep({
  staff,
  timeFormat,
  onPick,
}: {
  staff: StaffMember[]
  timeFormat: string
  onPick: (member: StaffMember) => void
}) {
  return (
    <>
      <h1>Who is using this terminal?</h1>
      <p className="muted">Tap your name, then enter your PIN.</p>
      <div className="staff">
        {staff.map((s) => (
          <button key={s.id} type="button" className="staff-tile" onClick={() => onPick(s)}>
            <StaffAvatar name={s.name} photoUrl={s.photo_url} size="xl" />
            <span>
              <strong>{s.name}</strong>
              <small>
                {s.role_label}
                {s.on_shift_since
                  ? `, on shift since ${formatClock(new Date(s.on_shift_since), timeFormat)}`
                  : ''}
              </small>
            </span>
          </button>
        ))}
      </div>
    </>
  )
}

export function PinStep({
  member,
  pinLength,
  entered,
  error,
  busy,
  onKey,
  onBack,
}: {
  member: StaffMember
  pinLength: number
  entered: number
  error: string
  busy: boolean
  onKey: (key: KeypadKey) => void
  onBack: () => void
}) {
  return (
    <>
      <BackToStaff onBack={onBack} />
      <div className="who-head">
        <StaffAvatar name={member.name} photoUrl={member.photo_url} size="xxl" />
        <div>
          <h1>{member.name}</h1>
          <p className="muted">
            {member.role_label}. Enter your {pinLength}-digit PIN.
          </p>
        </div>
      </div>
      <div className="pin-block">
        <PinDots count={entered} length={pinLength} />
        <div className="err" role="alert">
          {error}
        </div>
        <Keypad big onKey={onKey} disabled={busy} />
      </div>
    </>
  )
}

export function FloatStep({
  desk,
  amount,
  quickAmounts,
  canOpen,
  onKey,
  onQuick,
  onOpen,
  onBack,
}: {
  /** A front desk terminal (FD-01) uses the front desk wording. */
  desk: boolean
  /** The float as the person sees it: "LKR 10,000". */
  amount: string
  quickAmounts: Array<{ value: string; label: string }>
  canOpen: boolean
  onKey: (key: KeypadKey) => void
  onQuick: (value: string) => void
  onOpen: () => void
  onBack: () => void
}) {
  return (
    <>
      <BackToStaff onBack={onBack} />
      <h1>Open a shift</h1>
      <p className="muted">
        {desk
          ? 'No shift is open at the front desk. Count the cash in the front desk drawer and enter it as the opening float.'
          : 'No shift is open on this terminal. Count the cash in the drawer and enter it as the opening float.'}
      </p>
      <div className="pin-block">
        <NumpadDisplay value={amount} />
        <div className="chips">
          {quickAmounts.map((q) => (
            <button key={q.value} type="button" className="optchip" onClick={() => onQuick(q.value)}>
              {q.label}
            </button>
          ))}
        </div>
        <Keypad big onKey={onKey} />
        <button type="button" className="btn go wide" disabled={!canOpen} onClick={onOpen}>
          Open shift with {amount}
        </button>
      </div>
    </>
  )
}
