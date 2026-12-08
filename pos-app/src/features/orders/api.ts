/*
 * Server calls of the order screen. Taking an order never waits for the server (performance
 * rules); the saved-guest lookup only adds a hint when the hotel server answers (spec §3.1).
 */
import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api } from '@/lib/api'
import { normalizePhone } from './guest'

export interface SavedGuest {
  name: string
  address: string | null
}

/** How long typing must pause before the lookup runs (plan D2). */
export const LOOKUP_DELAY_MS = 400

/**
 * The saved guest with exactly this phone number, or null. The number goes in the server's own
 * form ("+94771234567"), so a foreign number keeps its code. Never retried: it is only a hint.
 */
export function useSavedGuestLookup(phone: string, countryCode: number, enabled: boolean): SavedGuest | null {
  const digits = enabled ? normalizePhone(phone, countryCode) : ''
  const [settled, setSettled] = useState('')

  useEffect(() => {
    const timer = window.setTimeout(() => setSettled(digits), digits ? LOOKUP_DELAY_MS : 0)
    return () => window.clearTimeout(timer)
  }, [digits])

  const query = useQuery({
    queryKey: ['customers', 'lookup', settled],
    // POST: the number goes in the body, never in the address (server access logs).
    queryFn: async ({ signal }) =>
      (
        await api<{ data: SavedGuest | null }>('customers/lookup', {
          method: 'POST',
          body: { phone: settled },
          signal,
        })
      )?.data ?? null,
    enabled: settled !== '' && settled === digits,
    retry: false,
    staleTime: 60_000,
    gcTime: 5 * 60_000,
  })

  return settled !== '' && settled === digits ? (query.data ?? null) : null
}
