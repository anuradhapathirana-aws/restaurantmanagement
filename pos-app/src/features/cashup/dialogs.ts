/**
 * Which cash-up paper dialog is open (kept out of the component file so fast refresh works).
 * "Shift closed" shows over the sign-in screen, so the shell renders it, not the cash-up screen.
 */
import { create } from 'zustand'
import type { ReportPaper } from './types'

export type CashupDialog = { kind: 'x'; paper: ReportPaper } | { kind: 'closed'; paper: ReportPaper } | null

export const useCashupDialog = create<{ dialog: CashupDialog }>(() => ({ dialog: null }))
export const showCashupDialog = (dialog: CashupDialog): void => useCashupDialog.setState({ dialog })
