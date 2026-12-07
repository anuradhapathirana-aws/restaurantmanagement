/*
 * Sign-in, PIN and shift open (spec §1; prototype loginView, signIn, enterApp and the
 * lpin / float-key / float-quick / shift-open / lback actions).
 *
 * - The PIN is checked by the server on the last digit and never kept: the typed digits
 *   live in a ref (fast taps keep every digit) and are cleared after each try.
 * - A right PIN starts the staff session at once (the shift is opened with it). The
 *   person counts as signed in only once they reach a screen; "All staff" from the float
 *   step ends that session again.
 */
import { useEffect, useEffectEvent, useRef, useState, type CSSProperties } from 'react'
import { useNavigate } from 'react-router'
import { ulid } from 'ulid'
import { editBuf, type KeypadKey } from '@/components/pos/keypadRules'
import { setStaffSession } from '@/lib/api'
import { formatNumber, formatWhole } from '@/lib/money'
import { endStaffSession, signIn, useSession, type SessionUser } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { toast } from '@/stores/toast'
import { homeView, isView, resolveView } from '@/app/nav'
import { fieldError, openShift, signInWithPin, useStaffList } from '../api'
import type { SignInResult, StaffMember } from '../types'
import { LoginClock } from './LoginClock'
import { LoginSide } from './LoginSide'
import { FloatStep, PickStep, PinStep } from './SignInSteps'

type Step =
  | { kind: 'pick' }
  | { kind: 'pin'; member: StaffMember }
  // One Idempotency-Key per float step: tapping Open again after a lost answer gets the
  // shift the first tap opened, not "A shift is already open".
  | { kind: 'float'; result: SignInResult; openKey: string }

/** "10000.00" → "10000": the float keypad works in whole rupees, like the prototype. */
const wholeRupees = (value: string): string => value.split('.')[0]?.replace(/^0+(?=\d)/, '') ?? ''

export function SignInScreen() {
  const navigate = useNavigate()
  const config = useTerminal((s) => s.config)
  const settings = useTerminal((s) => s.settings)
  const { data: list } = useStaffList()

  const [step, setStep] = useState<Step>({ kind: 'pick' })
  const [entered, setEntered] = useState(0)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [float, setFloat] = useState('')
  const pin = useRef('')
  const checking = useRef(false)

  // The person's own PIN length, so a changed security.pin_length doesn't lock them out.
  const pinLength =
    (step.kind === 'pin' ? step.member.pin_length : null) ?? settings?.int('security.pin_length') ?? 4
  const timeFormat = settings?.string('locale.time_format') ?? '24h'
  const moneyFormat = settings?.moneyFormat()

  const showMoney = (value: string): string => (moneyFormat ? formatWhole(value || '0', moneyFormat) : value)

  const resetPin = () => {
    pin.current = ''
    setEntered(0)
  }

  const backToStaff = () => {
    if (step.kind === 'float') endStaffSession()
    resetPin()
    setError('')
    setStep({ kind: 'pick' })
  }

  /* Prototype enterApp: the remembered screen if this person may see it, else their first screen. */
  const enterApp = (result: SignInResult) => {
    const u = result.user
    const user: SessionUser = {
      id: u.id,
      name: u.name,
      short: u.short,
      role: u.role,
      permissions: u.permissions,
      photoUrl: u.photo_url,
    }
    const next = useSession.getState().next?.replace(/^\//, '') ?? ''
    signIn(user, result.session)
    useSession.setState({ next: null })
    const view = isView(next) ? resolveView(next, user, config).view : homeView(user, config)
    void navigate(`/${view}`)
    toast(`Signed in as ${u.short}.`)
  }

  const check = async (member: StaffMember, typed: string) => {
    checking.current = true
    setBusy(true)
    try {
      const result = await signInWithPin(member.id, typed)
      setStaffSession(result.session)
      if (result.needs_shift) {
        setFloat(wholeRupees(settings?.string('cashup.opening_float_default') ?? '0'))
        setStep({ kind: 'float', result, openKey: ulid() })
      } else {
        enterApp(result)
      }
    } catch (e) {
      setError(fieldError(e, 'pin'))
    } finally {
      resetPin()
      checking.current = false
      setBusy(false)
    }
  }

  const pressPin = (key: KeypadKey) => {
    if (step.kind !== 'pin' || checking.current) return
    setError('')
    if (key === 'c') pin.current = ''
    else if (key === 'b') pin.current = pin.current.slice(0, -1)
    else if (pin.current.length < pinLength) pin.current += key
    setEntered(pin.current.length)
    if (pin.current.length === pinLength) void check(step.member, pin.current)
  }

  /* A physical keyboard's digit keys type the PIN too (prototype keydown handler). */
  const onDigitKey = useEffectEvent((key: string) => pressPin(key))
  const onPinStep = step.kind === 'pin'
  useEffect(() => {
    if (!onPinStep) return
    const onKeyDown = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null
      const typing = target?.matches('input, textarea, select, [contenteditable="true"]') ?? false
      if (typing || e.ctrlKey || e.metaKey || e.altKey || !/^[0-9]$/.test(e.key)) return
      onDigitKey(e.key)
    }
    document.addEventListener('keydown', onKeyDown)
    return () => document.removeEventListener('keydown', onKeyDown)
  }, [onPinStep])

  const openTheShift = async (result: SignInResult, openKey: string) => {
    setBusy(true)
    try {
      const shift = await openShift(float, openKey)
      enterApp(result)
      toast(`Shift opened with a float of ${showMoney(shift.opening_float)}.`)
    } catch (e) {
      toast(fieldError(e, 'opening_float'))
    } finally {
      setBusy(false)
    }
  }

  const photo = config?.branding.login_background_url
  const style = photo ? ({ '--login-photo': `url(${JSON.stringify(photo)})` } as CSSProperties) : undefined

  let card
  if (step.kind === 'pin') {
    card = (
      <PinStep
        member={step.member}
        pinLength={pinLength}
        entered={entered}
        error={error}
        busy={busy}
        onKey={pressPin}
        onBack={backToStaff}
      />
    )
  } else if (step.kind === 'float') {
    const stored = settings?.get('cashup.float_quick_amounts')
    const quick = Array.isArray(stored) ? stored : []
    card = (
      <FloatStep
        desk={config?.terminal.kind === 'desk'}
        amount={showMoney(float)}
        quickAmounts={quick.map((v) => ({
          value: wholeRupees(String(v)),
          label: moneyFormat ? formatNumber(String(v), moneyFormat, 0) : String(v),
        }))}
        canOpen={Number(float) > 0 && !busy}
        onKey={(k) => setFloat((f) => editBuf(f, k, 7))}
        onQuick={setFloat}
        onOpen={() => void openTheShift(step.result, step.openKey)}
        onBack={backToStaff}
      />
    )
  } else {
    card = (
      <PickStep
        staff={list?.staff ?? []}
        timeFormat={timeFormat}
        onPick={(member) => {
          resetPin()
          setError('')
          setStep({ kind: 'pin', member })
        }}
      />
    )
  }

  return (
    <section className="login" style={style}>
      <LoginSide list={list} />
      <div className="pane login-main">
        <LoginClock />
        {card}
      </div>
    </section>
  )
}
