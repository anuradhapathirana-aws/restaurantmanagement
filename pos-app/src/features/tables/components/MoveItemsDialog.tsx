/*
 * Move items from a table (spec §6, table split; prototype moveItemsHTML, smove, split-do,
 * unmerge). The lines are the server's (F6 D3): sent items stay sent and nothing is printed
 * again. A merged table also offers Separate tables.
 */
import { useEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Dialog } from '@/components/pos'
import { loadOrderForMove, moveItems, separateTables } from '../api'
import { moveDestinations, tableCodes } from '../floor'
import type { Floor, FloorTable, OrderDetail } from '../types'

export function MoveItemsDialog({
  table,
  floor,
  onClose,
}: {
  table: FloorTable
  floor: Floor | undefined
  onClose: () => void
}) {
  const qc = useQueryClient()
  const [order, setOrder] = useState<OrderDetail | null>(null)
  const [moves, setMoves] = useState<Record<string, number>>({})
  const [dest, setDest] = useState('')

  // Loaded once per order; the floor refreshing behind the dialog doesn't load it again.
  const first = useRef({ table, onClose })
  const orderId = table.order?.id
  useEffect(() => {
    let live = true
    void loadOrderForMove(first.current.table).then((o) => {
      if (!live) return
      if (o) setOrder(o)
      else first.current.onClose()
    })
    return () => {
      live = false
    }
  }, [orderId])

  if (!order) return null

  const from = table.order?.tables ?? [table.code]
  const dests = moveDestinations(floor, from)
  const destCode = dests.find((d) => d.id === dest)?.code ?? ''
  const moving = Object.values(moves).reduce((a, b) => a + b, 0)

  const step = (lineId: string, qty: number, d: number) =>
    setMoves((m) => ({ ...m, [lineId]: Math.min(qty, Math.max(0, (m[lineId] ?? 0) + d)) }))

  const doMove = async () => {
    const list = Object.entries(moves)
      .filter(([, q]) => q > 0)
      .map(([line_id, quantity]) => ({ line_id, quantity }))
    if (await moveItems(qc, order.id, dest, list)) onClose()
  }

  return (
    <Dialog
      title={`Move items from table ${tableCodes(from.map((code) => ({ code })))}`}
      sub="Choose how many of each item to move. Sent items stay sent and nothing is printed again."
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn primary"
            disabled={!moving || !dest}
            onClick={() => void doMove()}
          >
            Move {moving} item{moving === 1 ? '' : 's'}
            {destCode ? ` to ${destCode}` : ''}
          </button>
        </>
      }
    >
      <div>
        {order.lines.map((l) => (
          <div key={l.id} className="split-row">
            <span>
              <strong>{l.name}</strong> <span className="muted">× {l.quantity}</span>
              {l.modifiers.length ? (
                <>
                  <br />
                  <small className="muted">{l.modifiers.map((m) => m.name).join(', ')}</small>
                </>
              ) : null}
            </span>
            <span className="stepper">
              <button type="button" aria-label="Move one less" onClick={() => step(l.id, l.quantity, -1)}>
                −
              </button>
              <span>{moves[l.id] ?? 0}</span>
              <button type="button" aria-label="Move one more" onClick={() => step(l.id, l.quantity, 1)}>
                +
              </button>
            </span>
          </div>
        ))}
      </div>
      <label className="field">
        Move to table
        <select id="split-dest" value={dest} onChange={(e) => setDest(e.target.value)}>
          <option value="">Choose a table</option>
          {dests.map((d) => (
            <option key={d.id} value={d.id}>
              {d.text}
            </option>
          ))}
        </select>
      </label>
      {from.length > 1 ? (
        <div className="change">
          <span>These tables are merged. Separate them and keep all items on {from[0]}?</span>
          <button
            type="button"
            className="btn sm"
            onClick={() => void separateTables(qc, order.id).then((ok) => ok && onClose())}
          >
            Separate tables
          </button>
        </div>
      ) : null}
    </Dialog>
  )
}
