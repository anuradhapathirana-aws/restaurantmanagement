/*
 * The cart (spec §2.6; prototype stepsHTML, cartHTML, updateMore). Same DOM, classes and
 * wording as the prototype. Send works from F5, ✎ and the void of a sent line from F9, Print
 * bill, Pay and the split bill's parts from F10; Open orders from F8 (D2: F13 adds held orders
 * from every terminal).
 */
import { Fragment, useEffect, useLayoutEffect, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Icon } from '@/components/pos'
import { goTo } from '@/app/navigate'
import { clearTableOrder } from '@/features/tables/api'
import { pickNewTable } from '@/features/tables/pick'
import { openOpenOrders } from '@/features/tables/reservations'
import { compare } from '@/lib/money'
import { formatClock } from '@/app/clockFormat'
import { nextPart, type SplitPart } from '@/features/billing/split'
import { useTerminal } from '@/stores/terminal'
import { changeQty, clearOrder, removeLine, useCart } from '@/stores/cart'
import {
  helperLine,
  isSent,
  balanceDue,
  lineAmount,
  unsentCount,
  type DraftOrder,
  type Totals,
} from '../cartRules'
import { rateLabel, type Formatters } from '../format'

function StepGuide({ order, tableStep }: { order: DraftOrder | null; tableStep: boolean }) {
  const names = ['Type', tableStep ? 'Table' : 'Customer', 'Items', 'Send', 'Pay']
  const cur = !order ? (tableStep ? 1 : 2) : !order.lines.length ? 2 : unsentCount(order) ? 3 : 4
  return (
    <ol className="steps" aria-label="Order steps">
      {names.map((n, i) => {
        const st = i < cur ? 'done' : i === cur ? 'now' : ''
        return (
          <li key={n} className={st} aria-current={st === 'now' ? 'step' : undefined}>
            <b>{st === 'done' ? '✓' : i + 1}</b>
            {n}
          </li>
        )
      })}
    </ol>
  )
}

/** Open orders (F8 D2): this terminal's orders and the booked reservations. */
function OpenOrdersButton({ count }: { count: number }) {
  return (
    <button type="button" className="btn sm" onClick={openOpenOrders}>
      Open orders ({count})
    </button>
  )
}

export interface CartView {
  /** Large title: "Takeaway", "Takeaway Kasun", "Table T2". */
  title: string
  typeLabel: string
  serviceLabel: string
  hasService: boolean
  taxLabel: string
  totals: Totals
}

export function CartPanel({
  order,
  view,
  tableStep,
  dineNoTable,
  openCount,
  canPay,
  canSend,
  sending,
  fmt,
  onNote,
  onSend,
  onBill,
  onPay,
  onPayPart,
  onUndoSplit,
  onEditLine,
  onVoidLine,
}: {
  order: DraftOrder | null
  view: CartView | null
  tableStep: boolean
  dineNoTable: boolean
  openCount: number
  canPay: boolean
  canSend: boolean
  /** Its Send is on its way: the button waits. */
  sending: boolean
  fmt: Formatters
  onNote: () => void
  onSend: () => void
  /** Print bill (F10). */
  onBill: () => void
  /** Pay LKR x, or Pay Guest n on a split bill (F10). */
  onPay: () => void
  /** Pay on one part of a split bill. */
  onPayPart: (part: SplitPart) => void
  onUndoSplit: () => void
  /** ✎ on a line (F9). */
  onEditLine: (lineId: string) => void
  /** × on a sent line: a void, with a manager's approval (F9). */
  onVoidLine: (lineId: string) => void
}) {
  const qc = useQueryClient()
  const timeFormat = useTerminal((s) => s.settings?.string('locale.time_format') ?? '24h')
  if (!order || !view) {
    return (
      <aside className="pane cart" id="cart" aria-label="Current order">
        <StepGuide order={null} tableStep={tableStep} />
        <div className="cart-head">
          <div>
            <div className="lbl">No order open</div>
            <h2>Start an order</h2>
          </div>
          <OpenOrdersButton count={openCount} />
        </div>
        <div className="cart-empty">
          <p>
            {dineNoTable
              ? 'Pick a table to start a dine-in order, or open one that is already running.'
              : 'Tap a dish, or use 123 to add one by its code.'}
          </p>
          {dineNoTable ? (
            <button
              type="button"
              className="btn primary"
              onClick={() => {
                pickNewTable()
                goTo('/tables')
              }}
            >
              Select table
            </button>
          ) : null}
        </div>
      </aside>
    )
  }

  const t = view.totals
  const un = unsentCount(order)
  const sentAny = order.lines.some((l) => l.ticket !== null)
  const dine = order.type === 'dine_in'
  /* A table's order (F6): Clear frees the table once nothing on it was sent (prototype clear). */
  const atTable = dine && !!order.tables?.length
  const split = order.split ?? null
  const next = nextPart(split)
  const discLabel = order.discount
    ? `Discount (${order.discount.type === 'percent' ? `${rateLabel(order.discount.value)}%` : fmt.money(order.discount.value)})`
    : 'Discount'

  return (
    <aside className="pane cart" id="cart" aria-label="Current order">
      <StepGuide order={order} tableStep={tableStep} />
      <div className="cart-head">
        <div>
          <div className="lbl">
            {view.typeLabel}, {order.no ? `order ${order.no}` : 'new order'}
          </div>
          <h2 id="cart-title">{view.title}</h2>
        </div>
        <div className="head-btns">
          <button
            type="button"
            className={`ib${order.note ? ' has-note' : ''}`}
            title={order.note ? 'Edit the order note' : 'Add an order note for the kitchen and bar'}
            aria-label="Order note"
            onClick={onNote}
          >
            <Icon name="note" />
          </button>
          <OpenOrdersButton count={openCount} />
        </div>
      </div>
      {order.billedAt ? (
        <div className="status-note">
          Bill printed at {formatClock(new Date(order.billedAt), timeFormat)}. Waiting for payment.
        </div>
      ) : null}
      <CartLines order={order} fmt={fmt} onNote={onNote} onEditLine={onEditLine} onVoidLine={onVoidLine} />
      <div className="totals">
        <div className="tsub">
          <span>Subtotal</span>
          <b>{fmt.num2(t.subtotal)}</b>
          <span>{view.serviceLabel}</span>
          <b>{view.hasService ? fmt.num2(t.service) : '–'}</b>
          <span>{discLabel}</span>
          <b>{compare(t.discount, 0) > 0 ? `−${fmt.num2(t.discount)}` : '–'}</b>
          <span>{view.taxLabel}</span>
          <b>{fmt.num2(t.tax)}</b>
        </div>
        {order.advance ? (
          <>
            <div className="tsub" style={{ marginTop: 3 }}>
              <span>Total</span>
              <b>{fmt.num2(t.total)}</b>
              <span>Advance {order.advance.number}</span>
              <b>−{fmt.num2(order.advance.amount)}</b>
            </div>
            <div className="ttotal">
              <span>Balance due</span>
              <span>{fmt.money2(balanceDue(t, order.advance))}</span>
            </div>
          </>
        ) : (
          <div className="ttotal">
            <span>Total</span>
            <span>{fmt.money2(t.total)}</span>
          </div>
        )}
        {!sentAny && order.lines.length ? (
          <div style={{ textAlign: 'right' }}>
            <button
              type="button"
              className="linkish"
              onClick={atTable ? () => clearTableOrder(qc) : clearOrder}
            >
              Clear order
            </button>
          </div>
        ) : atTable && !order.lines.length ? (
          <div style={{ textAlign: 'right' }}>
            <button type="button" className="linkish" onClick={() => clearTableOrder(qc)}>
              Release table
            </button>
          </div>
        ) : null}
      </div>
      {split ? (
        <div className="parts">
          {split.parts.map((p) => (
            <div key={p.part} className="part">
              <span>{p.label}</span>
              <span className="num">{fmt.money2(p.amount)}</span>
              {p.paid ? (
                <span className="chip paid">Paid</span>
              ) : (
                <button
                  type="button"
                  className="btn sm"
                  disabled={!canPay || !!un}
                  onClick={() => onPayPart(p)}
                >
                  Pay
                </button>
              )}
            </div>
          ))}
          {split.parts.some((p) => p.paid) ? null : (
            <div style={{ textAlign: 'right' }}>
              <button type="button" className="linkish" onClick={onUndoSplit}>
                Undo split
              </button>
            </div>
          )}
        </div>
      ) : null}
      <div className="cart-actions">
        <button
          type="button"
          className="btn primary send"
          disabled={!un || !canSend || sending}
          aria-busy={sending || undefined}
          onClick={onSend}
        >
          Send to kitchen &amp; bar {un ? <span className="count">{un}</span> : null}
        </button>
        {dine ? (
          <button type="button" className="btn" disabled={!order.lines.length || !canSend} onClick={onBill}>
            Print bill
          </button>
        ) : null}
        <button
          type="button"
          className={`btn go pay${dine ? '' : ' full'}`}
          disabled={!order.lines.length || !canPay}
          onClick={onPay}
        >
          {next ? `Pay ${next.label}` : `Pay ${fmt.money2(balanceDue(t, order.advance))}`}
        </button>
      </div>
      <div className="cart-help" aria-live="polite">
        {helperLine(order, canPay)}
      </div>
    </aside>
  )
}

/* ---------- order lines: opens at the latest line; "N more items below ↓"; top fade ---------- */

function CartLines({
  order,
  fmt,
  onNote,
  onEditLine,
  onVoidLine,
}: {
  order: DraftOrder
  fmt: Formatters
  onNote: () => void
  onEditLine: (lineId: string) => void
  onVoidLine: (lineId: string) => void
}) {
  const listRef = useRef<HTMLDivElement>(null)
  const [hidden, setHidden] = useState(0)
  const [scrolled, setScrolled] = useState(false)
  const flash = useCart((s) => s.flash)

  const updateMore = () => {
    const l = listRef.current
    if (!l) return
    const bottom = l.getBoundingClientRect().bottom
    setHidden(
      [...l.querySelectorAll('.line')].filter((r) => r.getBoundingClientRect().top + 10 > bottom).length,
    )
    setScrolled(l.scrollTop > 4)
  }

  // Each order opens at its latest items.
  useLayoutEffect(() => {
    const l = listRef.current
    if (l) l.scrollTop = l.scrollHeight
  }, [order.id])

  // The line that just changed scrolls into view and flashes (no flash under reduced motion: CSS).
  useLayoutEffect(() => {
    if (!flash) return
    const row = listRef.current?.querySelector<HTMLElement>(`.line[data-lid="${CSS.escape(flash.lineId)}"]`)
    if (!row) return
    row.scrollIntoView?.({ block: 'nearest' })
    row.classList.remove('flash')
    void row.offsetWidth
    row.classList.add('flash')
  }, [flash])

  useLayoutEffect(updateMore)

  useEffect(() => {
    const onResize = () => updateMore()
    window.addEventListener('resize', onResize)
    return () => window.removeEventListener('resize', onResize)
  }, [])

  // Divider above the first unsent line, only when the order also has lines already sent.
  const firstNew = order.lines.some(isSent) ? order.lines.findIndex((l) => l.ticket === null) : -1

  return (
    <div className={`lines-wrap${scrolled ? ' scrolled' : ''}`} id="lines-wrap">
      <div className="lines" id="lines" ref={listRef} onScroll={updateMore}>
        {order.note ? (
          <button
            type="button"
            className="note-row"
            aria-label={`Order note: ${order.note}. Tap to edit.`}
            onClick={onNote}
          >
            <Icon name="note" />
            <span>“{order.note}”</span>
          </button>
        ) : null}
        {order.lines.length ? (
          order.lines.map((l, i) => (
            <Fragment key={l.id}>
              {l.ticket === null && i === firstNew ? (
                <div className="new-round" role="separator">
                  New, not sent yet
                </div>
              ) : null}
              <div className="line" data-lid={l.id}>
                <div>
                  <div className="line-name">{l.name}</div>
                  <div className="line-sub">
                    <span className="code">{l.code}</span>
                    {l.ticket !== null ? (
                      <span className="chip sent">{l.ticket}</span>
                    ) : (
                      <span className="chip new">Not sent</span>
                    )}
                    {compare(l.discountPercent, 0) > 0 ? (
                      <span className="chip disc">−{rateLabel(l.discountPercent)}%</span>
                    ) : null}
                    {l.options.length ? <span>{l.options.map((o) => o.name).join(', ')}</span> : null}
                    {l.note ? <span className="line-note">“{l.note}”</span> : null}
                  </div>
                </div>
                <span className="qty">
                  {l.ticket !== null ? (
                    `× ${l.qty}`
                  ) : (
                    <>
                      <button
                        type="button"
                        aria-label={`One less ${l.name}`}
                        onClick={() => changeQty(l.id, -1)}
                      >
                        −
                      </button>
                      <span>{l.qty}</span>
                      <button
                        type="button"
                        aria-label={`One more ${l.name}`}
                        onClick={() => changeQty(l.id, 1)}
                      >
                        +
                      </button>
                    </>
                  )}
                </span>
                <span className="line-amt">{fmt.fmt0(lineAmount(l))}</span>
                <button
                  type="button"
                  className="ib"
                  aria-label={`Edit ${l.name}: quantity, discount or note`}
                  onClick={() => onEditLine(l.id)}
                >
                  <Icon name="edit" />
                </button>
                <button
                  type="button"
                  className="ib rm"
                  aria-label={`${isSent(l) ? 'Void' : 'Remove'} ${l.name}`}
                  onClick={() => (isSent(l) ? onVoidLine(l.id) : removeLine(l.id))}
                >
                  <Icon name="x" />
                </button>
              </div>
            </Fragment>
          ))
        ) : (
          <div className="empty">Tap a dish, or use 123 to add one by its code.</div>
        )}
      </div>
      <button
        type="button"
        className="more-pill"
        id="more-pill"
        hidden={!hidden}
        onClick={() => {
          const l = listRef.current
          if (l) l.scrollTo({ top: l.scrollHeight, behavior: 'smooth' })
        }}
      >
        {hidden} more item{hidden === 1 ? '' : 's'} below <Icon name="down" width={14} height={14} />
      </button>
    </div>
  )
}
