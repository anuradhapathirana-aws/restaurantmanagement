/*
 * What a tap on the floor plan does (prototype S.pick, S.tableMode, S.mergeSel): pick a table
 * for a new dine-in order or for Move table, or select tables to merge, or an order to move
 * items from. Local screen state only.
 */
import { create } from 'zustand'

export type Pick = { mode: 'new' } | { mode: 'move'; orderId: string; number: string }

export type TableMode = 'merge' | 'split' | null

interface PickState {
  pick: Pick | null
  mode: TableMode
  /** Merge tables: the codes tapped, in tap order. */
  mergeSel: string[]
}

export const usePick = create<PickState>(() => ({ pick: null, mode: null, mergeSel: [] }))

export const clearPick = (): void => usePick.setState({ pick: null })

/** Select table, and a dish tapped on Dine-in with no table yet. */
export const pickNewTable = (): void => usePick.setState({ pick: { mode: 'new' }, mode: null, mergeSel: [] })

/** Move table on the context bar. */
export const pickMoveTable = (orderId: string, number: string): void =>
  usePick.setState({ pick: { mode: 'move', orderId, number }, mode: null, mergeSel: [] })

/** Merge tables / Move items: the same button again ends the mode (prototype mode). */
export const toggleMode = (mode: Exclude<TableMode, null>): void =>
  usePick.setState((s) => ({ mode: s.mode === mode ? null : mode, mergeSel: [], pick: null }))

export const setMergeSelection = (mergeSel: string[]): void => usePick.setState({ mergeSel })
