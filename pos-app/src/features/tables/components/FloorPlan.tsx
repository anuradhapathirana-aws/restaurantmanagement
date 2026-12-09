/*
 * The floor plan (spec §6; prototype tablesView, tileHTML and the table action). Same DOM,
 * classes and wording as the prototype. Every tap that changes a table is a server write
 * (F6 D2), so the other terminals' floor plans follow at once.
 */
import { useEffect, useMemo, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { EmptyState } from '@/components/pos'
import { goTo } from '@/app/navigate'
import { useFormatters } from '@/features/orders/format'
import { can, useSession } from '@/stores/session'
import { toast } from '@/stores/toast'
import { mergeTables, moveOrderToTable, openTable, seatTable, useFloor } from '../api'
import {
  inUse,
  isWide,
  mergedWith,
  minutesSince,
  SHAPE_ORDER,
  SHAPES,
  STATE_LABEL,
  floorSummary,
  shapeOf,
  tileState,
  toggleMergeSelection,
} from '../floor'
import { clearPick, setMergeSelection, stopReserving, toggleMode, toggleReserveTable, usePick } from '../pick'
import { showReservation, startReservation } from '../reservations'
import type { FloorTable } from '../types'
import { MoveItemsDialog } from './MoveItemsDialog'
import { ShapeIcon } from './ShapeIcon'

/** The minute count on busy tiles moves on by itself (prototype data-since). */
function useMinuteClock(): number {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const id = setInterval(() => setNow(Date.now()), 30_000)
    return () => clearInterval(id)
  }, [])
  return now
}

function Tile({
  table,
  now,
  picking,
  selIndex,
  onTap,
}: {
  table: FloorTable
  now: number
  picking: boolean
  /** Its place in the merge or reserve selection, or -1. */
  selIndex: number
  onTap: () => void
}) {
  const fmt = useFormatters()
  const st = tileState(table)
  const o = table.order
  const sh = shapeOf(table.shape)
  const sel = picking && selIndex >= 0
  const others = mergedWith(table)
  const cls = [
    'tile',
    `st-${st}`,
    isWide(table) ? 'wide' : '',
    sel ? 'sel' : '',
    picking ? 'picking' : '',
    o && o.tables.length > 1 ? 'mergedtile' : '',
  ]
    .filter(Boolean)
    .join(' ')
  return (
    <button
      type="button"
      className={cls}
      title={`${table.code}: ${sh.label} table, ${table.seats} seats`}
      aria-pressed={picking ? sel : undefined}
      onClick={onTap}
    >
      {picking ? <span className="check">{sel ? selIndex + 1 : ''}</span> : null}
      <span className="tile-top">
        <span className="tname">
          {table.code}
          <ShapeIcon shape={table.shape} />
          <span className="sr">, {sh.label} table</span>
        </span>
        <span className="seats">{table.seats} seats</span>
      </span>
      {o ? (
        <span className="tmid">
          <span>
            {o.guests} guests, <span>{minutesSince(o.opened_at, now)} min</span>
          </span>
          <b>{fmt.money(o.total)}</b>
          {others.length ? <span>Merged with {others.join(', ')}</span> : null}
        </span>
      ) : table.reserved ? (
        <span className="tmid">
          <span>
            {table.reserved.time}, {table.reserved.name}
          </span>
          <span>
            {table.reserved.guests} guests, advance {fmt.fmt0(table.reserved.advance ?? '0')}
          </span>
        </span>
      ) : (
        <span className="tmid muted">Ready for guests</span>
      )}
      <span className="tile-foot">
        <span className="tpill">{STATE_LABEL[st]}</span>
        {isWide(table) ? (
          <span className="tshape" aria-hidden="true">
            {sh.label}
          </span>
        ) : null}
      </span>
    </button>
  )
}

export function FloorPlan() {
  const qc = useQueryClient()
  const floor = useFloor()
  const fmt = useFormatters()
  const now = useMinuteClock()
  const pick = usePick((s) => s.pick)
  const mode = usePick((s) => s.mode)
  const mergeSel = usePick((s) => s.mergeSel)
  const resSel = usePick((s) => s.resSel)
  const user = useSession((s) => s.user)
  const [moveFrom, setMoveFrom] = useState<FloorTable | null>(null)

  const sections = floor.data?.sections ?? []
  const summary = useMemo(() => floorSummary(floor.data), [floor.data])
  const picking = mode === 'merge' || mode === 'reserve'

  const tap = (table: FloorTable, section: string) => {
    const t = { ...table, section }
    if (pick) {
      if (pick.mode === 'move') {
        if (t.order || t.reserved) {
          toast('Choose a free table to move the order to.')
          return
        }
        void moveOrderToTable(qc, pick, t)
        return
      }
      if (t.order) {
        void openTable(qc, t)
        return
      }
    }
    if (mode === 'reserve') {
      toggleReserveTable(t.id)
      return
    }
    if (mode === 'merge') {
      if (!mergeSel.includes(t.code) && t.reserved && !t.order) {
        toast(`${t.code} is reserved. Seat the reservation first.`)
        return
      }
      setMergeSelection(toggleMergeSelection(mergeSel, t))
      return
    }
    if (mode === 'split') {
      if (!t.order) {
        toast('Tap a table that has an order.')
        return
      }
      setMoveFrom(t)
      return
    }
    if (t.order) {
      void openTable(qc, t)
      return
    }
    if (t.reserved) {
      showReservation({ kind: 'detail', id: t.reserved.id, fromTable: t.id })
      return
    }
    void seatTable(qc, t)
  }

  let banner = null
  if (pick) {
    banner = (
      <div className="banner">
        <span>
          {pick.mode === 'move'
            ? `Choose a free table to move order ${pick.number} to.`
            : 'Choose a table for the new dine-in order.'}
        </span>
        <button
          type="button"
          className="btn sm"
          onClick={() => {
            clearPick()
            goTo('/order')
          }}
        >
          Cancel
        </button>
      </div>
    )
  } else if (mode === 'merge') {
    banner = (
      <div className="banner">
        <span>Tap the tables to join. Their orders become one bill on the first occupied table.</span>
        <button type="button" className="btn sm" onClick={() => toggleMode('merge')}>
          Done
        </button>
      </div>
    )
  } else if (mode === 'reserve') {
    const chosen = resSel.flatMap((id) => sections.flatMap((s) => s.tables.filter((t) => t.id === id)))
    const seats = chosen.reduce((n, t) => n + t.seats, 0)
    banner = (
      <div className="banner">
        <span>
          {chosen.length ? (
            <>
              Reserving <strong>{chosen.map((t) => t.code).join(' + ')}</strong>, {seats} seats. Tap more
              tables to add them, or tap again to remove.
            </>
          ) : (
            'Reserve a table: tap one or more tables. A table can be booked for later even if it is busy now.'
          )}
        </span>
        <span style={{ display: 'flex', gap: 4 }}>
          <button type="button" className="btn sm" onClick={stopReserving}>
            Cancel
          </button>
          <button
            type="button"
            className="btn sm primary"
            disabled={!chosen.length}
            onClick={() => {
              const ids = [...resSel]
              stopReserving()
              showReservation({ kind: 'reserve', tableIds: ids })
            }}
          >
            Continue{chosen.length ? ` with ${chosen.length} table${chosen.length === 1 ? '' : 's'}` : ''}
          </button>
        </span>
      </div>
    )
  } else if (mode === 'split') {
    banner = (
      <div className="banner">
        <span>Tap an occupied table to move some items to another table, or to separate merged tables.</span>
        <button type="button" className="btn sm" onClick={() => toggleMode('split')}>
          Done
        </button>
      </div>
    )
  }

  return (
    <section className="tables-view">
      <div className="toolbar">
        <div className="ttl">
          <h1>Floor plan</h1>
          <p className="muted num">{summary}</p>
        </div>
        <div className="legends">
          <div className="legend">
            <span className="lg">
              <i className="free" />
              Free
            </span>
            <span className="lg">
              <i className="occ" />
              Occupied
            </span>
            <span className="lg">
              <i className="billed" />
              Bill printed
            </span>
            <span className="lg">
              <i className="res" />
              Reserved
            </span>
          </div>
          <div className="legend shapes" aria-label="Table styles">
            {SHAPE_ORDER.map((k) => (
              <span key={k} className="lg">
                <ShapeIcon shape={k} />
                {SHAPES[k].legend}
              </span>
            ))}
          </div>
        </div>
        <div className="modes">
          {can(user, 'reservations.book') ? (
            <button type="button" className="btn sm primary" onClick={startReservation}>
              Reserve a table
            </button>
          ) : null}
          <button
            type="button"
            className={`btn sm${mode === 'merge' ? ' on' : ''}`}
            onClick={() => toggleMode('merge')}
          >
            Merge tables
          </button>
          <button
            type="button"
            className={`btn sm${mode === 'split' ? ' on' : ''}`}
            onClick={() => toggleMode('split')}
          >
            Move items
          </button>
        </div>
      </div>
      {banner}
      {floor.isError && !floor.data ? <EmptyState message="Can't reach the hotel server." /> : null}
      <div className="floor">
        {sections.map((s) => (
          <div key={s.id} className="pane section">
            <h2>
              {s.name} <small>{inUse(s.tables)}</small>
            </h2>
            <div className="tgrid">
              {s.tables.map((t) => (
                <Tile
                  key={t.id}
                  table={t}
                  now={now}
                  picking={picking}
                  selIndex={mode === 'reserve' ? resSel.indexOf(t.id) : mergeSel.indexOf(t.code)}
                  onTap={() => tap(t, s.name)}
                />
              ))}
            </div>
          </div>
        ))}
      </div>
      {mode === 'merge' && mergeSel.length ? (
        <div className="mergebar">
          <span>
            <strong>Selected:</strong> {mergeSel.join(', ')}
          </span>
          <span style={{ display: 'flex', gap: 4 }}>
            <button type="button" className="btn" onClick={() => setMergeSelection([])}>
              Clear
            </button>
            <button
              type="button"
              className="btn primary"
              disabled={mergeSel.length < 2}
              onClick={() => void mergeTables(qc, fmt.money)}
            >
              Merge {mergeSel.length} tables
            </button>
          </span>
        </div>
      ) : null}
      {moveFrom ? (
        <MoveItemsDialog table={moveFrom} floor={floor.data} onClose={() => setMoveFrom(null)} />
      ) : null}
    </section>
  )
}
