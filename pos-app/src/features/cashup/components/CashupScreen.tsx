/*
 * Cash-up (spec §11; prototype cashupView). Left: Count the drawer (one row per note and coin, − / +,
 * a side keypad, Next denomination, Clear all, Counted in drawer). Right: Shift summary (or Front desk
 * shift on a desk terminal, F11 D2), Print X report and Close shift.
 *
 * - The count stays on this terminal (F11 D6) and goes to the server only with Close shift.
 * - Close shift needs the hotel server and a manager; it prints the Z report, signs this terminal out
 *   and shows "Shift closed" over the sign-in screen.
 * - "Fill with expected (demo)" is [demo only] and is not built.
 */
import { useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { ulid } from 'ulid'
import { ApprovalDialog, Button, Keypad, NumpadDisplay } from '@/components/pos'
import { formatClock } from '@/app/clockFormat'
import { goTo } from '@/app/navigate'
import { ApiError, setStaffSession } from '@/lib/api'
import { compare, isZero } from '@/lib/money'
import { can, lock, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { toast } from '@/stores/toast'
import { requestApproval, usePaymentMethods, useReasons } from '@/features/billing/api'
import { failed } from '@/features/billing/modal'
import { useFormatters, type Formatters } from '@/features/orders/format'
import { CASHUP_KEY, closeShift, printXReport, useCashup } from '../api'
import * as C from '../count'
import { showCashupDialog } from '../dialogs'
import { clearSavedCount, loadCount, updateCount, useCount } from '../store'
import type { OpenShift, ShiftSummary } from '../types'

export const CLOSE_NEEDS_SERVER = "Closing a shift needs the hotel server. Count again when it's back."

/** A close the server may have done although its answer was lost: tried again with the same key. */
interface Attempt {
  key: string
  approvalId: string
  rows: ReturnType<typeof C.countRows>
  /** The rows as text, to tell whether the count changed since. */
  signature: string
}
let lastAttempt: Attempt | null = null

export function CashupScreen() {
  const query = useCashup()
  const settings = useTerminal((s) => s.settings)
  const denominations = (settings?.get('cashup.denominations') as string[] | undefined) ?? []
  const shift = query.data?.shift ?? null
  const summary = query.data?.summary ?? null

  if (!query.data) {
    return query.isError ? (
      <section className="pane empty" style={{ flex: 1, justifyContent: 'center' }}>
        <h1>Can&apos;t reach the hotel server.</h1>
      </section>
    ) : (
      <section className="cashup" aria-busy="true" />
    )
  }
  if (!shift || !summary) return <NoShift />
  return <CashupView shift={shift} summary={summary} denominations={denominations} />
}

function NoShift() {
  const { pathname } = useLocation()
  const navigate = useNavigate()
  return (
    <section className="pane empty" style={{ flex: 1, justifyContent: 'center' }}>
      <h1>No shift is open</h1>
      <p>Lock the terminal and sign in as a cashier to open a new shift.</p>
      <Button
        variant="primary"
        onClick={() => {
          lock(pathname)
          void navigate('/login')
        }}
      >
        Lock terminal
      </Button>
    </section>
  )
}

function CashupView({
  shift,
  summary,
  denominations,
}: {
  shift: OpenShift
  summary: ShiftSummary
  denominations: string[]
}) {
  const fmt = useFormatters()
  const count = useCount()
  const user = useSession((s) => s.user)
  const server = useTerminal((s) => s.server)
  const timeFormat = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')
  const reasons = useReasons().close_shift ?? []
  const qc = useQueryClient()
  const [approving, setApproving] = useState(false)
  const busy = useRef(false)

  useEffect(() => {
    void loadCount(shift.id, denominations)
  }, [shift.id, denominations])

  const state: C.CountState = count.shiftId === shift.id ? count : C.emptyCount(denominations)
  const counted = C.counted(state, denominations)
  const variance = C.variance(counted, summary.expected)
  const sel = state.sel
  const hasCount = compare(counted, 0) > 0

  const xReport = async () => {
    if (busy.current) return
    busy.current = true
    try {
      showCashupDialog({ kind: 'x', paper: await printXReport() })
    } catch (error) {
      failed(error)
    } finally {
      busy.current = false
    }
  }

  /** Sends the close; a lost answer is tried again with the same key (the server replays it). */
  const send = async (attempt: Attempt) => {
    if (busy.current) return
    busy.current = true
    lastAttempt = attempt
    try {
      const result = await closeShift(attempt.rows, attempt.approvalId, attempt.key)
      lastAttempt = null
      clearSavedCount()
      qc.removeQueries({ queryKey: CASHUP_KEY })
      // The server ended every session on this terminal: back to sign-in, no screen to return to.
      setStaffSession(null)
      useSession.setState({ user: null, next: null })
      goTo('/login')
      showCashupDialog({ kind: 'closed', paper: result.paper })
    } catch (error) {
      if (error instanceof ApiError && error.kind === 'network') toast(CLOSE_NEEDS_SERVER)
      else {
        lastAttempt = null
        failed(error)
      }
    } finally {
      busy.current = false
    }
  }

  const closeTapped = () => {
    if (!server) {
      toast(CLOSE_NEEDS_SERVER)
      return
    }
    const signature = JSON.stringify(C.countRows(state, denominations))
    if (lastAttempt && lastAttempt.signature === signature) void send(lastAttempt)
    else setApproving(true)
  }

  return (
    <section className="cashup">
      <div className="pane count-pane">
        <div className="ttl">
          <h1>Count the drawer</h1>
          <p className="muted">Tap a note or coin, then key how many. Or use − and +.</p>
        </div>
        <div className="count-body">
          <div className="drows">
            {denominations.map((d) => (
              <div
                key={d}
                className={`drow${sel === d ? ' sel' : ''}`}
                onClick={() => updateCount((s) => C.select(s, d))}
              >
                <span className="dval">
                  <small>{C.isNote(d) ? 'Note' : 'Coin'}</small>
                  <b>{fmt.fmt0(d)}</b>
                </span>
                <span className="stepper">
                  <button
                    type="button"
                    aria-label={`One less ${fmt.fmt0(d)}`}
                    onClick={(e) => {
                      e.stopPropagation()
                      updateCount((s) => C.step(s, d, -1))
                    }}
                  >
                    −
                  </button>
                  <span>{C.quantity(state, d)}</span>
                  <button
                    type="button"
                    aria-label={`One more ${fmt.fmt0(d)}`}
                    onClick={(e) => {
                      e.stopPropagation()
                      updateCount((s) => C.step(s, d, 1))
                    }}
                  >
                    +
                  </button>
                </span>
                <span className="damt">{fmt.money(C.rowAmount(state, d))}</span>
              </div>
            ))}
          </div>
          <div className="count-side">
            <div className="lbl">
              How many {sel && C.isNote(sel) ? 'notes' : 'coins'} of {sel ? fmt.fmt0(sel) : ''}?
            </div>
            <NumpadDisplay value={String(C.quantity(state, sel))} unit={`× ${sel ? fmt.fmt0(sel) : ''}`} />
            <Keypad onKey={(k) => updateCount((s) => C.key(s, k))} />
            <Button onClick={() => updateCount((s) => C.next(s, denominations))}>Next denomination</Button>
            <div style={{ display: 'flex', justifyContent: 'flex-end' }}>
              <button type="button" className="linkish" onClick={() => updateCount(C.clear)}>
                Clear all
              </button>
            </div>
          </div>
        </div>
        <div className="count-total">
          <span>Counted in drawer</span>
          <b>{fmt.money2(counted)}</b>
        </div>
      </div>
      <div className="pane sum-pane">
        <Summary
          shift={shift}
          summary={summary}
          counted={counted}
          variance={variance}
          fmt={fmt}
          opened={formatClock(new Date(shift.opened_at), timeFormat)}
        />
        <div className="sum-actions">
          <Button onClick={() => void xReport()}>Print X report</Button>
          <Button
            variant="primary"
            disabledReason={hasCount ? null : 'Count the drawer first'}
            title="Close the shift and print the Z report"
            onClick={closeTapped}
          >
            Close shift
          </Button>
        </div>
      </div>
      {approving ? (
        <ApprovalDialog
          title="Close the shift"
          sub={`Counted ${fmt.money2(counted)}, expected ${fmt.money2(summary.expected)}. Closing prints the Z report and signs everyone out.`}
          reasons={reasons.map((r) => r.label)}
          selfApprover={can(user, 'approvals.grant') ? (user?.short ?? null) : null}
          verify={(pin, label) =>
            requestApproval({
              action: 'close_shift',
              reason_id: reasons.find((r) => r.label === label)?.id ?? '',
              ...(pin === null ? {} : { pin }),
            })
          }
          onApproved={(_by, _reason, id) => {
            setApproving(false)
            const rows = C.countRows(state, denominations)
            if (id) void send({ key: ulid(), approvalId: id, rows, signature: JSON.stringify(rows) })
          }}
          onClose={() => setApproving(false)}
        />
      ) : null}
    </section>
  )
}

function Summary({
  shift,
  summary: s,
  counted,
  variance,
  fmt,
  opened,
}: {
  shift: OpenShift
  summary: ShiftSummary
  counted: string
  variance: { kind: C.VarianceKind; amount: string }
  fmt: Formatters
  opened: string
}) {
  const methods = usePaymentMethods()
  const cards = methods.filter((m) => m.kind === 'card').map((m) => m.name)
  const a = s.advances
  const row = (label: string, value: string, strong = false) => (
    <>
      <dt className={strong ? 'strong' : ''}>{label}</dt>
      <dd className={strong ? 'strong' : ''}>{value}</dd>
    </>
  )
  const nonZero = (v: string) => !isZero(v)
  const chip = (
    <>
      <dt>Difference</dt>
      <dd>
        <span className={`var ${variance.kind}`}>
          {variance.kind === 'ok'
            ? 'Balanced'
            : `${variance.kind === 'short' ? 'Short' : 'Over'} ${fmt.money2(variance.amount)}`}
        </span>
      </dd>
    </>
  )
  const who = shift.opened_by.short

  if (s.drawer === 'front_desk') {
    return (
      <>
        <div className="ttl">
          <h1>Front desk shift</h1>
          <p className="muted">
            {who}, opened {opened}, {a.count} room advance{a.count === 1 ? '' : 's'}
          </p>
        </div>
        <dl className="sum">
          {row('Opening float', fmt.num2(s.opening_float))}
          {row('Cash room advances, net', fmt.num2(a.cash_net))}
          {nonZero(s.sales.cash) ? row('Cash from room bills', fmt.num2(s.sales.cash)) : null}
          {row('Expected in drawer', fmt.num2(s.expected), true)}
          {row('Counted', fmt.num2(counted), true)}
          {chip}
          <div className="sep" />
          {row(`Room advances taken (${a.count})`, fmt.num2(a.taken), true)}
          {a.by_method.map((m) => (
            <Row key={m.code} label={m.name} value={fmt.num2(m.amount)} />
          ))}
          <div className="sep" />
          {row('Room bills paid at check-out', fmt.num2(s.sales.total))}
        </dl>
        <p className="hint left">
          Room advances are money held for guests. They come off the room bill at check-out.
        </p>
      </>
    )
  }

  return (
    <>
      <div className="ttl">
        <h1>Shift summary</h1>
        <p className="muted">
          {who}, opened {opened}, {s.receipts} receipts
        </p>
      </div>
      <dl className="sum">
        {row('Opening float', fmt.num2(s.opening_float))}
        {row('Cash sales', fmt.num2(s.sales.cash))}
        {nonZero(a.cash_net) ? row('Cash table advances, net', fmt.num2(a.cash_net)) : null}
        {row('Expected in drawer', fmt.num2(s.expected), true)}
        {row('Counted', fmt.num2(counted), true)}
        {chip}
        <div className="sep" />
        {row(cards.length ? `Card (${cards.join(', ')})` : 'Card', fmt.num2(s.sales.cards))}
        {row('Bank, cheque and vouchers', fmt.num2(s.sales.other))}
        {row('Charged to rooms', fmt.num2(s.sales.rooms))}
        {row('All sales', fmt.num2(s.sales.total), true)}
        <div className="sep" />
        {row(`Table advances taken (${a.count})`, fmt.num2(a.taken))}
        {row('Advances used on bills', fmt.num2(a.used))}
        {nonZero(a.refunded) ? row('Advances refunded', fmt.num2(a.refunded)) : null}
        {nonZero(a.kept) ? row('Advances kept (cancelled, no-show)', fmt.num2(a.kept)) : null}
        <div className="sep" />
        {row('Discounts given', fmt.num2(s.discounts))}
        {row(`Voids (${s.voids.count})`, fmt.num2(s.voids.amount))}
        {row(`Orders still open (${s.open_orders.count})`, fmt.num2(s.open_orders.total))}
      </dl>
      <p className="hint left">Open orders stay open and move to the next shift.</p>
    </>
  )
}

function Row({ label, value }: { label: string; value: string }) {
  return (
    <>
      <dt>{label}</dt>
      <dd>{value}</dd>
    </>
  )
}
