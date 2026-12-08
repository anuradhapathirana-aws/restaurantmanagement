/** A KOT/BOT slip as the server gives it (Kitchen\Support\TicketPaper; spec §5, prototype paperTicket). */
export interface TicketPaper {
  id: string
  number: string
  station: string
  title: string
  is_void: boolean
  is_copy: boolean
  label: string
  section: string | null
  type_label: string
  guests: number
  order_number: string
  terminal: string
  staff: string
  date: string
  time: string
  lines: Array<{ quantity: number; name: string; options: string[]; note: string | null }>
  order_note: string | null
  item_count: number
  printer: { name: string; address: string } | null
}
