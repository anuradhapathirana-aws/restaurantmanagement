/* Sign-in API shapes (backend Modules/Auth and Modules/Billing, F1). Money is a decimal string. */
import type { Role } from '@/stores/session'

export interface StaffMember {
  id: string
  name: string
  short: string
  role: Role
  role_label: string
  /** A relative signed link, or null: the tile shows initials. */
  photo_url: string | null
  /** How many digits this person's PIN has; null: security.pin_length. */
  pin_length?: number | null
  /** ISO time of the open shift this person opened, for "Cashier, on shift since 15:20". */
  on_shift_since?: string | null
}

export interface StaffList {
  staff: StaffMember[]
  /** This terminal's open shift, for the status line "Shift open since HH:MM (name)". */
  terminal_shift: { opened_at: string; opened_by: string } | null
  open_orders: number
  tables_in_use: number
}

export interface Shift {
  id: string
  terminal_id: string
  status: 'open' | 'closed'
  opened_at: string
  opened_by: { id: string; short: string }
  opening_float: string
}

export interface SignInResult {
  session: string
  user: StaffMember & { permissions: string[] }
  /** Step 3, Open a shift, comes next (cash drawer, drawer.open, no open shift). */
  needs_shift: boolean
  shift: Shift | null
}
