/*
 * The context bar under the order-type tabs (spec §3, §3.1; prototype ctxHTML and
 * guestExtraHTML). Same DOM, classes and wording as the prototype. Every field writes to
 * the cart on this terminal at once; only the saved-guest hint asks the server.
 */
import type { OrderTypeCode } from '@/lib/settings'
import type { GuestKind, MenuIndex } from '@/features/menu/selectors'
import type { BuffetSession } from '@/features/menu/types'
import {
  applySavedGuest,
  changeBuffetCount,
  changeGuests,
  chooseBuffetSession,
  chooseRoom,
  setGuestField,
  toggleSaveGuest,
} from '@/stores/cart'
import { useSavedGuestLookup } from '../api'
import type { DraftOrder, GuestDetails } from '../cartRules'
import { useTerminal } from '@/stores/terminal'
import { canSaveGuest, DEFAULT_COUNTRY_CODE, PERSONAL_TYPES } from '../guest'
import { emptyBuffet, priceNote, sessionHours } from '../buffet'
import { formatClock } from '@/app/clockFormat'
import { contextNote, tableCodes } from '@/features/tables/floor'
import { pickMoveTable, pickNewTable } from '@/features/tables/pick'
import { ShapeIcon } from '@/features/tables/components/ShapeIcon'
import { goTo } from '@/app/navigate'

/** A checked-in room for Room service (F12 fills the list). */
export interface InHouseRoom {
  id: string
  roomNo: string
  guest: string
}

interface ContextBarProps {
  type: OrderTypeCode
  order: DraftOrder | null
  tablesOn: boolean
  /** The hotel server answered the last call: the saved-guest hint needs it. */
  online: boolean
  rooms: InHouseRoom[]
  /** Buffet: the menu, the order's session (or the one running now) and the money format. */
  buffet: { index: MenuIndex; session: BuffetSession | null; money: (v: string) => string } | null
}

type FieldKey = Exclude<keyof GuestDetails, 'save' | 'room'>

function Field({
  order,
  k,
  label,
  placeholder,
  type = 'text',
  wide = false,
}: {
  order: DraftOrder
  k: FieldKey
  label: string
  placeholder: string
  type?: 'text' | 'tel'
  wide?: boolean
}) {
  return (
    <label className={`fi${wide ? ' wide' : ''}`}>
      <span>{label}</span>
      <input
        type={type}
        value={order.customer[k]}
        placeholder={placeholder}
        id={`c-${k}`}
        aria-label={label}
        autoComplete="off"
        onChange={(e) => setGuestField(k, e.target.value)}
      />
    </label>
  )
}

function GuestsStepper({ guests }: { guests: number }) {
  return (
    <div className="stepper" aria-label="Guests">
      <span className="lbl">Guests</span>
      <button type="button" aria-label="Fewer guests" onClick={() => changeGuests(-1)}>
        −
      </button>
      <span>{guests}</span>
      <button type="button" aria-label="More guests" onClick={() => changeGuests(1)}>
        +
      </button>
    </div>
  )
}

function BuffetStepper({
  kind,
  label,
  n,
  onChange,
}: {
  kind: GuestKind
  label: string
  n: number
  onChange: (kind: GuestKind, d: number) => void
}) {
  return (
    <div className="stepper" aria-label={label}>
      <span className="lbl">{label}</span>
      <button type="button" aria-label={`One less ${label.toLowerCase()}`} onClick={() => onChange(kind, -1)}>
        −
      </button>
      <span>{n}</span>
      <button type="button" aria-label={`One more ${label.toLowerCase()}`} onClick={() => onChange(kind, 1)}>
        +
      </button>
    </div>
  )
}

/** The buffet bar (spec §4; prototype ctxHTML buffet): session chips, Adults, Children, prices. */
function BuffetBar({
  order,
  index,
  session,
  money,
}: {
  order: DraftOrder
  index: MenuIndex
  session: BuffetSession
  money: (v: string) => string
}) {
  const b = order.buffet ?? emptyBuffet()
  const count = (kind: GuestKind, d: number) => changeBuffetCount(index, session, kind, d)
  return (
    <div className="ctx">
      <div className="chips" role="group" aria-label="Buffet session">
        {index.buffetSessions.map((s) => (
          <button
            key={s.id}
            type="button"
            className={`optchip${s.id === session.id ? ' on' : ''}`}
            title={sessionHours(s)}
            onClick={() => chooseBuffetSession(index, s)}
          >
            {s.name}
          </button>
        ))}
      </div>
      <BuffetStepper kind="adult" label="Adults" n={b.adults} onChange={count} />
      <BuffetStepper kind="child" label="Children" n={b.children} onChange={count} />
      <span className="ctx-note">{priceNote(index, session, money)}</span>
    </div>
  )
}

/** Save to guest list and the saved-guest hint (spec §3.1). */
function GuestExtra({ order, online }: { order: DraftOrder; online: boolean }) {
  const c = order.customer
  const countryCode =
    useTerminal((s) => s.settings?.int('privacy.phone_country_code')) ?? DEFAULT_COUNTRY_CODE
  const can = canSaveGuest(c, countryCode)
  const on = c.save && can
  const saved = useSavedGuestLookup(c.phone, countryCode, online)
  const showHint = saved && !(c.name === saved.name && c.address === (saved.address ?? ''))
  return (
    <span className="guest-extra" id="guest-extra">
      <button
        type="button"
        className={`optchip${on ? ' on' : ''}`}
        aria-pressed={on}
        disabled={!can}
        title={
          can
            ? 'Only when the guest agrees. Their name and phone are kept for next time.'
            : 'Enter a name and phone first.'
        }
        onClick={toggleSaveGuest}
      >
        Save to guest list
      </button>
      {showHint ? (
        <span className="guest-hint">
          <span className="ctx-note">Saved guest: {saved.name}.</span>
          <button type="button" className="btn sm" onClick={() => applySavedGuest(saved)}>
            Use these details
          </button>
        </span>
      ) : null}
    </span>
  )
}

/** Dine-in at a table (prototype ctxHTML dine): the table, its style and seats, Guests, Move table. */
function TableBar({ order, tables }: { order: DraftOrder; tables: NonNullable<DraftOrder['tables']> }) {
  const timeFormat = useTerminal((s) => s.settings?.string('locale.time_format')) ?? '24h'
  const first = tables[0]
  if (!first) return null
  return (
    <div className="ctx">
      <div className="ctx-main">
        <span className="lbl">Table</span>
        <strong>{tableCodes(tables)}</strong>
        <ShapeIcon shape={first.shape} />
        <span className="ctx-note">
          {contextNote(tables, formatClock(new Date(order.openedAt), timeFormat))}
        </span>
      </div>
      <GuestsStepper guests={order.guests} />
      <button
        type="button"
        className="btn sm"
        onClick={() => {
          pickMoveTable(order.id, order.no ?? '')
          goTo('/tables')
        }}
      >
        Move table
      </button>
    </div>
  )
}

export function ContextBar({ type, order, tablesOn, online, rooms, buffet }: ContextBarProps) {
  if (type === 'dine_in' && tablesOn) {
    if (!order?.tables?.length) {
      return (
        <div className="ctx">
          <div className="ctx-main">
            <strong>No table yet</strong>
            <span className="ctx-note">Dine-in orders start from a table.</span>
          </div>
          <button
            type="button"
            className="btn sm primary"
            onClick={() => {
              pickNewTable()
              goTo('/tables')
            }}
          >
            Select table
          </button>
        </div>
      )
    }
    return <TableBar order={order} tables={order.tables} />
  }
  if (!order) return null
  if (type === 'buffet') {
    // No buffet sessions set up in Admin: no bar (cover dishes are then ordinary lines).
    if (!buffet?.session) return null
    return <BuffetBar order={order} index={buffet.index} session={buffet.session} money={buffet.money} />
  }

  if (type === 'dine_in') {
    // Without the Tables module, Dine-in is a quick order with an optional table no. or name.
    return (
      <div className="ctx">
        <div className="fields">
          <label className="fi">
            <span>Table no. or name</span>
            <input
              type="text"
              value={order.customer.name}
              placeholder="e.g. 5 or Kasun"
              id="c-name"
              aria-label="Table number or name"
              autoComplete="off"
              onChange={(e) => setGuestField('name', e.target.value)}
            />
          </label>
        </div>
        <GuestsStepper guests={order.guests} />
      </div>
    )
  }

  if (type === 'room_service') {
    return (
      <div className="ctx">
        <div className="ctx-main">
          <span className="lbl">Deliver to</span>
          <div className="chips">
            {rooms.map((b) => (
              <button
                key={b.id}
                type="button"
                className={`optchip${order.customer.room === b.id ? ' on' : ''}`}
                onClick={() => chooseRoom(b.id)}
              >
                Room {b.roomNo}, {b.guest}
              </button>
            ))}
          </div>
          <span className="ctx-note">Checked-in rooms only. The bill can go on the room account.</span>
        </div>
      </div>
    )
  }

  if (type === 'pickme' || type === 'ubereats') {
    const app = type === 'pickme' ? 'PickMe' : 'Uber Eats'
    return (
      <div className="ctx">
        <div className="fields">
          <Field
            order={order}
            k="ref"
            label={`${app} order no.`}
            placeholder={type === 'pickme' ? 'PM-00000' : 'UE-XXXX'}
          />
          <Field order={order} k="name" label="Rider note" placeholder="Rider pickup" />
        </div>
        <span
          className="ctx-note"
          title={`Orders from ${app} can also arrive automatically once the integration is on.`}
        >
          Imports automatically when the integration is on
        </span>
      </div>
    )
  }

  if (!PERSONAL_TYPES.has(type)) return null
  return (
    <div className="ctx">
      <div className="fields">
        <Field
          order={order}
          k="name"
          label="Name"
          placeholder={type === 'delivery' ? 'e.g. Dilani' : 'e.g. Kasun'}
        />
        <Field order={order} k="phone" label="Phone" placeholder="07X XXX XXXX" type="tel" />
        {type === 'pickup' ? (
          <Field order={order} k="time" label="Pickup at" placeholder="e.g. 20:15" type="tel" />
        ) : null}
        {type === 'delivery' ? (
          <Field
            order={order}
            k="address"
            label="Address"
            placeholder="No. 12, Galle Road, Colombo 03"
            wide
          />
        ) : null}
      </div>
      <GuestExtra order={order} online={online} />
    </div>
  )
}
