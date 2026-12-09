/*
 * Open orders (spec §2.6; prototype openOrdersHTML; F8 D2): the booked reservations from the
 * server, then the orders this terminal knows (its own kept orders and the floor's open orders).
 * F13 adds held orders from every terminal and "n not sent".
 */
import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Dialog } from '@/components/pos'
import { formatClock } from '@/app/clockFormat'
import { goTo } from '@/app/navigate'
import { can, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { useFormatters } from '@/features/orders/format'
import { openTable } from '../api'
import { dayLabel, isoDay } from '../reserve'
import { closeReservation, showReservation, startReservation } from '../reservations'
import { useOpenOrders } from '../openOrders'

export function OpenOrdersDialog() {
  const qc = useQueryClient()
  const fmt = useFormatters()
  const user = useSession((s) => s.user)
  const timeFormat = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')
  const { orders, reservations, tablesOn } = useOpenOrders()
  const [today] = useState(() => isoDay(new Date()))
  return (
    <Dialog
      title="Open orders"
      sub={`${orders.length} orders not yet paid, ${reservations.length} table reservation${reservations.length === 1 ? '' : 's'}`}
      onClose={closeReservation}
      footer={
        <>
          <button type="button" className="btn" onClick={closeReservation}>
            Close
          </button>
          {tablesOn && can(user, 'reservations.book') ? (
            <button type="button" className="btn primary" onClick={startReservation}>
              Reserve a table
            </button>
          ) : null}
        </>
      }
    >
      {reservations.length ? (
        <>
          <div className="lbl">Reservations</div>
          <div className="pick-list">
            {reservations.map((r) => (
              <button
                key={r.id}
                type="button"
                className="pick"
                onClick={() => showReservation({ kind: 'detail', id: r.id })}
              >
                <span>
                  <strong>
                    {r.date === today ? 'Today' : dayLabel(r.date)} {r.time}, {r.name}
                  </strong>
                  , {r.guests} guests
                  <small>
                    {r.tables.length ? `Table ${r.tables.map((t) => t.code).join(' + ')}` : 'No table yet'},{' '}
                    {r.number}, advance {fmt.money(r.advance?.amount ?? '0')} by{' '}
                    {(r.advance?.method_name ?? '').toLowerCase()}
                  </small>
                </span>
                <span className="chip disc">Reserved</span>
              </button>
            ))}
          </div>
        </>
      ) : null}
      <div className="lbl">Orders</div>
      <div className="pick-list">
        {orders.map((o) => (
          <button
            key={o.id}
            type="button"
            className={`pick${o.active ? ' on' : ''}`}
            onClick={() => {
              closeReservation()
              if (o.local) {
                o.local()
                goTo('/order')
              } else if (o.table) {
                void openTable(qc, o.table)
              }
            }}
          >
            <span>
              <strong>{o.label}</strong>, {o.typeLabel}
              <small>
                Order {o.number}
                {o.openedAt ? `, opened ${formatClock(new Date(o.openedAt), timeFormat)}` : ''}
                {o.billed ? ', bill printed' : ''}
              </small>
            </span>
            <span className="num">{fmt.money(o.total)}</span>
          </button>
        ))}
      </div>
    </Dialog>
  )
}
