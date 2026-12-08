/*
 * View tickets and Reprint (spec §5; prototype view-tickets, reprint, reprint-do).
 */
import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useNavigate } from 'react-router'
import { Dialog } from '@/components/pos'
import { TicketSlip } from '@/features/kitchen/components/TicketSlip'
import type { TicketPaper } from '@/features/kitchen/types'
import { api, ApiError } from '@/lib/api'
import { toast } from '@/stores/toast'
import { ticketsSubtitle } from '../send'

export function ViewTicketsDialog({
  tickets,
  kdsOn,
  onClose,
}: {
  tickets: TicketPaper[]
  kdsOn: boolean
  onClose: () => void
}) {
  const navigate = useNavigate()
  const first = tickets[0]
  return (
    <Dialog
      title="Tickets sent"
      sub={ticketsSubtitle(tickets, kdsOn)}
      size="wide"
      onClose={onClose}
      footer={
        <>
          {kdsOn && first ? (
            <button
              type="button"
              className="btn"
              onClick={() => {
                onClose()
                void navigate(`/kitchen?station=${encodeURIComponent(first.station.toLowerCase())}`)
              }}
            >
              Open the {first.station.toLowerCase()} screen
            </button>
          ) : (
            <span className="spacer" />
          )}
          <button type="button" className="btn primary" onClick={onClose}>
            Done
          </button>
        </>
      }
    >
      <div className="tickets">
        {tickets.map((t) => (
          <TicketSlip key={t.id} ticket={t} />
        ))}
      </div>
    </Dialog>
  )
}

export function ReprintDialog({ orderId, label, onClose }: { orderId: string; label: string; onClose: () => void }) {
  const [busy, setBusy] = useState(false)
  const query = useQuery({
    queryKey: ['orders', orderId, 'tickets'],
    queryFn: async ({ signal }) => (await api<{ data: TicketPaper[] }>(`orders/${orderId}/tickets`, { signal }))?.data ?? [],
    retry: false,
    staleTime: 0,
  })
  const tickets = query.data ?? []
  const n = tickets.length

  const reprint = async () => {
    setBusy(true)
    try {
      await api(`orders/${orderId}/reprint`, { method: 'POST', body: {} })
      onClose()
      toast('Copies sent to the kitchen and bar printers.')
    } catch (error) {
      toast(error instanceof ApiError ? error.message : "Can't reach the hotel server.")
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog
      title="Reprint tickets"
      sub={`${n} ticket${n === 1 ? '' : 's'} for ${label}. Reprints are marked COPY and logged.`}
      size="wide"
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            Cancel
          </button>
          <button type="button" className="btn primary" disabled={!n || busy} onClick={() => void reprint()}>
            Reprint all
          </button>
        </>
      }
    >
      <div className="tickets">
        {query.isError ? (
          <div className="empty">{query.error instanceof ApiError ? query.error.message : "Can't reach the hotel server."}</div>
        ) : (
          tickets.map((t) => <TicketSlip key={t.id} ticket={t} />)
        )}
      </div>
    </Dialog>
  )
}
