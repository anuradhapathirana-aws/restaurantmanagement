/*
 * Line edit, order discount, void and manager approval (spec §9; prototype lineHTML, discHTML,
 * voidHTML, approval/pinHTML and the actions edit-line, lfield, lnp, line-apply, remove-line,
 * discount, dkind, dkey, disc-apply, disc-remove, void, void-do). Same DOM, classes and wording.
 *
 * Local-first where the prototype is: a discount on lines not sent yet, or on an order not on the
 * server yet, stays in the cart and goes with Send. Anything already on the server (a sent line,
 * a saved order) is saved there at once (F9 D2), and voids always are.
 */
import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ApprovalDialog, Dialog, Keypad, KEYPAD_LIMITS, editBuf, pressKey } from '@/components/pos'
import { compare } from '@/lib/money'
import type { Settings } from '@/lib/settings'
import { editLine, orderVoided, setOrderDiscount, splitGuard } from '@/stores/cart'
import { can, useSession } from '@/stores/session'
import { toast } from '@/stores/toast'
import { FLOOR_KEY } from '@/features/tables/api'
import type { MenuIndex } from '@/features/menu/selectors'
import {
  isSent,
  type CartLine,
  type DraftOrder,
  type OrderDiscount,
  type Totals,
} from '@/features/orders/cartRules'
import { rateLabel, type Formatters } from '@/features/orders/format'
import { requestApproval, saveLineDiscount, saveOrderDiscount, useReasons, voidOrder } from '../api'
import { cashierLimit, discountBase, discountMax, isOverLimit, type DiscountKind } from '../discount'
import { close, failed, show, splitLocked, useBillingModal, type ApprovalStep } from '../modal'
import { SPLIT_DISCOUNT } from '../split'
import type { Reason } from '../types'

/** The chips with the chosen one first (prototype [c.reason, ...REASONS.filter(r => r !== c.reason)]). */
const chosenFirst = (reasons: Reason[], id: string | null | undefined): Reason[] => {
  const picked = reasons.find((r) => r.id === id)
  return picked ? [picked, ...reasons.filter((r) => r !== picked)] : reasons
}

/* ---------- the dialogs ---------- */

export interface BillingContext {
  order: DraftOrder | null
  /** The cart title: "Table T4", "Takeaway Kasun". */
  label: string
  index: MenuIndex
  settings: Settings | null
  fmt: Formatters
  tablesOn: boolean
  /** The order's totals with this order discount instead of its own (null: none). */
  totalsWith: (discount: OrderDiscount | null) => Totals
}

export function BillingDialogs(ctx: BillingContext) {
  const modal = useBillingModal((s) => s.modal)
  const user = useSession((s) => s.user)
  const reasons = useReasons()
  const qc = useQueryClient()
  const { order } = ctx
  if (!modal) return null

  const selfApprover = can(user, 'approvals.grant') ? (user?.short ?? null) : null
  const ask = (step: ApprovalStep) => show({ kind: 'approval', step })

  if (modal.kind === 'approval') {
    const { step } = modal
    const idOf = (label: string) => step.reasons.find((r) => r.label === label)?.id ?? ''
    return (
      <ApprovalDialog
        title={step.title}
        sub={step.sub}
        reasons={step.reasons.map((r) => r.label)}
        selfApprover={selfApprover}
        verify={(pin, reason) =>
          requestApproval({ ...step.request, reason_id: idOf(reason), ...(pin === null ? {} : { pin }) })
        }
        onApproved={(by, reason, id) => {
          close()
          void step.onApproved(by, reason, id ?? '')
        }}
        onClose={close}
      />
    )
  }

  if (!order || order.id !== modal.orderId) return null
  const limit = cashierLimit(ctx.settings)

  if (modal.kind === 'line') {
    const line = order.lines.find((l) => l.id === modal.lineId)
    if (!line) return null
    const station =
      (line.stationId ? ctx.index.stations.get(line.stationId)?.name : null)?.toLowerCase() ?? 'kitchen'
    return (
      <LineEditDialog
        line={line}
        station={station}
        limit={limit}
        allowDiscount={ctx.settings?.bool('discounts.allow_line_discount') ?? true}
        fmt={ctx.fmt}
        onClose={close}
        onApply={(edit) => {
          const percent = String(edit.disc)
          const changed = compare(percent, line.discountPercent) !== 0
          const onServer = isSent(line) && order.no !== null
          // F10: a new quantity changes the split (prototype line-apply); a paid part closes discounts.
          if (!isSent(line) && edit.qty !== line.qty && !splitGuard(order.id)) return
          if (changed && splitLocked(order.id)) {
            toast(SPLIT_DISCOUNT)
            return
          }
          const commit = async (approvalId: string | null): Promise<boolean> => {
            if (onServer && changed) {
              try {
                await saveLineDiscount(order.id, line.id, percent, approvalId)
              } catch (error) {
                failed(error)
                return false
              }
            }
            editLine(order.id, line.id, {
              qty: edit.qty,
              note: edit.note,
              discountPercent: percent,
              discountApprovalId: changed ? approvalId : (line.discountApprovalId ?? null),
            })
            return true
          }
          // prototype setLineDisc: a new discount above the limit needs a manager.
          if (changed && isOverLimit('percent', percent, '0', limit) && !selfApprover) {
            ask({
              sub: `A ${percent}% discount on “${line.name}” is above the cashier limit of ${rateLabel(limit)}%.`,
              reasons: reasons.discount,
              request: {
                action: 'discount',
                order_id: order.id,
                line_id: line.id,
                discount: { type: 'percent', value: percent },
              },
              onApproved: async (by, reason, id) => {
                if (await commit(id))
                  toast(`${percent}% discount approved by ${by} (${reason.toLowerCase()}).`)
              },
            })
            return
          }
          void commit(null).then((ok) => ok && close())
        }}
      />
    )
  }

  if (modal.kind === 'discount') {
    const base = ctx.totalsWith(null)
    return (
      <OrderDiscountDialog
        order={order}
        label={ctx.label}
        base={base}
        limit={limit}
        reasons={reasons.discount}
        canApprove={!!selfApprover}
        fmt={ctx.fmt}
        totalsWith={ctx.totalsWith}
        onClose={close}
        onRemove={() => {
          void (async () => {
            if (order.no !== null) {
              try {
                await saveOrderDiscount(order.id, null, null)
              } catch (error) {
                failed(error)
                return
              }
            }
            close()
            setOrderDiscount(order.id, null)
            toast('Order discount removed.')
          })()
        }}
        onApply={(kind, value, reasonId) => {
          const label = kind === 'percent' ? `${value}% off` : `${ctx.fmt.money(value)} off`
          const apply = async (by: string | null, approvalId: string | null): Promise<void> => {
            const discount: OrderDiscount = { type: kind, value, reasonId, approvalId }
            if (order.no !== null) {
              try {
                await saveOrderDiscount(order.id, { type: kind, value, reason_id: reasonId }, approvalId)
              } catch (error) {
                failed(error)
                return
              }
            }
            close()
            setOrderDiscount(order.id, discount)
            const total = ctx.fmt.money2(ctx.totalsWith(discount).total)
            toast(`Discount applied: ${label}${by ? `, approved by ${by}` : ''}. New total ${total}.`)
          }
          if (isOverLimit(kind, value, discountBase(base), limit) && !selfApprover) {
            ask({
              sub: `${label} on ${ctx.label} is above the cashier limit of ${rateLabel(limit)}%.`,
              reasons: chosenFirst(reasons.discount, reasonId),
              request: { action: 'discount', order_id: order.id, discount: { type: kind, value } },
              onApproved: (by, _reason, id) => apply(by, id),
            })
            return
          }
          void apply(null, null)
        }}
      />
    )
  }

  // modal.kind === 'void'
  const total = ctx.totalsWith(order.discount).total
  return (
    <VoidOrderDialog
      order={order}
      label={ctx.label}
      total={total}
      reasons={reasons.void_order}
      fmt={ctx.fmt}
      onClose={close}
      onVoid={(reasonId) => {
        ask({
          title: 'Approve the void',
          sub: order.no
            ? `Void order ${order.no} (${ctx.label}) for ${ctx.fmt.money2(total)}.`
            : `Void ${ctx.label} for ${ctx.fmt.money2(total)}.`,
          reasons: chosenFirst(reasons.void_order, reasonId),
          // An order never sent is not on the server: its amount comes from here (F9 D3).
          request: {
            action: 'void_order',
            order_id: order.id,
            ...(order.no === null ? { amount: total } : {}),
          },
          onApproved: async (by, _reason, id) => {
            let printed: string[] = []
            if (order.no !== null) {
              try {
                printed = (await voidOrder(order.id, id)).tickets.map((t) => t.number)
              } catch (error) {
                failed(error)
                return
              }
              void qc.invalidateQueries({ queryKey: FLOOR_KEY })
            }
            orderVoided(order.id, ctx.tablesOn)
            const back = order.advance?.reservation
              ? ` ${order.advance.reservation} is reserved again with its advance.`
              : ''
            const showPrinted = printed.length && (ctx.settings?.bool('kitchen.print_void_ticket') ?? true)
            toast(
              `Order${order.no ? ` ${order.no}` : ''} voided, approved by ${by}.${showPrinted ? ` ${printed.join(' and ')} printed.` : ''}${back}`,
            )
          },
        })
      }}
    />
  )
}

/* ---------- Line edit (prototype lineHTML) ---------- */

type LineField = 'qty' | 'disc'

function LineEditDialog({
  line,
  station,
  limit,
  allowDiscount,
  fmt,
  onApply,
  onClose,
}: {
  line: CartLine
  station: string
  limit: string
  allowDiscount: boolean
  fmt: Formatters
  onApply: (edit: { qty: number; disc: number; note: string }) => void
  onClose: () => void
}) {
  const sent = line.ticket !== null
  const fields: Array<[LineField, string]> = [
    ['qty', 'Quantity'],
    ['disc', 'Discount %'],
  ].filter(([k]) => !(k === 'qty' && sent) && !(k === 'disc' && !allowDiscount)) as Array<[LineField, string]>
  const first: LineField = sent ? 'disc' : 'qty'
  const [vals, setVals] = useState({ qty: line.qty, disc: Number(line.discountPercent) })
  const [field, setField] = useState<LineField>(first)
  const [buf, setBuf] = useState(String(vals[first]))
  const [fresh, setFresh] = useState(true)
  const [note, setNote] = useState(line.note)

  const pick = (k: LineField) => {
    const next = { ...vals, [field]: Number(buf) || 0 }
    setVals(next)
    setField(k)
    setBuf(String(next[k]))
    setFresh(true)
  }
  const press = (k: string) => {
    const lim = field === 'disc' ? KEYPAD_LIMITS.percent : KEYPAD_LIMITS.quantity
    setBuf(pressKey(buf, k, { maxLength: lim.maxLength, maxValue: lim.maxValue, fresh }))
    setFresh(false)
  }

  return (
    <Dialog
      title={line.name}
      sub={`Code ${line.code}, ${fmt.money(line.unit)} each${sent ? `, already sent on ${line.ticket}` : ''}`}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn primary"
            onClick={() => onApply({ ...vals, [field]: Number(buf) || 0, note })}
          >
            Apply
          </button>
        </>
      }
    >
      <div className="chips">
        {fields.map(([k, lab]) => (
          <button
            key={k}
            type="button"
            className={`optchip${field === k ? ' on' : ''}`}
            onClick={() => pick(k)}
          >
            {lab}: {k === field ? buf || '0' : vals[k]}
          </button>
        ))}
      </div>
      <div className="np-display" aria-live="polite">
        {buf || '0'}
        <small>{field === 'disc' ? '%' : 'pcs'}</small>
      </div>
      <Keypad onKey={press} />
      {field === 'disc' ? (
        <div className="hint">
          Cashiers can give up to {rateLabel(limit)}%. A bigger discount needs a manager.
        </div>
      ) : null}
      {sent ? (
        <div className="hint">
          The quantity is locked because this item was already sent. Remove it to void it.
        </div>
      ) : null}
      <label className="field">
        Note for the {station}
        <input
          type="text"
          id="line-note"
          value={note}
          placeholder="e.g. no chilli"
          aria-label={`Note for the ${station}`}
          maxLength={255}
          disabled={sent}
          onChange={(e) => setNote(e.target.value)}
        />
      </label>
    </Dialog>
  )
}

/* ---------- Order discount (prototype discHTML) ---------- */

function OrderDiscountDialog({
  order,
  label,
  base,
  limit,
  reasons,
  canApprove,
  fmt,
  totalsWith,
  onApply,
  onRemove,
  onClose,
}: {
  order: DraftOrder
  label: string
  base: Totals
  limit: string
  reasons: Reason[]
  canApprove: boolean
  fmt: Formatters
  totalsWith: (discount: OrderDiscount | null) => Totals
  onApply: (kind: DiscountKind, value: string, reasonId: string | null) => void
  onRemove: () => void
  onClose: () => void
}) {
  const [kind, setKind] = useState<DiscountKind>(order.discount?.type ?? 'percent')
  const [buf, setBuf] = useState(order.discount ? String(Number(order.discount.value)) : '')
  const [reasonId, setReasonId] = useState<string | null>(order.discount?.reasonId ?? reasons[0]?.id ?? null)
  const reason = reasonId ?? reasons[0]?.id ?? null
  const value = buf || '0'
  const left = discountBase(base)
  const preview = totalsWith(compare(value, 0) > 0 ? { type: kind, value } : null)
  const over = isOverLimit(kind, value, left, limit)

  const press = (k: string) => {
    const next = editBuf(buf, k, kind === 'percent' ? 3 : 6)
    const max = discountMax(kind, left)
    setBuf(Number(next) > max ? String(max) : next)
  }

  return (
    <Dialog
      title="Discount the order"
      sub={`${label}. Total before this discount ${fmt.money2(base.total)}.`}
      onClose={onClose}
      footer={
        <>
          {order.discount ? (
            <>
              <button type="button" className="btn" onClick={onRemove}>
                Remove discount
              </button>
              <span className="spacer" />
            </>
          ) : null}
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button
            type="button"
            className="btn primary"
            disabled={compare(value, 0) <= 0}
            onClick={() => onApply(kind, value, reason)}
          >
            Apply discount
          </button>
        </>
      }
    >
      <div className="seg" role="group" aria-label="Discount type">
        {(
          [
            ['percent', 'Percent off'],
            ['amount', 'Amount off (LKR)'],
          ] as const
        ).map(([k, text]) => (
          <button
            key={k}
            type="button"
            className={kind === k ? 'on' : ''}
            onClick={() => {
              setKind(k)
              setBuf('')
            }}
          >
            {text}
          </button>
        ))}
      </div>
      <div className="np-display">
        {buf || '0'}
        <small>{kind === 'percent' ? '%' : 'LKR'}</small>
      </div>
      <Keypad onKey={press} />
      <fieldset>
        <legend>Reason</legend>
        <div className="chips">
          {reasons.map((r) => (
            <button
              key={r.id}
              type="button"
              className={`optchip${reason === r.id ? ' on' : ''}`}
              onClick={() => setReasonId(r.id)}
            >
              {r.label}
            </button>
          ))}
        </div>
      </fieldset>
      <div className="change">
        <span>New total</span>
        <span>{fmt.money2(preview.total)}</span>
      </div>
      {over && !canApprove ? (
        <div className="hint left">
          This is above the cashier limit of {rateLabel(limit)}%. A manager will need to approve it.
        </div>
      ) : null}
    </Dialog>
  )
}

/* ---------- Void the whole order (prototype voidHTML) ---------- */

function VoidOrderDialog({
  order,
  label,
  total,
  reasons,
  fmt,
  onVoid,
  onClose,
}: {
  order: DraftOrder
  label: string
  total: string
  reasons: Reason[]
  fmt: Formatters
  onVoid: (reasonId: string | null) => void
  onClose: () => void
}) {
  const [reasonId, setReasonId] = useState<string | null>(reasons[0]?.id ?? null)
  const reason = reasonId ?? reasons[0]?.id ?? null
  const anySent = order.lines.some((l) => l.ticket !== null)
  return (
    <Dialog
      title="Void the whole order"
      sub={`${label}, ${order.no ? `order ${order.no}` : 'new order'}, ${fmt.money2(total)}`}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn danger" onClick={() => onVoid(reason)}>
            Void order
          </button>
        </>
      }
    >
      <div>
        {order.lines.map((l) => (
          <div key={l.id} className="split-row">
            <span>
              <strong>{l.name}</strong> <span className="muted">× {l.qty}</span>
            </span>
            {l.ticket !== null ? (
              <span className="chip sent">{l.ticket}</span>
            ) : (
              <span className="chip new">Not sent</span>
            )}
          </div>
        ))}
      </div>
      <p className="hint left">
        {anySent ? 'Items already sent print a VOID ticket at the kitchen or bar. ' : ''}
        {order.type === 'dine_in' ? 'The table is freed. ' : ''}
        The void is logged with the reason and the manager&apos;s name.
      </p>
      <fieldset>
        <legend>Reason</legend>
        <div className="chips">
          {reasons.map((r) => (
            <button
              key={r.id}
              type="button"
              className={`optchip${reason === r.id ? ' on' : ''}`}
              onClick={() => setReasonId(r.id)}
            >
              {r.label}
            </button>
          ))}
        </div>
      </fieldset>
    </Dialog>
  )
}
