/*
 * Floor plan rules (spec §6; prototype TABLE_SHAPES, shapeNames, tableState, tablesView's
 * counts, tileHTML's text, the table action's merge selection and moveItemsHTML's list).
 * Pure functions over the server's floor, so the screen and the tests share them.
 */
import type { Floor, FloorSection, FloorTable, TableRef, TableShape } from './types'

export interface ShapeInfo {
  /** "U-shape (curved)": tooltip, context bar, toasts. */
  label: string
  /** The toolbar's style legend: "Rectangle, Round (O), U-shape, T-shape, I-shape". */
  legend: string
  /** The top-view outline (prototype TABLE_SHAPES[k].d), lightly filled. */
  outline: 'rect' | 'round' | 'u' | 't' | 'i'
}

export const SHAPES: Record<TableShape, ShapeInfo> = {
  rect: { label: 'Rectangle', legend: 'Rectangle', outline: 'rect' },
  round: { label: 'Round', legend: 'Round (O)', outline: 'round' },
  u_shape: { label: 'U-shape (curved)', legend: 'U-shape', outline: 'u' },
  t_shape: { label: 'T-shape', legend: 'T-shape', outline: 't' },
  long: { label: 'Long (I-shape)', legend: 'I-shape', outline: 'i' },
}

export const SHAPE_ORDER: TableShape[] = ['rect', 'round', 'u_shape', 't_shape', 'long']

export const shapeOf = (shape: TableShape | string): ShapeInfo => SHAPES[shape as TableShape] ?? SHAPES.rect

/** "U-shape (curved)", or "Round + Rectangle" for merged tables (each style once). */
export const shapeNames = (tables: Array<Pick<TableRef, 'shape'>>): string =>
  [...new Set(tables.map((t) => shapeOf(t.shape).label))].join(' + ')

/** Tiles with 6 seats or more are double width (spec §6). */
export const isWide = (t: Pick<FloorTable, 'seats'>): boolean => t.seats >= 6

export type TileState = 'free' | 'occ' | 'billed' | 'res'

/** Occupied or waiting to pay while it has an order; else Reserved when booked for today (F8); else free. */
export function tileState(t: FloorTable): TileState {
  if (t.order) return t.order.status === 'bill_printed' ? 'billed' : 'occ'
  return t.reserved ? 'res' : 'free'
}

export const STATE_LABEL: Record<TileState, string> = {
  free: 'Free',
  occ: 'Occupied',
  billed: 'Bill printed',
  res: 'Reserved',
}

/** Every table, in floor order, with its section's name. */
export function allTables(floor: Floor | undefined): Array<FloorTable & { section: string }> {
  return (floor?.sections ?? []).flatMap((s) => s.tables.map((t) => ({ ...t, section: s.name })))
}

/**
 * Free-tables bar (spec §7; prototype tableBarHTML): only free tables, so a busy or (F8)
 * reserved one can't be picked by mistake.
 */
export const freeTables = (section: FloorSection): FloorTable[] =>
  section.tables.filter((t) => tileState(t) === 'free')

/**
 * The bar's section tab: the one chosen before while it is still on the floor; otherwise the
 * first section with a free table, else the first section. None when no sections are set up.
 */
export function barSection(floor: Floor | undefined, chosen: string | null): FloorSection | undefined {
  const sections = floor?.sections ?? []
  return (
    sections.find((s) => s.id === chosen) ?? sections.find((s) => freeTables(s).length > 0) ?? sections[0]
  )
}

/** "12 occupied, 6 free, 1 waiting to pay, 2 reserved" (prototype tablesView). */
export function floorSummary(floor: Floor | undefined): string {
  const c: Record<TileState, number> = { free: 0, occ: 0, billed: 0, res: 0 }
  for (const t of allTables(floor)) c[tileState(t)]++
  return `${c.occ + c.billed} occupied, ${c.free} free, ${c.billed} waiting to pay, ${c.res} reserved`
}

/** The rail's Tables badge: tables with an order on them. */
export const occupiedCount = (floor: Floor | undefined): number =>
  allTables(floor).filter((t) => t.order).length

/** A section's "N of M in use". */
export const inUse = (tables: FloorTable[]): string =>
  `${tables.filter((t) => t.order).length} of ${tables.length} in use`

/** Whole minutes since the order opened (prototype minsAgo). */
export function minutesSince(iso: string | null, now: number): number {
  if (!iso) return 0
  return Math.max(0, Math.floor((now - Date.parse(iso)) / 60_000))
}

/** The tables merged with this one: "Merged with T8". */
export const mergedWith = (t: FloorTable): string[] => (t.order?.tables ?? []).filter((c) => c !== t.code)

/** The cart's copy of a table. */
export const tableRef = (t: FloorTable & { section: string }): TableRef => ({
  id: t.id,
  code: t.code,
  section: t.section,
  seats: t.seats,
  shape: t.shape,
})

/** The tables of an order, as the cart keeps them, from their ids (primary first). */
export function tableRefs(floor: Floor | undefined, ids: string[]): TableRef[] {
  const byId = new Map(allTables(floor).map((t) => [t.id, t]))
  return ids.flatMap((id) => {
    const t = byId.get(id)
    return t ? [tableRef(t)] : []
  })
}

/** "T7 + T8": the cart title, the toasts. */
export const tableCodes = (tables: Array<Pick<TableRef, 'code'>>): string =>
  tables.map((t) => t.code).join(' + ')

/** The context bar's note: "Indoor, U-shape (curved) table, 6 seats, opened 10:05". */
export function contextNote(tables: TableRef[], opened: string): string {
  const first = tables[0]
  if (!first) return ''
  const seats = tables.reduce((n, t) => n + t.seats, 0)
  return `${first.section}, ${shapeNames(tables)} table${tables.length > 1 ? 's, merged' : ''}, ${seats} seats, opened ${opened}`
}

/** "Table T4 opened: U-shape (curved) table, 6 seats. Order A-0120." (prototype seat). */
export const seatedMessage = (t: TableRef, number: string): string =>
  `Table ${t.code} opened: ${shapeOf(t.shape).label} table, ${t.seats} seats. Order ${number}.`

/**
 * Merge tables: a tap selects or deselects a table; a table of a merged order brings all of
 * its tables (prototype table action, merge branch). Codes stay in tap order.
 */
export function toggleMergeSelection(sel: string[], t: FloorTable): string[] {
  if (sel.includes(t.code)) return sel.filter((c) => c !== t.code)
  const add = t.order ? t.order.tables : [t.code]
  return [...sel, ...add.filter((c) => !sel.includes(c))]
}

/**
 * Move items: where the items can go (prototype moveItemsHTML): every other table, free or
 * occupied ("adds to its bill"). "T4, Indoor, U-shape (curved), 6 seats, free".
 */
export function moveDestinations(
  floor: Floor | undefined,
  from: string[],
): Array<{ id: string; code: string; text: string }> {
  return allTables(floor)
    .filter((t) => !from.includes(t.code))
    .map((t) => ({
      id: t.id,
      code: t.code,
      text: `${t.code}, ${t.section}, ${shapeOf(t.shape).label}, ${t.seats} seats, ${t.order ? 'occupied (adds to its bill)' : 'free'}`,
    }))
}
