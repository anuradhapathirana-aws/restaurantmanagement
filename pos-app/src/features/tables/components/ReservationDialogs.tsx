/*
 * The reservation dialogs (spec §8; prototype resvHTML, resGuestHTML, resTablesFieldset,
 * resDetailHTML, resTablesHTML, paperAdvance, res-cancel, res-cancel-do, res-receipt and
 * openOrdersHTML). Same DOM, classes and wording as the prototype. One host for the floor plan,
 * Open orders and the cart, so a booking can be opened from any of them.
 */
import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ApprovalDialog, Dialog, Keypad, NumpadDisplay, editBuf } from '@/components/pos'
import { formatClock } from '@/app/clockFormat'
import { requestApproval, usePaymentMethods, useReasons } from '@/features/billing/api'
import { useSavedGuestLookup } from '@/features/orders/api'
import { useFormatters, type Formatters } from '@/features/orders/format'
import { DEFAULT_COUNTRY_CODE, normalizePhone } from '@/features/orders/guest'
import { can, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { useFloor } from '../api'
import { allTables, shapeOf } from '../floor'
import {
  advanceChips,
  clashes,
  defaultGuests,
  holdLabel,
  isoDay,
  perGuestAdvance,
  reserveProblem,
  reserveRules,
  seatNote,
  tablesLine,
  tablesProblem,
  whenLabel,
  type Reservation,
  type ReserveRules,
} from '../reserve'
import {
  book,
  cancelBooking,
  changeTables,
  closeReservation,
  giveToWalkIn,
  markNoShow,
  reprintAdvance,
  seat,
  showReservation,
  useReservationModal,
  useReservations,
} from '../reservations'
import type { FloorTable } from '../types'
import { AdvanceSlip } from './AdvanceSlip'
import { OpenOrdersDialog } from './OpenOrdersDialog'
import { ShapeIcon } from './ShapeIcon'

/** The advance's payment methods: cash, cards and bank transfer (server TakeAdvance::KINDS). */
const ADVANCE_KINDS = new Set(['cash', 'card', 'bank'])

/** Whole rupees as the keypad shows them: "4000.00" → "4000". */
const wholeOf = (v: string): string => String(Math.round(Number(v)))

const today = (): string => isoDay(new Date())
const nowMinutes = (): number => {
  const d = new Date()
  return d.getHours() * 60 + d.getMinutes()
}

export function ReservationDialogs() {
  const modal = useReservationModal((s) => s.modal)
  if (!modal) return null
  return <ReservationModalView modal={modal} />
}

function ReservationModalView({
  modal,
}: {
  modal: NonNullable<ReturnType<typeof useReservationModal.getState>['modal']>
}) {
  const fmt = useFormatters()
  const reservations = useReservations()
  const byId = (id: string) => (reservations.data ?? []).find((r) => r.id === id)

  switch (modal.kind) {
    case 'reserve':
      return <ReserveDialog tableIds={modal.tableIds} />
    case 'reserved':
      return (
        <Dialog
          title="Table reserved"
          sub={`${modal.reservation.number}: ${modal.reservation.name}, ${whenLabel(modal.reservation.date, today())} at ${modal.reservation.time}, table ${modal.reservation.tables.map((t) => t.code).join(' + ')}. Advance receipt printed.`}
          onClose={closeReservation}
          footer={
            <button type="button" className="btn primary" onClick={closeReservation}>
              Done
            </button>
          }
        >
          <div className="tickets">
            <AdvanceSlip paper={modal.paper} fmt={fmt} />
          </div>
        </Dialog>
      )
    case 'receipt':
      return (
        <Dialog
          title="Advance receipt"
          sub={`${modal.paper.number}, reprint`}
          onClose={closeReservation}
          footer={
            <button type="button" className="btn primary" onClick={closeReservation}>
              Done
            </button>
          }
        >
          <div className="tickets">
            <AdvanceSlip paper={modal.paper} fmt={fmt} />
          </div>
        </Dialog>
      )
    case 'open':
      return <OpenOrdersDialog />
    default: {
      const r = byId(modal.id)
      if (!r) return null
      if (modal.kind === 'detail') return <ReservationDialog r={r} fromTable={modal.fromTable} fmt={fmt} />
      if (modal.kind === 'tables') return <ChangeTablesDialog r={r} fromTable={modal.fromTable} />
      if (modal.kind === 'cancel') return <CancelDialog r={r} fmt={fmt} />
      return <RefundApproval r={r} fmt={fmt} />
    }
  }
}

/* ---------- the table chips and their legend (prototype resTablesFieldset) ---------- */

function TablesFieldset({
  tables,
  picked,
  guests,
  rules,
  clash,
  onToggle,
}: {
  tables: Array<FloorTable & { section: string }>
  picked: string[]
  guests: number
  rules: ReserveRules
  clash: (id: string) => boolean
  onToggle: (id: string) => void
}) {
  const chosen = picked.flatMap((id) => tables.filter((t) => t.id === id))
  return (
    <fieldset>
      <legend>
        Tables{' '}
        <small>
          ({seatNote(chosen, guests).replace(/\.$/, '')}. Held {holdLabel(rules.holdMinutes)} either side.)
        </small>
      </legend>
      <div className="tchips">
        {tables.map((t) => {
          const busy = clash(t.id)
          const on = picked.includes(t.id)
          return (
            <button
              key={t.id}
              type="button"
              className={`optchip${on ? ' on' : ''}`}
              aria-pressed={on}
              disabled={busy}
              title={
                busy
                  ? 'Already reserved around this time'
                  : `${shapeOf(t.shape).label} table, ${t.seats} seats`
              }
              onClick={() => onToggle(t.id)}
            >
              {t.code}
              <small>
                <ShapeIcon shape={t.shape} />
                {t.seats}
              </small>
            </button>
          )
        })}
      </div>
    </fieldset>
  )
}

const toggle = (list: string[], id: string): string[] =>
  list.includes(id) ? list.filter((x) => x !== id) : [...list, id]

/* ---------- Reserve a table (prototype resvHTML) ---------- */

function ReserveDialog({ tableIds }: { tableIds: string[] }) {
  const qc = useQueryClient()
  const fmt = useFormatters()
  const settings = useTerminal((s) => s.settings)
  const countryCode = settings?.int('privacy.phone_country_code') ?? DEFAULT_COUNTRY_CODE
  const rules = reserveRules(settings)
  const floor = useFloor()
  const reservations = useReservations()
  const methods = usePaymentMethods().filter((m) => ADVANCE_KINDS.has(m.kind))
  const tables = allTables(floor.data)
  const seats = tableIds.reduce((n, id) => n + (tables.find((t) => t.id === id)?.seats ?? 0), 0)

  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [save, setSave] = useState(false)
  const [date, setDate] = useState(today)
  const [time, setTime] = useState(
    rules.slots.includes(rules.defaultTime) ? rules.defaultTime : (rules.slots[0] ?? '20:00'),
  )
  const [guests, setGuests] = useState(() => defaultGuests(seats, rules.maxGuests))
  const [picked, setPicked] = useState(tableIds)
  const [buf, setBuf] = useState(() =>
    wholeOf(perGuestAdvance(rules.perGuest, defaultGuests(seats, rules.maxGuests))),
  )
  const [method, setMethod] = useState('cash')
  const [note, setNote] = useState('')
  const [err, setErr] = useState('')

  const list = reservations.data ?? []
  const clashAt = (d: string, t: string) => (id: string) => clashes(id, d, t, list, rules.holdMinutes, null)
  const clash = clashAt(date, time)
  /** A date or time change drops the tables that now clash (prototype rs-date / rs-time). */
  const moveTo = (d: string, t: string) => {
    const c = clashAt(d, t)
    setPicked((p) => p.filter((id) => !c(id)))
  }

  const canSave = !!(name.trim() && normalizePhone(phone, countryCode))
  const saved = useSavedGuestLookup(phone, countryCode, true)
  const chosen = picked.flatMap((id) => tables.filter((t) => t.id === id))
  const advance = Number(buf) || 0

  const submit = async () => {
    const problem = reserveProblem(
      { name, phone, date, time, guests, buf },
      tablesProblem(chosen, guests, clash),
      today(),
      nowMinutes(),
      countryCode,
    )
    setErr(problem)
    if (problem) return
    setErr(
      await book(
        qc,
        {
          name: name.trim(),
          phone: phone.trim(),
          save_guest: save && canSave,
          date,
          time,
          guests,
          table_ids: picked,
          note: note.trim(),
          advance: String(advance),
          method,
        },
        fmt,
      ),
    )
  }

  return (
    <Dialog
      title="Reserve a table"
      sub="Take an advance now. It is deducted from the final bill."
      size="xwide"
      onClose={closeReservation}
      footer={
        <>
          <button type="button" className="btn" onClick={closeReservation}>
            Cancel
          </button>
          <button type="button" className="btn go" onClick={() => void submit()}>
            Take {fmt.money(String(advance))} and reserve
          </button>
        </>
      }
    >
      <div className="resv">
        <div className="resv-left">
          <div className="resv-row">
            <label className="field">
              Guest name
              <input
                type="text"
                id="rs-name"
                value={name}
                placeholder="e.g. Mrs. Jayasuriya"
                aria-label="Guest name"
                onChange={(e) => setName(e.target.value)}
              />
            </label>
            <label className="field">
              Phone
              <input
                type="tel"
                id="rs-phone"
                value={phone}
                placeholder="07X XXX XXXX"
                aria-label="Phone"
                onChange={(e) => setPhone(e.target.value)}
              />
            </label>
          </div>
          <div className="resv-guest" id="rs-guest">
            <button
              type="button"
              className={`optchip${save && canSave ? ' on' : ''}`}
              aria-pressed={save && canSave}
              disabled={!canSave}
              title={
                canSave
                  ? 'Only when the guest agrees. Their name and phone are kept for next time.'
                  : 'Enter a name and phone first.'
              }
              onClick={() => setSave((v) => !v)}
            >
              Save to guest list
            </button>
            {saved && name !== saved.name ? (
              <>
                <span className="ctx-note">Saved guest: {saved.name}.</span>
                <button
                  type="button"
                  className="btn sm"
                  onClick={() => {
                    setName(saved.name)
                    setSave(true)
                  }}
                >
                  Use these details
                </button>
              </>
            ) : null}
          </div>
          <div className="resv-row three">
            <label className="field">
              Date
              <input
                type="date"
                id="rs-date"
                value={date}
                min={today()}
                onChange={(e) => {
                  const d = !e.target.value || e.target.value < today() ? today() : e.target.value
                  setDate(d)
                  moveTo(d, time)
                  setErr('')
                }}
              />
            </label>
            <label className="field">
              Time
              <select
                id="rs-time"
                value={time}
                onChange={(e) => {
                  setTime(e.target.value)
                  moveTo(date, e.target.value)
                  setErr('')
                }}
              >
                {rules.slots.map((s) => (
                  <option key={s}>{s}</option>
                ))}
              </select>
            </label>
            <div className="field">
              Guests
              <span className="stepper">
                <button
                  type="button"
                  aria-label="Fewer guests"
                  onClick={() => {
                    setGuests((g) => Math.max(1, g - 1))
                    setErr('')
                  }}
                >
                  −
                </button>
                <span>{guests}</span>
                <button
                  type="button"
                  aria-label="More guests"
                  onClick={() => {
                    setGuests((g) => Math.min(rules.maxGuests, g + 1))
                    setErr('')
                  }}
                >
                  +
                </button>
              </span>
            </div>
          </div>
          <TablesFieldset
            tables={tables}
            picked={picked}
            guests={guests}
            rules={rules}
            clash={clash}
            onToggle={(id) => {
              setPicked((p) => toggle(p, id))
              setErr('')
            }}
          />
          <label className="field">
            Note
            <input
              type="text"
              id="rs-note"
              value={note}
              placeholder="e.g. birthday, high chair, window seat"
              aria-label="Reservation note"
              onChange={(e) => setNote(e.target.value)}
            />
          </label>
          <div className="err" role="alert">
            {err}
          </div>
        </div>
        <div className="resv-right">
          <div className="lbl">Advance</div>
          <NumpadDisplay value={fmt.num2(String(advance))} unit="LKR" />
          <div className="quick">
            {advanceChips(rules.perGuest, guests, rules.quickAmounts).map((v) => (
              <button key={v} type="button" className="btn sm" onClick={() => setBuf(wholeOf(v))}>
                {fmt.fmt0(v)}
              </button>
            ))}
          </div>
          <Keypad variant="money" onKey={(k) => setBuf((b) => editBuf(b, k, 7))} />
          <div className="lbl">Paid by</div>
          <div className="mchips">
            {methods.map((m) => (
              <button
                key={m.code}
                type="button"
                className={`optchip${method === m.code ? ' on' : ''}`}
                onClick={() => setMethod(m.code)}
              >
                {m.name}
              </button>
            ))}
          </div>
        </div>
      </div>
    </Dialog>
  )
}

/* ---------- the reservation (prototype resDetailHTML) ---------- */

function ReservationDialog({ r, fromTable, fmt }: { r: Reservation; fromTable?: string; fmt: Formatters }) {
  const qc = useQueryClient()
  const user = useSession((s) => s.user)
  const timeFormat = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')
  const floor = useFloor()
  const tables = allTables(floor.data)
  const busy = r.tables.filter((t) => tables.find((x) => x.id === t.id)?.order).map((t) => t.code)
  const isToday = r.date === today()
  const canSeat = isToday && r.tables.length > 0 && !busy.length
  const booker = can(user, 'reservations.book')
  const a = r.advance
  return (
    <Dialog
      title={`Reservation ${r.number}`}
      sub={`${r.name}, ${r.guests} guests, ${whenLabel(r.date, today())} at ${r.time}`}
      size="wide"
      onClose={closeReservation}
      footer={
        <>
          {booker ? (
            <>
              <button
                type="button"
                className="btn"
                onClick={() => showReservation({ kind: 'cancel', id: r.id })}
              >
                Cancel booking
              </button>
              {isToday ? (
                <button type="button" className="btn" onClick={() => void markNoShow(qc, r, fmt)}>
                  No-show
                </button>
              ) : null}
            </>
          ) : null}
          <button type="button" className="btn" onClick={() => void reprintAdvance(r)}>
            Advance receipt
          </button>
          {fromTable ? (
            <button type="button" className="btn" onClick={() => void giveToWalkIn(qc, r, fromTable)}>
              Give table to a walk-in
            </button>
          ) : null}
          <span className="spacer" />
          <button
            type="button"
            className="btn primary"
            disabled={!canSeat}
            onClick={() => void seat(qc, r, fmt)}
          >
            Guests arrived, seat them
          </button>
        </>
      }
    >
      <dl className="summary">
        <dt>Table</dt>
        <dd className="res-tables">
          {tablesLine(r)}
          {booker ? (
            <button
              type="button"
              className="btn sm"
              onClick={() =>
                showReservation({ kind: 'tables', id: r.id, ...(fromTable ? { fromTable } : {}) })
              }
            >
              Change tables
            </button>
          ) : null}
        </dd>
        <dt>Phone</dt>
        <dd>{r.phone}</dd>
        <dt>Advance</dt>
        <dd>{a ? `${fmt.money2(a.amount)}, ${a.method_name.toLowerCase()}, receipt ${a.number}` : '–'}</dd>
        {r.note ? (
          <>
            <dt>Note</dt>
            <dd>{r.note}</dd>
          </>
        ) : null}
        <dt>Booked by</dt>
        <dd>
          {r.booked_by}, {formatClock(new Date(r.booked_at), timeFormat)}
        </dd>
      </dl>
      {busy.length ? (
        <p className="hint left">
          Table {busy.join(', ')} is occupied right now. Seat the guests when it is free, or move the booking
          to another table.
        </p>
      ) : null}
      {!isToday ? (
        <p className="hint left">This booking is for another day. Seat the guests on the day.</p>
      ) : null}
    </Dialog>
  )
}

/* ---------- Change tables (D3; prototype resTablesHTML) ---------- */

function ChangeTablesDialog({ r, fromTable }: { r: Reservation; fromTable?: string }) {
  const qc = useQueryClient()
  const settings = useTerminal((s) => s.settings)
  const rules = reserveRules(settings)
  const floor = useFloor()
  const reservations = useReservations()
  const tables = allTables(floor.data)
  const [picked, setPicked] = useState(() => r.tables.map((t) => t.id))
  const [err, setErr] = useState('')
  const clash = (id: string) => clashes(id, r.date, r.time, reservations.data ?? [], rules.holdMinutes, r.id)
  const back = () => showReservation({ kind: 'detail', id: r.id, ...(fromTable ? { fromTable } : {}) })

  const save = async () => {
    const chosen = picked.flatMap((id) => tables.filter((t) => t.id === id))
    const problem = tablesProblem(chosen, r.guests, clash)
    setErr(problem)
    if (problem) return
    // Floor order, as the prototype sorts them.
    const ordered = tables.filter((t) => picked.includes(t.id)).map((t) => t.id)
    setErr(await changeTables(qc, r, ordered, fromTable))
  }

  return (
    <Dialog
      title={`Change tables for ${r.number}`}
      sub={`${r.name}, ${r.guests} guests, ${whenLabel(r.date, today())} at ${r.time}`}
      size="wide"
      onClose={closeReservation}
      footer={
        <>
          <button type="button" className="btn" onClick={back}>
            Back
          </button>
          <span className="spacer" />
          <button type="button" className="btn primary" onClick={() => void save()}>
            Save tables
          </button>
        </>
      }
    >
      <TablesFieldset
        tables={tables}
        picked={picked}
        guests={r.guests}
        rules={rules}
        clash={clash}
        onToggle={(id) => {
          setPicked((p) => toggle(p, id))
          setErr('')
        }}
      />
      <div className="err" role="alert">
        {err}
      </div>
    </Dialog>
  )
}

/* ---------- Cancel booking (prototype res-cancel, res-cancel-do) ---------- */

function CancelDialog({ r, fmt }: { r: Reservation; fmt: Formatters }) {
  const qc = useQueryClient()
  const cutoff = useTerminal((s) => s.settings?.int('reservations.refund_cutoff_hours') ?? 24)
  const a = r.advance
  const amount = a?.amount ?? '0'
  return (
    <Dialog
      title={`Cancel ${r.number}`}
      sub={`${r.name}, ${r.time}, advance ${fmt.money2(amount)} by ${(a?.method_name ?? '').toLowerCase()}`}
      onClose={closeReservation}
      footer={
        <>
          <button type="button" className="btn" onClick={closeReservation}>
            Back
          </button>
          <span className="spacer" />
          <button type="button" className="btn" onClick={() => void cancelBooking(qc, r, null, fmt)}>
            Keep advance
          </button>
          <button
            type="button"
            className="btn danger"
            onClick={() => showReservation({ kind: 'refund', id: r.id })}
          >
            Refund {fmt.money(amount)}
          </button>
        </>
      }
    >
      <p>
        Refund the advance if the guest cancelled in time ({cutoff} hours before). Otherwise keep it as a
        cancellation fee. Refunds need a manager.
      </p>
    </Dialog>
  )
}

/** "Approve the refund": a manager's PIN and a reason (reservation_cancel). */
function RefundApproval({ r, fmt }: { r: Reservation; fmt: Formatters }) {
  const qc = useQueryClient()
  const user = useSession((s) => s.user)
  const reasons = useReasons().reservation_cancel ?? []
  const amount = r.advance?.amount ?? '0'
  return (
    <ApprovalDialog
      title="Approve the refund"
      sub={`Refund the ${fmt.money(amount)} advance for ${r.number} (${r.name}).`}
      reasons={reasons.map((x) => x.label)}
      selfApprover={can(user, 'approvals.grant') ? (user?.short ?? null) : null}
      verify={(pin, reason) =>
        requestApproval({
          action: 'refund_advance',
          advance_id: r.advance?.id ?? '',
          reason_id: reasons.find((x) => x.label === reason)?.id ?? '',
          ...(pin === null ? {} : { pin }),
        })
      }
      onApproved={(_by, _reason, id) => void cancelBooking(qc, r, id ?? null, fmt)}
      onClose={() => showReservation({ kind: 'cancel', id: r.id })}
    />
  )
}
