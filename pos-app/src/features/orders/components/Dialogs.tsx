/*
 * The order screen's dialogs (spec §2.3, §2.5, §2.7; prototype codeHTML, modsHTML and the
 * note-open dialog). Same text, classes and buttons as the prototype.
 */
import { useState } from 'react'
import { Dialog, Keypad } from '@/components/pos'
import { add, multiply } from '@/lib/money'
import type { OrderTypeCode } from '@/lib/settings'
import { itemGroups, priceFor, stationOf, type MenuIndex } from '@/features/menu/selectors'
import type { ModifierGroup } from '@/features/menu/types'
import { chosenOptions, type CodeState, type OptionsState } from '../dishes'
import type { Formatters } from '../format'

/* ---------- Add by code ---------- */

export function AddByCodeDialog({
  state,
  index,
  orderType,
  fmt,
  onKey,
  onQty,
  onAdd,
  onClose,
}: {
  state: CodeState
  index: MenuIndex
  orderType: OrderTypeCode
  fmt: Formatters
  onKey: (key: string) => void
  onQty: (delta: number) => void
  onAdd: (next: boolean) => void
  onClose: () => void
}) {
  const it = index.byCode.get(state.buf)
  return (
    <Dialog
      title="Add by item code"
      sub="Key the 3-digit code printed on the menu, e.g. 101 or 701."
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Done
          </button>
          <span className="spacer" />
          <button type="button" className="btn" disabled={!it} onClick={() => onAdd(true)}>
            Add &amp; next
          </button>
          <button type="button" className="btn primary" disabled={!it} onClick={() => onAdd(false)}>
            Add{it ? ` ${state.qty} × ${it.name}` : ''}
          </button>
        </>
      }
    >
      <div className="np-display">
        {state.buf || '–'}
        <small>code</small>
      </div>
      <div className={`code-preview${it ? ' hit' : ''}`} aria-live="polite">
        {it ? (
          <>
            <strong>{it.name}</strong>
            <span className="num">
              {fmt.money(priceFor(it, orderType))}
              {it.modifier_group_ids.length ? ', has options' : ''}
            </span>
          </>
        ) : (
          <span className="muted">
            {state.buf.length >= 3 ? `No dish has the code ${state.buf}.` : 'Keep typing the code.'}
          </span>
        )}
      </div>
      <Keypad onKey={onKey} />
      <div className="split-row" style={{ border: 0 }}>
        <strong>Quantity</strong>
        <span className="stepper">
          <button type="button" aria-label="One less" onClick={() => onQty(-1)}>
            −
          </button>
          <span>{state.qty}</span>
          <button type="button" aria-label="One more" onClick={() => onQty(1)}>
            +
          </button>
        </span>
      </div>
      {state.added ? <p className="hint left">Added: {state.added}</p> : null}
    </Dialog>
  )
}

/* ---------- Options ---------- */

const deltaLabel = (delta: string, fmt: Formatters): string => {
  const n = Number(delta)
  if (n === 0) return ''
  return `${n > 0 ? '+' : '−'}${fmt.fmt0(delta.replace(/^-/, ''))}`
}

export function OptionsDialog({
  state,
  index,
  orderType,
  fmt,
  onChange,
  onAdd,
  onClose,
}: {
  state: OptionsState
  index: MenuIndex
  orderType: OrderTypeCode
  fmt: Formatters
  onChange: (next: OptionsState) => void
  onAdd: () => void
  onClose: () => void
}) {
  const { item } = state
  const groups = itemGroups(index, item)
  const price = priceFor(item, orderType)
  const unit = add(price, ...chosenOptions(groups, state.sel).map((o) => o.delta))
  const station = stationOf(index, item)?.name.toLowerCase() ?? 'kitchen'

  const pick = (g: ModifierGroup, optionId: string) => {
    const cur = state.sel[g.id] ?? []
    const next =
      g.selection === 'single'
        ? [optionId]
        : cur.includes(optionId)
          ? cur.filter((x) => x !== optionId)
          : [...cur, optionId]
    onChange({ ...state, sel: { ...state.sel, [g.id]: next } })
  }

  return (
    <Dialog
      title={item.name}
      sub={`${fmt.money(price)}, goes to the ${station}`}
      onClose={onClose}
      footer={
        <>
          <div className="stepper">
            <button
              type="button"
              aria-label="One less"
              onClick={() => onChange({ ...state, qty: Math.max(1, state.qty - 1) })}
            >
              −
            </button>
            <span>{state.qty}</span>
            <button
              type="button"
              aria-label="One more"
              onClick={() => onChange({ ...state, qty: Math.min(99, state.qty + 1) })}
            >
              +
            </button>
          </div>
          <span className="spacer" />
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn primary" onClick={onAdd}>
            Add to order, {fmt.money(multiply(unit, state.qty))}
          </button>
        </>
      }
    >
      {groups.map((g) => (
        <fieldset key={g.id}>
          <legend>
            {g.name}
            {g.selection === 'multi' ? (
              <>
                {' '}
                <small>(choose any)</small>
              </>
            ) : null}
          </legend>
          <div className="chips">
            {g.options.map((o) => {
              const on = state.sel[g.id]?.includes(o.id) ?? false
              const d = deltaLabel(o.price_delta, fmt)
              return (
                <button
                  key={o.id}
                  type="button"
                  className={`optchip${on ? ' on' : ''}`}
                  aria-pressed={on}
                  onClick={() => pick(g, o.id)}
                >
                  {o.name}
                  {d ? (
                    <>
                      {' '}
                      <small>{d}</small>
                    </>
                  ) : null}
                </button>
              )
            })}
          </div>
        </fieldset>
      ))}
      <label className="field">
        Note for the {station}
        <textarea
          id="mod-note"
          rows={2}
          placeholder="e.g. no onion, extra gravy"
          aria-label={`Note for the ${station}`}
          maxLength={200}
          value={state.note}
          onChange={(e) => onChange({ ...state, note: e.target.value })}
        />
      </label>
    </Dialog>
  )
}

/* ---------- Order note ---------- */

export function OrderNoteDialog({
  note,
  onSave,
  onClose,
}: {
  note: string
  onSave: (text: string) => void
  onClose: () => void
}) {
  const [text, setText] = useState(note)
  return (
    <Dialog
      title="Order note"
      sub="Printed on every kitchen and bar ticket for this order."
      onClose={onClose}
      footer={
        <>
          {note ? (
            <>
              <button type="button" className="btn" onClick={() => onSave('')}>
                Clear note
              </button>
              <span className="spacer" />
            </>
          ) : null}
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn primary" onClick={() => onSave(text)}>
            Save note
          </button>
        </>
      }
    >
      <label className="field">
        Note for the kitchen and bar
        <textarea
          id="note-text"
          rows={3}
          placeholder="e.g. serve drinks first, birthday cake at 9"
          aria-label="Order note"
          maxLength={500}
          data-autofocus=""
          value={text}
          onChange={(e) => setText(e.target.value)}
        />
      </label>
    </Dialog>
  )
}
