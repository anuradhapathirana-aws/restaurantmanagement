/*
 * The Drawer key (spec §11; prototype drawer): the drawer opens and a no-sale is logged on the shift.
 * The server pulses the drawer through the receipt printer and keeps the record.
 */
import { failed } from '@/features/billing/modal'
import { toast } from '@/stores/toast'
import { openDrawer } from './api'

export async function drawerKey(short: string): Promise<void> {
  try {
    await openDrawer()
    toast(`Cash drawer opened. No-sale logged for ${short}.`)
  } catch (error) {
    failed(error)
  }
}
