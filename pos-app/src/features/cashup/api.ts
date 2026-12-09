/*
 * Cash-up's server calls (spec §11). The summary is read fresh each time the screen opens (payments,
 * advances and voids change it on other screens). X report, Close shift and the Drawer key are
 * writes; each carries an Idempotency-Key, and Close shift keeps one key per attempt so a retry after
 * a lost answer gets the first Z report back (F11, owner 9 Dec 2026).
 */
import { useQuery } from '@tanstack/react-query'
import { api, ApiError } from '@/lib/api'
import type { Cashup, ReportPaper } from './types'

export const CASHUP_KEY = ['cashup'] as const

export function useCashup() {
  return useQuery({
    queryKey: CASHUP_KEY,
    queryFn: async ({ signal }) =>
      (await api<{ data: Cashup }>('cashup', { signal }))?.data ?? { shift: null, summary: null },
    staleTime: 0,
    refetchOnMount: 'always',
  })
}

async function post<T>(path: string, body: object, idempotencyKey?: string): Promise<T> {
  const response = await api<{ data: T }>(path, { method: 'POST', body, idempotencyKey })
  if (!response) throw new ApiError('http', 204, 'The server did not answer.')
  return response.data
}

/** POST cashup/x-report: the X paper; the shift stays open. */
export const printXReport = async (): Promise<ReportPaper> =>
  (await post<{ paper: ReportPaper }>('cashup/x-report', {})).paper

/** POST cashup/close: the Z number and paper. The key is the attempt's, the same on a retry. */
export const closeShift = (
  counts: Array<{ denomination: string; quantity: number }>,
  approvalId: string,
  idempotencyKey: string,
): Promise<{ number: string; paper: ReportPaper }> =>
  post('cashup/close', { counts, approval_id: approvalId }, idempotencyKey)

/** POST drawer/open: the drawer pulses and a no-sale is logged. */
export const openDrawer = (): Promise<{ id: string; kind: string }> => post('drawer/open', {})
