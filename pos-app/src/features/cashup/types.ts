/* Cash-up (spec §11): what the server sends. Amounts are decimal strings. */
import type { BillPaper } from '@/features/billing/types'

export interface MethodAmount {
  code: string
  name: string
  amount: string
}

/** Backend Billing\Support\ShiftSummary. */
export interface ShiftSummary {
  drawer: 'restaurant' | 'front_desk'
  receipts: number
  sales: {
    by_method: MethodAmount[]
    cash: string
    cards: string
    other: string
    rooms: string
    total: string
  }
  advances: {
    count: number
    taken: string
    /** Cash, card and bank methods, for the front desk rows. */
    by_method: MethodAmount[]
    used: string
    refunded: string
    kept: string
    cash_net: string
  }
  opening_float: string
  expected: string
  discounts: string
  voids: { count: number; amount: string }
  open_orders: { count: number; total: string }
  rounding: string
}

export interface OpenShift {
  id: string
  terminal_id: string
  status: string
  opened_at: string
  opened_by: { id: string; short: string }
  opening_float: string
}

/** GET /api/cashup: no shift → both null ("No shift is open"). */
export interface Cashup {
  shift: OpenShift | null
  summary: ShiftSummary | null
}

/** Backend Billing\Support\ShiftReportPaper: an X or Z report as it was printed. */
export interface ReportPaper {
  kind: 'X' | 'Z'
  title: string
  number: string
  business: BillPaper['business']
  terminal: string
  staff_label: 'Cashier' | 'Receptionist'
  staff: string
  opened: string
  time_label: 'Closed' | 'Printed'
  time: string
  summary: ShiftSummary
  cash_rounding: boolean
  counted: string | null
  difference: string | null
  approved_by: string | null
}
