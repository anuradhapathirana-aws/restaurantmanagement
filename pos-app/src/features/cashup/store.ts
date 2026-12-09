/*
 * The drawer count in progress (spec §11, F11 D6). Kept in the terminal database for the shift it
 * belongs to, so a restart or a Lock keeps it; sent to the server only on Close shift, then cleared.
 * A saved count of another shift (already closed) is dropped.
 */
import { create } from 'zustand'
import { terminalDb } from '@/lib/db'
import { emptyCount, type CountState } from './count'

interface Saved extends CountState {
  shiftId: string
}

interface CountStore extends CountState {
  /** The shift this count is for; null until loaded. */
  shiftId: string | null
}

export const useCount = create<CountStore>(() => ({ shiftId: null, counts: {}, sel: '', buf: '' }))

const KEY = 'count'

/* Writes go one after another, so an older count never lands after a newer one. */
let writing: Promise<void> = Promise.resolve()
function persist(saved: Saved): void {
  writing = writing
    .then(() => terminalDb().put('cashup', KEY, saved))
    .catch(() => {
      /* The database refused (storage full): counting still works; the next change tries again. */
    })
}

/** Loads the saved count of this shift, or starts a new one (the cash-up screen calls it). */
export async function loadCount(shiftId: string, denominations: string[]): Promise<void> {
  if (useCount.getState().shiftId === shiftId) return
  const saved = await terminalDb()
    .get<Saved>('cashup', KEY)
    .catch(() => undefined)
  const fresh = emptyCount(denominations)
  const state =
    saved && saved.shiftId === shiftId
      ? { counts: saved.counts, sel: denominations.includes(saved.sel) ? saved.sel : fresh.sel, buf: '' }
      : fresh
  useCount.setState({ shiftId, ...state })
}

/** Applies one counting step and saves the result. */
export function updateCount(change: (state: CountState) => CountState): void {
  const { shiftId, ...state } = useCount.getState()
  if (shiftId === null) return
  const next = change(state)
  useCount.setState(next)
  persist({ shiftId, ...next })
}

/** After Close shift: the count is on the Z report now. */
export function clearSavedCount(): void {
  useCount.setState({ shiftId: null, counts: {}, sel: '', buf: '' })
  writing = writing
    .then(() => terminalDb().remove('cashup', KEY))
    .catch(() => {
      /* Dropped on the next load anyway: the shift id no longer matches. */
    })
}
