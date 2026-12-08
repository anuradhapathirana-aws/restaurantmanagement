/*
 * Kitchen and bar display (spec §5; prototype kitchenView, kdsCard). The same screen is the
 * rail's Kitchen on a POS and the whole screen of a KDS device (/kds?station=kitchen|bar).
 */
import { memo, useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { EmptyState } from '@/components/pos'
import { useTerminal } from '@/stores/terminal'
import { useAdvanceTicket, useKdsBoard } from '../api'
import {
  ageClass,
  ageMinutes,
  COLUMNS,
  displaySubtitle,
  displayTitle,
  nextLabel,
  openAt,
  pickStation,
  type KdsTicket,
} from '../board'

/** Ages move on every 15 seconds (prototype data-kds tick). */
const TICK_MS = 15_000

function useNow(): number {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const id = setInterval(() => setNow(Date.now()), TICK_MS)
    return () => clearInterval(id)
  }, [])
  return now
}

const TicketCard = memo(function TicketCard({
  ticket,
  minutes,
  tone,
  onNext,
}: {
  ticket: KdsTicket
  minutes: number
  tone: string
  onNext: (t: KdsTicket) => void
}) {
  const primary = ticket.status === 'ready' || ticket.is_void
  return (
    <article className={`kt${tone ? ` ${tone}` : ''}`} data-ticket={ticket.number}>
      <header>
        <span className="kno">{ticket.number}</span>
        <span className="kage">{minutes} min</span>
      </header>
      {ticket.is_void ? <div className="voidtag">*** VOID ***</div> : null}
      <div className="ksrc">
        <strong>{ticket.label}</strong>, {ticket.type_label}
        {ticket.guests ? `, ${ticket.guests} guests` : ''}
      </div>
      <ul>
        {ticket.lines.map((l, i) => (
          <li key={i}>
            <span className="kq">{l.quantity}×</span>
            <span>
              {l.name}
              {l.options.length ? <small>{l.options.join(', ')}</small> : null}
              {l.note ? <small>“{l.note}”</small> : null}
            </span>
          </li>
        ))}
      </ul>
      <button type="button" className={`btn${primary ? ' primary' : ''}`} onClick={() => onNext(ticket)}>
        {nextLabel(ticket)}
      </button>
    </article>
  )
})

export function KitchenDisplay() {
  const [params, setParams] = useSearchParams()
  const settings = useTerminal((s) => s.settings)
  const warn = settings?.int('kitchen.ticket_warn_minutes') ?? 10
  const late = settings?.int('kitchen.ticket_late_minutes') ?? 15
  const board = useKdsBoard()
  const advance = useAdvanceTicket()
  const now = useNow()

  if (!board.data) {
    return (
      <section className="kds-view">
        {board.isError ? <EmptyState message="Can't reach the hotel server." /> : null}
      </section>
    )
  }

  const station = pickStation(board.data, params.get('station'))
  if (!station) {
    return (
      <section className="kds-view">
        <EmptyState message="No station has a display. Turn on Has a display for a station in Admin → Menu → Stations." />
      </section>
    )
  }
  const list = openAt(board.data, station.id)

  return (
    <section className="kds-view">
      <div className="toolbar">
        <div className="ttl">
          <h1>{displayTitle(station)}</h1>
          <p className="muted">{displaySubtitle(station)}</p>
        </div>
        <div className="seg" role="tablist">
          {board.data.stations.map((s) => (
            <button
              key={s.id}
              type="button"
              role="tab"
              className={s.id === station.id ? 'on' : ''}
              aria-selected={s.id === station.id}
              onClick={() => setParams({ station: s.code }, { replace: true })}
            >
              {s.name} <span className="badge">{openAt(board.data, s.id).length}</span>
            </button>
          ))}
        </div>
        <div className="printers">
          {board.data.stations.flatMap((s) =>
            s.printer ? (
              <span key={s.id} className="pchip">
                <i />
                {s.printer.name} <code>{s.printer.address}</code>
              </span>
            ) : (
              []
            ),
          )}
        </div>
      </div>
      <div className="board">
        {COLUMNS.map((col) => {
          const ts = list.filter((t) => t.status === col.status)
          return (
            <div key={col.status} className="pane col">
              <h2>
                {col.title}
                <span>{ts.length}</span>
              </h2>
              {ts.length ? (
                ts.map((t) => {
                  const minutes = ageMinutes(t.sent_at, now)
                  return (
                    <TicketCard
                      key={t.id}
                      ticket={t}
                      minutes={minutes}
                      tone={ageClass(t, minutes, warn, late)}
                      onNext={(ticket) => void advance(ticket)}
                    />
                  )
                })
              ) : (
                <div className="empty">{col.empty}</div>
              )}
            </div>
          )
        })}
      </div>
    </section>
  )
}
