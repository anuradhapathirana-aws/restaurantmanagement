/*
 * The display's server data (TanStack Query): GET kds/tickets, kept live by TicketsSent and
 * TicketAdvanced (TerminalEffects invalidates KDS_KEY), and the card's button.
 */
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useCallback } from 'react'
import { api, ApiError } from '@/lib/api'
import { toast } from '@/stores/toast'
import { advanced, nextStatus, type KdsBoard, type KdsTicket } from './board'

export const KDS_KEY = ['kds', 'tickets'] as const

const EMPTY: KdsBoard = { stations: [], tickets: [] }

export function useKdsBoard(enabled = true) {
  return useQuery({
    queryKey: KDS_KEY,
    queryFn: async ({ signal }) => (await api<{ data: KdsBoard }>('kds/tickets', { signal }))?.data ?? EMPTY,
    enabled,
    // A missed broadcast is caught up within a minute.
    refetchInterval: 60_000,
  })
}

/** Moves the card at once, then tells the server; a refusal ("already moved") puts the board right. */
export function useAdvanceTicket() {
  const queryClient = useQueryClient()
  return useCallback(
    async (ticket: KdsTicket) => {
      queryClient.setQueryData<KdsBoard>(KDS_KEY, (board) => (board ? advanced(board, ticket.id) : board))
      try {
        await api(`kds/tickets/${ticket.id}/advance`, { method: 'POST', body: { from: ticket.status } })
        if (nextStatus(ticket) === 'ready') toast(`${ticket.number} is ready for ${ticket.label}.`)
      } catch (error) {
        toast(error instanceof ApiError ? error.message : "Can't reach the hotel server.")
      } finally {
        void queryClient.invalidateQueries({ queryKey: KDS_KEY })
      }
    },
    [queryClient],
  )
}
