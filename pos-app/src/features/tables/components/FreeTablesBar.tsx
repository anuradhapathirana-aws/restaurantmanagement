/*
 * Free-tables bar (spec §7; prototype tableBarHTML, tsec, quick-table). Dine-in only, at the
 * bottom of the menu column: section tabs with their free counts, then the free tables of the
 * chosen section. A tap seats a new dine-in order there at once (the floor plan's seat).
 */
import { useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { create } from 'zustand'
import { orderLabel } from '@/features/orders/guest'
import { activeOrder } from '@/stores/cart'
import { toast } from '@/stores/toast'
import { seatTable, useFloor } from '../api'
import { barSection, freeTables, shapeOf } from '../floor'
import type { FloorTable } from '../types'
import { ShapeIcon } from './ShapeIcon'

/* The chosen tab (prototype S.tsec): kept in memory while the app runs, never saved (F7 D3). */
const useBarSection = create<{ id: string | null }>(() => ({ id: null }))

export function FreeTablesBar({ typeLabel }: { typeLabel: string }) {
  const qc = useQueryClient()
  const { data: floor } = useFloor()
  const chosen = useBarSection((s) => s.id)
  const section = barSection(floor, chosen)

  // The first tab shown stays chosen, as in the prototype, even once its tables fill up.
  useEffect(() => {
    if (section && section.id !== chosen) useBarSection.setState({ id: section.id })
  }, [section, chosen])

  // No sections set up, or no floor from the server yet (F7 D1).
  if (!floor || !section) return null

  const sections = floor.sections
  const list = freeTables(section)

  const seat = async (t: FloorTable) => {
    const prev = activeOrder()
    const seated = await seatTable(qc, { ...t, section: section.name })
    if (seated && prev?.type === 'dine_in' && prev.lines.length)
      toast(`${orderLabel(prev, { typeLabel, tablesOn: true })} stays open under Open orders.`)
  }

  return (
    <div className="tbar" role="group" aria-label="Free tables">
      <span className="lbl">Free tables</span>
      <div className="seg" role="tablist">
        {sections.map((s) => (
          <button
            key={s.id}
            type="button"
            className={s.id === section.id ? 'on' : ''}
            role="tab"
            aria-selected={s.id === section.id}
            onClick={() => useBarSection.setState({ id: s.id })}
          >
            {s.name} <small>{freeTables(s).length}</small>
          </button>
        ))}
      </div>
      <div className="tbar-list">
        {list.length ? (
          list.map((t) => {
            const style = `${shapeOf(t.shape).label} table, ${t.seats} seats`
            return (
              <button
                key={t.id}
                type="button"
                className="tbtn"
                title={style}
                aria-label={`Open table ${t.code}, ${style}`}
                onClick={() => void seat(t)}
              >
                <span className="tbtn-top">
                  {t.code}
                  <ShapeIcon shape={t.shape} />
                </span>
                <small>{t.seats} seats</small>
              </button>
            )
          })
        ) : (
          <span className="tbar-empty">No free tables in {section.name}.</span>
        )}
      </div>
    </div>
  )
}
