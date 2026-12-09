/*
 * Order screen (spec §2; prototype orderView, addItem, addAndShow, scanned, searchEnter
 * and the keydown handler). Local-first: every tap changes the cart on this terminal at
 * once; nothing here waits for the server.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { EmptyState } from '@/components/pos'
import { useMenu } from '@/features/menu/api'
import { itemGroups, searchItems } from '@/features/menu/selectors'
import { POPULAR, type MenuItem } from '@/features/menu/types'
import {
  activeOrder,
  addBuffetCover,
  addToOrder,
  chooseOrderType,
  hydrateCart,
  saveNote,
  splitGuard,
  useCart,
} from '@/stores/cart'
import { can as canDo, useSession } from '@/stores/session'
import { useTerminal } from '@/stores/terminal'
import { toast } from '@/stores/toast'
import { balanceDue, lastOpenLine, rulesFrom, tileBadges, totals, DEFAULT_RULES } from '../cartRules'
import { rateLabel, useFormatters } from '../format'
import { BarcodeScanner, looksLikeBarcode } from '../scanner'
import { CartPanel, type CartView } from './CartPanel'
import { ContextBar, type InHouseRoom } from './ContextBar'
import { orderLabel } from '../guest'
import { buffetCategory, currentSession } from '../buffet'
import { AddByCodeDialog, OptionsDialog, OrderNoteDialog } from './Dialogs'
import {
  chosenOptions,
  codeKey,
  initialSelection,
  lineInput,
  type CodeState,
  type OptionsState,
} from '../dishes'
import { FunctionBar, type FAct } from './FunctionBar'
import { BillingDialogs } from '@/features/billing/components/BillingDialogs'
import { askLineVoid, openLineEdit, openOrderDiscount, openVoidOrder } from '@/features/billing/modal'
import { useReasons } from '@/features/billing/api'
import type { OrderDiscount } from '../cartRules'
import { ReprintDialog, ViewTicketsDialog } from './TicketDialogs'
import { closeTickets, sendActiveOrder, useSentTickets } from '../sendFlow'
import type { AfterStep } from '@/stores/cart'
import { CategoryList, DishGrid, OrderTypeTabs, SearchRow } from './MenuParts'
import { goTo } from '@/app/navigate'
import { drawerKey } from '@/features/cashup/drawer'
import {
  openSplit,
  payPart,
  printTheBill,
  startPayment,
  undoSplit,
  type PayContext,
} from '@/features/billing/payFlow'
import { useQueryClient } from '@tanstack/react-query'
import { useOpenOrdersCount } from '@/features/tables/openOrders'
import { pickNewTable } from '@/features/tables/pick'
import { FreeTablesBar } from '@/features/tables/components/FreeTablesBar'

const NO_TABLE = 'Select a table first, then add dishes.'

/** A dish tapped on Dine-in with no table (prototype addItem): pick the table first. */
function needTable(): void {
  toast(NO_TABLE)
  pickNewTable()
  goTo('/tables')
}

/** Checked-in rooms for Room service: the Rooms module fills them in F12. */
const NO_ROOMS: InHouseRoom[] = []

type Modal =
  | { kind: 'code'; state: CodeState }
  | { kind: 'options'; state: OptionsState }
  | { kind: 'note' }
  | { kind: 'reprint'; orderId: string; label: string }
  | null

export function OrderScreen() {
  const { index, failed } = useMenu()
  const config = useTerminal((s) => s.config)
  const settings = useTerminal((s) => s.settings)
  const user = useSession((s) => s.user)
  const server = useTerminal((s) => s.server)
  const fmt = useFormatters()
  const qc = useQueryClient()

  const types = useMemo(() => config?.outlet.order_types ?? [], [config])
  const tablesOn = config?.installation.modules.tables !== false
  const hydrated = useCart((s) => s.hydrated)
  const orderType = useCart((s) => s.orderType)
  const orders = useCart((s) => s.orders)
  const activeId = useCart((s) => s.activeId)
  const order = activeOrder({ orders, activeId })
  const sending = useCart((s) => s.sending)
  const openCount = useOpenOrdersCount()
  const sentTickets = useSentTickets()
  const kdsOn = config?.installation.modules.kds !== false
  const reasons = useReasons()

  const [cat, setCat] = useState<string>(POPULAR)
  const [query, setQuery] = useState('')
  const [modal, setModal] = useState<Modal>(null)
  // The keyboard and scanner act between renders: they read and change the dialog through this
  // ref, so Enter or Backspace right after a digit sees that digit (prototype state is immediate).
  const modalRef = useRef<Modal>(null)
  const updateModal = useCallback((next: Modal | ((m: Modal) => Modal)) => {
    const value = typeof next === 'function' ? next(modalRef.current) : next
    modalRef.current = value
    setModal(value)
  }, [])
  const searchRef = useRef<HTMLInputElement>(null)
  const gridRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    void hydrateCart(types[0]?.type ?? 'dine_in')
  }, [types])

  // An order type switched off in Admin: show the first one that is on.
  useEffect(() => {
    if (hydrated && types.length && !types.some((t) => t.type === orderType)) {
      chooseOrderType(types[0]!.type, tablesOn)
    }
  }, [hydrated, types, orderType, tablesOn])

  const dineNoTable = orderType === 'dine_in' && tablesOn && !order
  const graceMinutes = settings?.int('orders.buffet_grace_minutes') ?? 90
  // The order's session, or the one running now while the cashier hasn't changed anything (F4 D1).
  // Checked each minute, so an untouched buffet order follows the session running now.
  const [now, setNow] = useState(() => new Date())
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), 60_000)
    return () => clearInterval(id)
  }, [])
  const session = order?.buffet && index ? currentSession(order, index, now, graceMinutes) : null

  /** Order-type tab; Buffet opens the Buffet category and clears the search (prototype otype). */
  const pickType = (t: typeof orderType) => {
    chooseOrderType(t, tablesOn)
    if (t !== 'buffet' || !index) return
    const buf = buffetCategory(index)
    if (buf) setCat(buf)
    setQuery('')
    if (gridRef.current) gridRef.current.scrollTop = 0
  }

  /* ---------- adding dishes (prototype addItem) ---------- */

  const requestAdd = useCallback(
    (item: MenuItem, qty: number) => {
      if (!index) return
      const type = useCart.getState().orderType
      const cur = activeOrder()
      if (!cur && type === 'dine_in' && tablesOn) {
        needTable()
        return
      }
      // A split not paid yet is removed by the change; one with a part paid stops it (prototype addItem).
      if (cur && !splitGuard(cur.id)) return
      // A cover card on a buffet order raises that counter, like + (prototype addItem).
      if ((cur?.buffet || (!cur && type === 'buffet')) && addBuffetCover(index, item.id, qty, graceMinutes))
        return
      const groups = itemGroups(index, item)
      if (groups.length) {
        // Repeat the choices of this dish's newest unsent line, so Add raises that line.
        const prev = cur ? lastOpenLine(cur, item.id) : undefined
        updateModal({
          kind: 'options',
          state: { item, sel: initialSelection(groups, prev?.options), note: prev?.note ?? '', qty },
        })
        return
      }
      addToOrder(lineInput(index, item, cur?.type ?? type), qty)
    },
    [index, tablesOn, updateModal, graceMinutes],
  )

  const openCode = useCallback(
    (first = '') => {
      if (useCart.getState().orderType === 'dine_in' && tablesOn && !activeOrder()) {
        needTable()
        return
      }
      updateModal({ kind: 'code', state: { buf: codeKey('', first), qty: 1, added: '' } })
    },
    [tablesOn, updateModal],
  )

  const scanned = useCallback(
    (code: string) => {
      const item = index?.byBarcode.get(code)
      if (!item) {
        toast(
          `No item has the barcode ${code}. Add it with 123 and its item code, or ask a manager to add this barcode.`,
          { label: 'Add by code', run: () => openCode() },
        )
        return
      }
      requestAdd(item, 1)
    },
    [index, openCode, requestAdd],
  )

  const addByCode = useCallback(
    (next: boolean) => {
      const m = modalRef.current
      if (!index || m?.kind !== 'code') return
      const c = m.state
      const it = index.byCode.get(c.buf)
      if (!it) return
      updateModal(null)
      // A dish with options opens the options dialog instead (spec §2.3).
      requestAdd(it, c.qty)
      if (itemGroups(index, it).length) return
      if (next) updateModal({ kind: 'code', state: { buf: '', qty: 1, added: `${c.qty} × ${it.name}` } })
      else toast(`Added ${c.qty} × ${it.name}.`)
    },
    [index, requestAdd, updateModal],
  )

  const codeTyped = useCallback(
    (digits: string) => {
      updateModal((m) =>
        m?.kind === 'code'
          ? { kind: 'code', state: { ...m.state, buf: [...digits].reduce(codeKey, m.state.buf) } }
          : m,
      )
    },
    [updateModal],
  )

  /* ---------- search (prototype searchEnter) ---------- */

  const clearSearch = useCallback(() => setQuery(''), [setQuery])

  const searchEnter = () => {
    if (!index) return
    const q = query.trim()
    if (!q) return
    if (looksLikeBarcode(q)) {
      setQuery('')
      scanned(q)
      return
    }
    const list = searchItems(index, q)
    if (list.length === 1 && list[0]) {
      setQuery('')
      requestAdd(list[0], 1)
    } else {
      toast(list.length ? `${list.length} dishes match. Tap the one you want.` : 'No dish matches.')
    }
  }

  /* ---------- physical keyboard and barcode scanner (prototype keydown, scanKey) ---------- */

  const live = useRef({ openCode, scanned, codeTyped, addByCode })
  useEffect(() => {
    live.current = { openCode, scanned, codeTyped, addByCode }
  })

  useEffect(() => {
    const scanner = new BarcodeScanner({
      onTyped: (digits) => {
        const m = modalRef.current
        if (m?.kind === 'code') live.current.codeTyped(digits)
        else if (!m) {
          live.current.openCode(digits[0])
          if (digits.length > 1) live.current.codeTyped(digits.slice(1))
        }
      },
      onScan: (code) => {
        if (modalRef.current?.kind === 'code') updateModal(null)
        live.current.scanned(code)
      },
    })
    const onKeyDown = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null
      const typing =
        !!target &&
        (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT')
      if (typing || e.ctrlKey || e.metaKey || e.altKey) return
      const m = modalRef.current
      if ((!m || m.kind === 'code') && !useSentTickets.getState().open && scanner.key(e.key)) {
        if (e.key === 'Enter') e.preventDefault()
        return
      }
      if (m?.kind === 'code') {
        if (e.key === 'Backspace') {
          e.preventDefault()
          updateModal({ kind: 'code', state: { ...m.state, buf: codeKey(m.state.buf, 'b') } })
        } else if (e.key === 'Enter') {
          e.preventDefault()
          live.current.addByCode(false)
        }
        return
      }
      if (m || useSentTickets.getState().open) return
      if (e.key === '/') {
        e.preventDefault()
        searchRef.current?.focus()
      }
    }
    document.addEventListener('keydown', onKeyDown)
    return () => {
      document.removeEventListener('keydown', onKeyDown)
      scanner.dispose()
    }
  }, [updateModal])

  /* ---------- what the screen shows ---------- */

  const items = useMemo(() => {
    if (!index) return []
    return query.trim() ? searchItems(index, query) : (index.byCategory.get(cat) ?? [])
  }, [index, query, cat])

  const badges = useMemo(() => tileBadges(order), [order])
  const rules = useMemo(() => (settings ? rulesFrom(settings) : DEFAULT_RULES), [settings])

  const serviceRate = (order && types.find((t) => t.type === order.type)?.service_charge_rate) ?? '0'
  /** The order's totals with another order discount: the discount dialog's preview (F9). */
  const totalsWith = useCallback(
    (discount: OrderDiscount | null) => totals(order?.lines ?? [], discount, serviceRate, rules),
    [order, serviceRate, rules],
  )

  const view = useMemo<CartView | null>(() => {
    if (!order || !index) return null
    const typeInfo = types.find((t) => t.type === order.type)
    const rate = typeInfo?.service_charge_rate ?? '0'
    const hasService = Number(rate) > 0
    const shownRate = hasService
      ? rate
      : (types.find((t) => Number(t.service_charge_rate) > 0)?.service_charge_rate ?? rate)
    const t = totals(order.lines, order.discount, rate, rules)
    const rateIds = [...t.taxLines.keys()]
    const taxRate =
      rateIds.length === 1
        ? index.taxRates.get(rateIds[0] ?? '')
        : rateIds.length
          ? undefined
          : index.menu.tax_rates[0]
    const typeLabel = typeInfo?.label ?? order.type
    return {
      title: orderLabel(order, { typeLabel, tablesOn, buffetSession: session?.name }),
      typeLabel,
      serviceLabel: `Service ${rateLabel(shownRate)}%`,
      hasService,
      // Admin names a rate "VAT 18%"; a name without the % gets it added.
      taxLabel: taxRate
        ? taxRate.name.includes('%')
          ? taxRate.name
          : `${taxRate.name} ${rateLabel(taxRate.rate)}%`
        : 'Tax',
      totals: t,
    }
  }, [order, index, types, rules, tablesOn, session])

  if (!index) {
    return (
      <section className="pane empty" style={{ flex: 1, justifyContent: 'center' }}>
        {failed ? <EmptyState message="Can't reach the hotel server." /> : null}
      </section>
    )
  }

  const userCan = (p: string) => canDo(user, p)
  const hasSent = !!order?.lines.some((l) => l.ticket !== null && l.ticket !== 'Buffet')

  const sendContext = (label: string) => ({
    sessionId: session?.id ?? null,
    countryCode: settings?.int('privacy.phone_country_code') ?? 94,
    label,
    after: (settings?.string('orders.after_send') ?? 'stay') as AfterStep,
    tablesOn,
  })

  const send = () => {
    if (!order || !view) return
    void sendActiveOrder(sendContext(view.title))
  }

  /** Pay and Print bill (F10): both send unsent items first. */
  const payContext = (): PayContext | null =>
    order && view
      ? {
          send: sendContext(view.title),
          label: view.title,
          labelOf: (o) =>
            orderLabel(o, { typeLabel: view.typeLabel, tablesOn, buffetSession: session?.name }),
          due: balanceDue(view.totals, order.advance),
          tablesOn,
          afterBill: (settings?.string('orders.after_bill') ?? 'stay') as AfterStep,
          qc,
        }
      : null

  const onAct = (act: FAct) => {
    // The Shift keys need no order (spec §11).
    if (act === 'drawer') return void drawerKey(user?.short ?? '')
    if (act === 'cashup') return goTo('/cashup')
    if (!order || !view) return
    if (act === 'reprint') updateModal({ kind: 'reprint', orderId: order.id, label: view.title })
    else if (act === 'discount') openOrderDiscount(order.id)
    else if (act === 'split') openSplit(order.id, view.title, balanceDue(view.totals, order.advance))
    else openVoidOrder(order.id)
  }

  const voidSentLine = (lineId: string) => {
    const line = order?.lines.find((l) => l.id === lineId)
    if (!order || !line) return
    const station =
      (line.stationId ? index.stations.get(line.stationId)?.name : null)?.toLowerCase() ?? 'kitchen'
    askLineVoid(order, line, station, reasons.void_line, settings?.bool('kitchen.print_void_ticket') ?? true)
  }

  return (
    <section className="order-view">
      <CategoryList
        index={index}
        current={cat}
        searching={!!query}
        onPick={(id) => {
          setCat(id)
          setQuery('')
          if (gridRef.current) gridRef.current.scrollTop = 0
        }}
      />
      <div className="pane menu-pane">
        <OrderTypeTabs types={types} current={orderType} onPick={pickType} />
        <ContextBar
          type={orderType}
          order={order}
          tablesOn={tablesOn}
          online={server}
          rooms={NO_ROOMS}
          buffet={order?.buffet ? { index, session, money: fmt.money } : null}
        />
        <SearchRow
          query={query}
          inputRef={searchRef}
          onChange={setQuery}
          onClear={clearSearch}
          onEnter={searchEnter}
          onCode={() => openCode()}
        />
        <DishGrid
          index={index}
          items={items}
          query={query}
          orderType={order?.type ?? orderType}
          badges={badges}
          fmt={fmt}
          onTap={(i) => requestAdd(i, 1)}
          onClearSearch={clearSearch}
          gridRef={gridRef}
        />
        {orderType === 'dine_in' && tablesOn ? (
          <FreeTablesBar typeLabel={types.find((t) => t.type === 'dine_in')?.label ?? 'Dine-in'} />
        ) : null}
        <FunctionBar
          hasLines={!!order?.lines.length}
          hasSent={hasSent}
          can={userCan}
          role={user?.role ?? ''}
          onAct={onAct}
        />
      </div>
      <CartPanel
        order={order}
        view={view}
        tableStep={orderType === 'dine_in' && tablesOn}
        dineNoTable={dineNoTable}
        openCount={openCount}
        canPay={userCan('orders.pay')}
        canSend={userCan('orders.bill')}
        sending={!!order && sending === order.id}
        fmt={fmt}
        onNote={() => updateModal({ kind: 'note' })}
        onSend={send}
        onBill={() => {
          const ctx = payContext()
          if (ctx) void printTheBill(ctx)
        }}
        onPay={() => {
          const ctx = payContext()
          if (ctx) void startPayment(ctx)
        }}
        onPayPart={(part) => order && view && payPart(order.id, view.title, part)}
        onUndoSplit={() => order && undoSplit(order.id)}
        onEditLine={(lineId) => order && openLineEdit(order.id, lineId)}
        onVoidLine={voidSentLine}
      />
      <BillingDialogs
        order={order}
        label={view?.title ?? ''}
        index={index}
        settings={settings}
        fmt={fmt}
        tablesOn={tablesOn}
        totalsWith={totalsWith}
      />

      {modal?.kind === 'code' ? (
        <AddByCodeDialog
          state={modal.state}
          index={index}
          orderType={order?.type ?? orderType}
          fmt={fmt}
          onKey={(k) =>
            updateModal({ kind: 'code', state: { ...modal.state, buf: codeKey(modal.state.buf, k) } })
          }
          onQty={(d) =>
            updateModal({
              kind: 'code',
              state: { ...modal.state, qty: Math.min(99, Math.max(1, modal.state.qty + d)) },
            })
          }
          onAdd={addByCode}
          onClose={() => updateModal(null)}
        />
      ) : null}
      {modal?.kind === 'options' ? (
        <OptionsDialog
          state={modal.state}
          index={index}
          orderType={order?.type ?? orderType}
          fmt={fmt}
          onChange={(state) => updateModal({ kind: 'options', state })}
          onAdd={() => {
            const s = modal.state
            updateModal(null)
            addToOrder(
              lineInput(index, s.item, activeOrder()?.type ?? orderType),
              s.qty,
              chosenOptions(itemGroups(index, s.item), s.sel),
              s.note.trim(),
            )
          }}
          onClose={() => updateModal(null)}
        />
      ) : null}
      {modal?.kind === 'reprint' ? (
        <ReprintDialog orderId={modal.orderId} label={modal.label} onClose={() => updateModal(null)} />
      ) : null}
      {sentTickets.open && sentTickets.last.length ? (
        <ViewTicketsDialog tickets={sentTickets.last} kdsOn={kdsOn} onClose={closeTickets} />
      ) : null}
      {modal?.kind === 'note' && order ? (
        <OrderNoteDialog
          note={order.note}
          onSave={(text) => {
            updateModal(null)
            saveNote(text)
          }}
          onClose={() => updateModal(null)}
        />
      ) : null}
    </section>
  )
}
