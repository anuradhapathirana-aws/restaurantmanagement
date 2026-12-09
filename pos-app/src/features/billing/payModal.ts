/**
 * Which F10 dialog is open: Take payment, Payment complete, Bill printed, Split the bill. Kept
 * apart from F9's dialogs and mounted in the shell, so "Bill printed" stays open when the cart
 * moves to the floor plan (orders.after_bill = tables), as in the prototype.
 */
import { create } from 'zustand'
import type { SplitPart } from './split'
import type { BillPaper } from './types'

export type PayModal =
  | {
      kind: 'pay'
      orderId: string
      /** "Table T2": the dialog's subtitle and the paid toast. */
      label: string
      /** The split part this payment is for, or null for the whole bill. */
      part: SplitPart | null
      /** What the dialog asks for: the bill's balance, or the part's amount. */
      due: string
    }
  | { kind: 'paid'; sub: string; paper: BillPaper; allPaid: boolean }
  | { kind: 'bill'; orderId: string; label: string; sub: string; paper: BillPaper; due: string }
  | { kind: 'split'; orderId: string; label: string; total: string }
  | null

export const usePayModal = create<{ modal: PayModal }>(() => ({ modal: null }))
export const showPay = (modal: PayModal): void => usePayModal.setState({ modal })
export const closePay = (): void => showPay(null)
