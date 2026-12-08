/*
 * A KOT/BOT slip on screen (spec §5; prototype paperTicket): the same lines the printer
 * prints, in the paper look (PaperSlip).
 */
import { PaperLine, PaperMod, PaperRule, PaperSlip } from '@/components/pos'
import type { TicketPaper } from '../types'

export function TicketSlip({ ticket }: { ticket: TicketPaper }) {
  const printedTo = ticket.printer ? `Printed on ${ticket.printer.name}, ${ticket.printer.address}` : undefined
  return (
    <PaperSlip printedTo={printedTo}>
      <PaperLine>{ticket.title}</PaperLine>
      <PaperLine big>{ticket.number}</PaperLine>
      {ticket.is_void ? <div className="p-void">*** VOID ***</div> : null}
      <PaperRule />
      <div>
        {ticket.label}
        {ticket.section ? ` (${ticket.section})` : ''}
      </div>
      <div>
        {ticket.type_label}
        {ticket.guests ? `, guests: ${ticket.guests}` : ''}
      </div>
      <div>
        Order {ticket.order_number}, {ticket.terminal}, {ticket.staff}
      </div>
      <div>
        {ticket.date} {ticket.time}
      </div>
      <PaperRule />
      {ticket.lines.map((l, i) => (
        <div key={i}>
          <div>
            <b>
              {l.quantity} x {l.name}
            </b>
          </div>
          {l.options.map((o) => (
            <PaperMod key={o}>- {o}</PaperMod>
          ))}
          {l.note ? <PaperMod>* {l.note}</PaperMod> : null}
        </div>
      ))}
      {ticket.order_note ? (
        <>
          <PaperRule />
          <div>
            <b>NOTE:</b> {ticket.order_note}
          </div>
        </>
      ) : null}
      <PaperRule />
      <PaperLine>{ticket.item_count} item(s)</PaperLine>
    </PaperSlip>
  )
}
