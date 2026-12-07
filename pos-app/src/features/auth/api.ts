/*
 * Sign-in calls (spec §1). The staff list is server data (TanStack Query); the PIN is
 * sent once and never kept anywhere on the terminal.
 */
import { useQuery } from '@tanstack/react-query'
import { api, ApiError } from '@/lib/api'
import type { Shift, SignInResult, StaffList } from './types'

export const staffListKey = ['auth', 'staff'] as const

export function useStaffList() {
  return useQuery({
    queryKey: staffListKey,
    queryFn: async () => (await api<{ data: StaffList }>('auth/staff'))?.data ?? null,
    // New staff, photos and shifts show without a reload; the screen may stay up all day.
    refetchInterval: 60_000,
    staleTime: 10_000,
    // Back from a screen (Lock, a shift opened): show who is on shift now, not the old list.
    refetchOnMount: 'always',
  })
}

export async function signInWithPin(userId: string, pin: string): Promise<SignInResult> {
  const response = await api<{ data: SignInResult }>('auth/pin', {
    method: 'POST',
    body: { user_id: userId, pin },
  })
  if (!response) throw new ApiError('http', 204, 'The server did not answer the sign-in.')
  return response.data
}

/** Opens a shift with the opening float, in whole rupees as a decimal string ("10000"). */
export async function openShift(openingFloat: string, idempotencyKey: string): Promise<Shift> {
  const response = await api<{ data: Shift }>('shifts', {
    method: 'POST',
    body: { opening_float: openingFloat },
    idempotencyKey,
  })
  if (!response) throw new ApiError('http', 204, 'The server did not answer.')
  return response.data
}

/** The server's message for the field, else its general message (422 / 423 validation answers). */
export function fieldError(error: unknown, field: string): string {
  if (!(error instanceof ApiError)) return "Can't reach the hotel server."
  const body = error.body as { errors?: Record<string, string[]> } | null
  return body?.errors?.[field]?.[0] ?? error.message
}
