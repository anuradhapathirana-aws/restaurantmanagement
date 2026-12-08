/*
 * The menu column and the middle column's parts (spec §2.1, §2.2; prototype orderView,
 * itemsHTML, stIcon). Same DOM, classes and wording as the prototype.
 */
import { memo, type RefObject } from 'react'
import { Icon, type PosIconName } from '@/components/pos'
import type { OrderTypeCode, TerminalConfig } from '@/lib/settings'
import type { MenuIndex } from '@/features/menu/selectors'
import { priceFor, stationOf } from '@/features/menu/selectors'
import { POPULAR, type MenuItem } from '@/features/menu/types'
import { categoryColours } from '../dishes'
import type { Formatters } from '../format'

/* ---------- left: categories ---------- */

export const CategoryList = memo(function CategoryList({
  index,
  current,
  searching,
  onPick,
}: {
  index: MenuIndex
  current: string
  searching: boolean
  onPick: (id: string) => void
}) {
  const cats = [{ id: POPULAR, name: 'Popular' }, ...index.menu.categories]
  return (
    <nav className="pane cats" aria-label="Menu categories">
      {cats.map((c) => (
        <button
          key={c.id}
          type="button"
          className={`cat${current === c.id && !searching ? ' on' : ''}`}
          style={categoryColours(index, c.id)}
          onClick={() => onPick(c.id)}
        >
          <span>{c.name}</span>
          <small>{index.byCategory.get(c.id)?.length ?? 0}</small>
        </button>
      ))}
    </nav>
  )
})

/* ---------- order-type tabs ---------- */

const TYPE_ICON: Record<OrderTypeCode, PosIconName> = {
  dine_in: 'dine',
  buffet: 'buffet',
  takeaway: 'take',
  pickup: 'pickup',
  delivery: 'delivery',
  pickme: 'app',
  ubereats: 'app',
  room_service: 'rooms',
}

export function OrderTypeTabs({
  types,
  current,
  onPick,
}: {
  types: TerminalConfig['outlet']['order_types']
  current: OrderTypeCode
  onPick: (type: OrderTypeCode) => void
}) {
  return (
    <div className="otypes" role="tablist" aria-label="Order type">
      {types.map((t) => (
        <button
          key={t.type}
          type="button"
          className={`otype${current === t.type ? ' on' : ''}`}
          role="tab"
          aria-selected={current === t.type}
          onClick={() => onPick(t.type)}
        >
          <Icon name={TYPE_ICON[t.type]} />
          <span>{t.label}</span>
        </button>
      ))}
    </div>
  )
}

/* ---------- search row ---------- */

export function SearchRow({
  query,
  inputRef,
  onChange,
  onClear,
  onEnter,
  onCode,
}: {
  query: string
  inputRef: RefObject<HTMLInputElement | null>
  onChange: (q: string) => void
  onClear: () => void
  onEnter: () => void
  onCode: () => void
}) {
  return (
    <div className="search">
      <div className="sbox">
        <span className="mag">
          <Icon name="search" />
        </span>
        <input
          ref={inputRef}
          id="menu-search"
          type="text"
          placeholder="Search dishes by name or code"
          value={query}
          autoComplete="off"
          aria-label="Search dishes"
          onChange={(e) => onChange(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter') {
              e.preventDefault()
              onEnter()
            } else if (e.key === 'Escape') {
              e.preventDefault()
              onClear()
            }
          }}
        />
        <button type="button" className="sclear" aria-label="Clear search" hidden={!query} onClick={onClear}>
          ×
        </button>
      </div>
      <button
        type="button"
        className="codebtn"
        title="Add a dish by its 3-digit code"
        aria-label="Add by item code"
        onClick={onCode}
      >
        123
      </button>
      <div className="slegend">
        <span>
          <Icon name="kitchen" /> Kitchen
        </span>
        <span className="bar-l">
          <Icon name="bar" /> Bar
        </span>
      </div>
    </div>
  )
}

/* ---------- dish grid ---------- */

function StationIcon({ code }: { code: string }) {
  const bar = code === 'bar'
  return (
    <span className={`st-ic ${code}`} title={bar ? 'Goes to the bar (BOT)' : 'Goes to the kitchen (KOT)'}>
      <Icon name={bar ? 'bar' : 'kitchen'} />
      <span className="sr">{bar ? 'Bar' : 'Kitchen'}</span>
    </span>
  )
}

export const DishGrid = memo(function DishGrid({
  index,
  items,
  query,
  orderType,
  badges,
  fmt,
  onTap,
  onClearSearch,
  gridRef,
}: {
  index: MenuIndex
  items: MenuItem[]
  query: string
  orderType: OrderTypeCode
  badges: Map<string, string>
  fmt: Formatters
  onTap: (item: MenuItem) => void
  onClearSearch: () => void
  gridRef: RefObject<HTMLDivElement | null>
}) {
  return (
    <div className="items" id="items" ref={gridRef}>
      {items.length === 0 ? (
        <div className="empty">
          <span>No dish matches “{query}”. Try part of the name or the 3-digit code.</span>
          <button type="button" className="btn sm" onClick={onClearSearch}>
            Clear search
          </button>
        </div>
      ) : (
        items.map((i) => {
          const badge = badges.get(i.id)
          const price = fmt.money(priceFor(i, orderType))
          const station = stationOf(index, i)
          return (
            <button
              key={i.id}
              type="button"
              className={`item${badge ? ' incart' : ''}`}
              style={categoryColours(index, i.category_id)}
              aria-label={`${i.name}, ${price}${badge ? `, ${badge}` : ''}`}
              onClick={() => onTap(i)}
            >
              <span className="item-top">
                <span className="code">{i.code}</span>
                {badge ? (
                  <span className="inq">{badge}</span>
                ) : station ? (
                  <StationIcon code={station.code} />
                ) : null}
              </span>
              <span className="item-name">{i.name}</span>
              <span className="item-foot">
                <span className="price">{price}</span>
                {i.modifier_group_ids.length ? (
                  <span className="opt" title="You choose options after tapping">
                    Options
                  </span>
                ) : null}
              </span>
            </button>
          )
        })
      )}
    </div>
  )
})
