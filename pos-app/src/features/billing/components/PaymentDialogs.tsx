/*
 * Take payment, Payment complete, Bill printed and Split the bill (spec §10; prototype payHTML,
 * paperBill, billSplitHTML and the actions method, pkey, pquick, tender-add, tender-del, pay-done,
 * bill, bsplit-mode, bsplit-n, bsplit-g, bsplit-do). Same DOM, classes and wording.
 *
 * Mounted in the shell (not the order screen), so "Bill printed" stays open when the cart moves to
 * the floor plan. Charge to room is hidden until Rooms lists checked-in guests (F12, F10 D1).
 */
import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ulid } from 'ulid'
import {
  Dialog,
  Icon,
  Keypad,
  PaperLine,
  PaperMod,
  PaperRow,
  PaperRule,
  PaperSlip,
  editBuf,
} from '@/components/pos'
import { compare, subtract } from '@/lib/money'
import type { Settings } from '@/lib/settings'
import { useCart } from '@/stores/cart'
import { can, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { lineAmount, type DraftOrder } from '@/features/orders/cartRules'
import { useFormatters, type Formatters } from '@/features/orders/format'
import { usePaymentMethods } from '../api'
import { closePay, usePayModal } from '../payModal'
import { applySplit, completePayment, payFromBill } from '../payFlow'
import {
  addAmount,
  canAdd,
  canComplete,
  entryOf,
  finalTenders,
  leftToPay,
  quickAmounts,
  REFERENCE_PLACEHOLDER,
  type CashRounding,
  type PayMethod,
  type Tender,
} from '../payment'
import {
  defaultGuests,
  EMPTY_GUEST,
  hasEmptyGuest,
  MAX_GUESTS,
  MIN_GUESTS,
  splitAmounts,
  trimAssign,
  unassignedCount,
  unassignedText,
  type SplitMode,
  type SplitPart,
} from '../split'
import type { BillPaper } from '../types'

/** Cash rounding for cash payments only (money.cash_rounding, applies_to = cash_only); null when off. */
function cashRounding(settings: Settings | null): CashRounding | null {
  if (!settings?.bool('money.cash_rounding.enabled')) return null
  if (settings.string('money.cash_rounding.applies_to') !== 'cash_only') return null
  return {
    step: Math.max(1, settings.int('money.cash_rounding.step')),
    down: settings.string('money.cash_rounding.method') === 'down',
  }
}

export function PaymentDialogs() {
  const modal = usePayModal((s) => s.modal)
  const orders = useCart((s) => s.orders)
  const user = useSession((s) => s.user)
  const settings = useTerminal((s) => s.settings)
  const tablesOn = useTerminal((s) => s.config?.installation.modules.tables !== false)
  const methods = usePaymentMethods()
  const fmt = useFormatters()
  const qc = useQueryClient()
  if (!modal) return null

  if (modal.kind === 'paid') {
    return (
      <Dialog
        title="Payment complete"
        sub={modal.sub}
        onClose={closePay}
        footer={
          <button type="button" className="btn primary" onClick={closePay}>
            {modal.allPaid ? 'Next order' : 'Back to the order'}
          </button>
        }
      >
        <div className="tickets">
          <BillSlip paper={modal.paper} fmt={fmt} />
        </div>
      </Dialog>
    )
  }

  if (modal.kind === 'bill') {
    return (
      <Dialog
        title="Bill printed"
        sub={modal.sub}
        onClose={closePay}
        footer={
          <>
            <button type="button" className="btn" onClick={closePay}>
              Close
            </button>
            {can(user, 'orders.pay') ? (
              <button
                type="button"
                className="btn go"
                onClick={() => payFromBill(modal.orderId, modal.label, modal.due)}
              >
                Take payment
              </button>
            ) : null}
          </>
        }
      >
        <div className="tickets">
          <BillSlip paper={modal.paper} fmt={fmt} />
        </div>
      </Dialog>
    )
  }

  const order = orders[modal.orderId]
  if (!order) return null

  if (modal.kind === 'split') {
    return (
      <SplitBillDialog
        key={order.id}
        order={order}
        label={modal.label}
        total={modal.total}
        fmt={fmt}
        onSplit={(mode, guests, assign, amounts) => applySplit(order.id, mode, guests, assign, amounts)}
        onClose={closePay}
      />
    )
  }

  return (
    <TakePaymentDialog
      key={`${order.id}:${modal.part?.part ?? 'all'}`}
      order={order}
      label={modal.label}
      part={modal.part}
      due={modal.due}
      // Charge to room waits for the Rooms module's checked-in guests (F12, F10 D1).
      methods={methods.filter((m) => m.kind !== 'room_charge')}
      rounding={cashRounding(settings)}
      fmt={fmt}
      onComplete={(tenders, key) =>
        completePayment({
          orderId: order.id,
          label: modal.label,
          part: modal.part,
          due: modal.due,
          tenders,
          after: settings?.string('orders.after_payment') === 'tables' ? 'tables' : 'clear',
          tablesOn,
          qc,
          money2: fmt.money2,
          key,
        })
      }
      onClose={closePay}
    />
  )
}

/* ---------- Take payment (prototype payHTML) ---------- */

function TakePaymentDialog({
  order,
  label,
  part,
  due,
  methods,
  rounding,
  fmt,
  onComplete,
  onClose,
}: {
  order: DraftOrder
  label: string
  part: SplitPart | null
  due: string
  methods: PayMethod[]
  rounding: CashRounding | null
  fmt: Formatters
  onComplete: (tenders: Tender[], key: string) => Promise<'done' | 'retry' | 'refused'>
  onClose: () => void
}) {
  const [tenders, setTenders] = useState<Tender[]>([])
  const [code, setCode] = useState('cash')
  const [buf, setBuf] = useState('')
  const [ref, setRef] = useState('')
  const [busy, setBusy] = useState(false)
  const [key, setKey] = useState(() => ulid())

  const method = methods.find((m) => m.code === code) ?? methods[0]
  const left = leftToPay(due, tenders, methods, rounding, !!method?.allows_change)
  const entry = entryOf(buf, left)
  const addable = canAdd(left, entry, method)
  const done = canComplete(left, entry, method)
  const addAmt = method ? addAmount(entry, left, method) : entry
  const owed = compare(left, 0)

  const pick = (m: PayMethod) => {
    setCode(m.code)
    setRef('')
  }
  const add = () => {
    if (!method || !addable) return
    setTenders([
      ...tenders,
      { method: method.code, name: method.name, amount: addAmt, reference: ref.trim() },
    ])
    setBuf('')
    setRef('')
  }
  const complete = async () => {
    if (!method || !done || busy) return
    const final = finalTenders(tenders, left, entry, method, ref.trim())
    if (!final.length) return
    setBusy(true)
    const result = await onComplete(final, key)
    setBusy(false)
    // A refused payment changes nothing on the server: the next try is a new payment.
    if (result === 'refused') setKey(ulid())
  }

  return (
    <Dialog
      title="Take payment"
      sub={`${label}${part ? `, ${part.label}` : ''}, order ${order.no ?? ''}`}
      size="wide"
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn go"
            id="pay-done"
            disabled={!done || busy}
            aria-busy={busy || undefined}
            onClick={() => void complete()}
          >
            Complete payment
          </button>
        </>
      }
    >
      <div className="paygrid">
        <div className="paycol">
          <div>
            <div className="lbl">Amount due</div>
            <div className="due">{fmt.money2(due)}</div>
          </div>
          <div className="tenders">
            {tenders.length ? (
              tenders.map((t, i) => (
                <div key={i} className="tender">
                  <span>
                    {t.name}
                    {t.reference ? (
                      <>
                        {' '}
                        <small className="muted">{t.reference}</small>
                      </>
                    ) : null}
                  </span>
                  <span className="num">
                    {fmt.num2(t.amount)}
                    <button
                      type="button"
                      className="ib rm"
                      aria-label="Remove this payment"
                      onClick={() => setTenders(tenders.filter((_, j) => j !== i))}
                    >
                      <Icon name="x" />
                    </button>
                  </span>
                </div>
              ))
            ) : (
              <p className="muted">
                One method for the full amount: choose it and tap Complete. To pay with two methods, add each
                part first.
              </p>
            )}
          </div>
          <div className={`change${owed < 0 ? ' give' : ''}`}>
            <span>{owed > 0 ? 'Still to pay' : owed < 0 ? 'Change to give' : 'Fully paid'}</span>
            <span>{fmt.money2(owed < 0 ? subtract('0', left) : left)}</span>
          </div>
        </div>
        <div className="paycol">
          <div className="chips">
            {methods.map((m) => (
              <button
                key={m.code}
                type="button"
                className={`optchip sm${method?.code === m.code ? ' on' : ''}`}
                onClick={() => pick(m)}
              >
                {m.name}
              </button>
            ))}
          </div>
          <div className="np-display">
            {fmt.num2(entry)}
            <small>{buf ? 'keyed' : 'to pay'}</small>
          </div>
          {method?.allows_change && owed > 0 ? (
            <div className="quick">
              {quickAmounts(left).map((v) => (
                <button key={v} type="button" className="btn sm" onClick={() => setBuf(v)}>
                  {compare(v, left) === 0 ? 'Exact' : fmt.fmt0(v)}
                </button>
              ))}
            </div>
          ) : null}
          <Keypad variant="money" onKey={(k) => setBuf(editBuf(buf, k, 7))} />
          {method?.reference_label ? (
            <label className="field">
              {method.reference_label}
              <input
                type="text"
                id="payref"
                value={ref}
                maxLength={60}
                placeholder={REFERENCE_PLACEHOLDER[method.kind] ?? ''}
                aria-label={method.reference_label}
                onChange={(e) => setRef(e.target.value)}
              />
            </label>
          ) : null}
          {method?.kind === 'card' ? (
            <p className="hint left">Ask the guest to tap or insert their card on the card machine.</p>
          ) : null}
          <button type="button" className="btn" disabled={!addable} onClick={add}>
            {owed > 0 && method
              ? `Add ${fmt.money2(addAmt)} as ${method.name.toLowerCase()}`
              : 'Nothing left to pay'}
          </button>
        </div>
      </div>
    </Dialog>
  )
}

/* ---------- Split the bill (prototype billSplitHTML) ---------- */

function SplitBillDialog({
  order,
  label,
  total,
  fmt,
  onSplit,
  onClose,
}: {
  order: DraftOrder
  label: string
  total: string
  fmt: Formatters
  onSplit: (mode: SplitMode, guests: number, assign: Record<string, number>, amounts: string[]) => void
  onClose: () => void
}) {
  const [mode, setMode] = useState<SplitMode>('equal')
  const [n, setN] = useState(() => defaultGuests(order.guests))
  const [assign, setAssign] = useState<Record<string, number>>({})
  const lines = order.lines
  const amounts = splitAmounts(mode, n, total, lines, assign)
  const unassigned = unassignedCount(lines, assign)
  const emptyGuest = mode === 'by_item' && !!amounts && hasEmptyGuest(n, lines, assign)

  return (
    <Dialog
      title="Split the bill"
      sub={`${label}, total ${fmt.money2(total)}`}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn primary"
            disabled={!amounts || emptyGuest}
            onClick={() => amounts && onSplit(mode, n, mode === 'by_item' ? assign : {}, amounts)}
          >
            Split into {n} bills
          </button>
        </>
      }
    >
      <div className="seg" role="group" aria-label="How to split">
        {(
          [
            ['equal', 'Equal shares'],
            ['by_item', 'By item'],
          ] as const
        ).map(([k, text]) => (
          <button key={k} type="button" className={mode === k ? 'on' : ''} onClick={() => setMode(k)}>
            {text}
          </button>
        ))}
      </div>
      <div className="split-row">
        <strong>Number of guests paying</strong>
        <span className="stepper">
          <button
            type="button"
            aria-label="Fewer guests"
            onClick={() => {
              const next = Math.max(MIN_GUESTS, n - 1)
              setN(next)
              setAssign(trimAssign(assign, next))
            }}
          >
            −
          </button>
          <span>{n}</span>
          <button type="button" aria-label="More guests" onClick={() => setN(Math.min(MAX_GUESTS, n + 1))}>
            +
          </button>
        </span>
      </div>
      {mode === 'by_item' ? (
        <>
          <div>
            {lines.map((l) => (
              <div key={l.id} className="split-row">
                <span>
                  <strong>{l.name}</strong>{' '}
                  <span className="muted">
                    × {l.qty}, {fmt.fmt0(lineAmount(l))}
                  </span>
                </span>
                <span className="chips">
                  {Array.from({ length: n }, (_, g) => (
                    <button
                      key={g}
                      type="button"
                      className={`optchip sm${assign[l.id] === g ? ' on' : ''}`}
                      aria-label={`Give ${l.name} to guest ${g + 1}`}
                      onClick={() => setAssign({ ...assign, [l.id]: g })}
                    >
                      G{g + 1}
                    </button>
                  ))}
                </span>
              </div>
            ))}
          </div>
          <p className="hint left">
            Service charge and VAT are shared in proportion to each guest&apos;s items.
          </p>
        </>
      ) : null}
      <div className="parts" style={{ padding: 0 }}>
        {amounts ? (
          amounts.map((a, i) => (
            <div key={i} className="part">
              <span>Guest {i + 1}</span>
              <b className="num">{fmt.money2(a)}</b>
            </div>
          ))
        ) : (
          <p className="hint left">{unassignedText(unassigned)}</p>
        )}
      </div>
      {emptyGuest ? <p className="hint left">{EMPTY_GUEST}</p> : null}
    </Dialog>
  )
}

/* ---------- the bill / receipt paper (prototype paperBill) ---------- */

export function BillSlip({ paper, fmt }: { paper: BillPaper; fmt: Formatters }) {
  const b = paper.business
  return (
    <PaperSlip logo={b.show_logo}>
      {b.address ? <PaperLine>{b.address}</PaperLine> : null}
      {b.phone ? <PaperLine>Tel: {b.phone}</PaperLine> : null}
      {b.header_lines.map((h) => (
        <PaperLine key={h}>{h}</PaperLine>
      ))}
      {b.tax_reg_no ? <PaperLine>VAT reg. no. {b.tax_reg_no}</PaperLine> : null}
      <PaperRule />
      <PaperRow label={paper.heading} value={paper.time} />
      <div>
        {paper.label}
        {paper.guests ? `, guests: ${paper.guests}` : ''}
      </div>
      <div>
        Cashier: {paper.staff}, {paper.terminal}
      </div>
      <PaperRule />
      {paper.lines.map((l, i) => (
        <div key={i}>
          <PaperRow label={`${l.quantity} x ${l.name}`} value={fmt.num2(l.amount)} />
          {l.options.length ? <PaperMod>{l.options.join(', ')}</PaperMod> : null}
          {l.discount_amount ? (
            <div className="p-row p-mod">
              <span>Discount {l.discount_percent}%</span>
              <span>-{fmt.num2(l.discount_amount)}</span>
            </div>
          ) : null}
        </div>
      ))}
      <PaperRule />
      <PaperRow label="Subtotal" value={fmt.num2(paper.subtotal)} />
      {paper.item_discounts ? (
        <PaperRow label="Item discounts" value={`-${fmt.num2(paper.item_discounts)}`} />
      ) : null}
      {paper.order_discount ? (
        <PaperRow label={paper.order_discount.label} value={`-${fmt.num2(paper.order_discount.amount)}`} />
      ) : null}
      {paper.service ? <PaperRow label={paper.service.label} value={fmt.num2(paper.service.amount)} /> : null}
      {paper.taxes.map((t) => (
        <PaperRow key={t.label} label={t.label} value={fmt.num2(t.amount)} />
      ))}
      <PaperRow label="TOTAL LKR" value={fmt.num2(paper.total)} big />
      {paper.advance ? (
        <>
          <PaperRow
            label={`Advance paid ${paper.advance.number}`}
            value={`-${fmt.num2(paper.advance.amount)}`}
          />
          <PaperRow label="BALANCE LKR" value={fmt.num2(paper.balance ?? '0')} big />
          {paper.advance.returned ? (
            <PaperRow label="Advance returned" value={fmt.num2(paper.advance.returned)} />
          ) : null}
        </>
      ) : null}
      {paper.rounding ? <PaperRow label="Rounding" value={fmt.num2(paper.rounding)} /> : null}
      {paper.part ? (
        <>
          <PaperRule />
          <PaperRow label={`${paper.part.label} pays`} value={fmt.num2(paper.part.amount)} big />
        </>
      ) : null}
      {paper.tenders.length ? (
        <>
          <PaperRule />
          {paper.tenders.map((t, i) => (
            <PaperRow key={i} label={t.name} value={fmt.num2(t.amount)} />
          ))}
          {paper.change ? <PaperRow label="Change" value={fmt.num2(paper.change)} /> : null}
        </>
      ) : null}
      <PaperRule />
      {paper.footer ? <PaperLine>{paper.footer}</PaperLine> : null}
    </PaperSlip>
  )
}
