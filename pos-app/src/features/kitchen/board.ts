/*
 * The kitchen and bar display's rules (spec §5; prototype kitchenView, kdsCard, kds-next),
 * with no screen: which station, the columns, a card's age colour and its one button.
 */
export type TicketStatus = 'new' | 'preparing' | 'ready'

export interface KdsStation {
  id: string
  code: string
  name: string
  printer: { name: string; address: string } | null
}

export interface KdsTicket {
  id: string
  number: string
  station_id: string
  status: TicketStatus
  is_void: boolean
  sent_at: string
  label: string
  type_label: string
  guests: number
  lines: Array<{ quantity: number; name: string; options: string[]; note: string | null }>
}

export interface KdsBoard {
  stations: KdsStation[]
  tickets: KdsTicket[]
}

export const COLUMNS: ReadonlyArray<{ status: TicketStatus; title: string; empty: string }> = [
  { status: 'new', title: 'New', empty: 'Nothing new right now.' },
  { status: 'preparing', title: 'Preparing', empty: 'Nothing cooking right now.' },
  { status: 'ready', title: 'Ready to serve', empty: 'Nothing waiting to be served right now.' },
]

/** The station asked for (?station=bar), else the first one. */
export const pickStation = (board: KdsBoard, code: string | null): KdsStation | undefined =>
  board.stations.find((s) => s.code === code) ?? board.stations[0]

/** "Kitchen display" / "Bar display". */
export const displayTitle = (station: KdsStation): string => `${station.name} display`

export function displaySubtitle(station: KdsStation): string {
  const first = 'Tickets appear as soon as they are sent.'
  return station.printer ? `${first} A copy prints on the ${station.printer.name.toLowerCase()}.` : first
}

/** Whole minutes since the ticket was sent. */
export const ageMinutes = (sentAt: string, now: number): number =>
  Math.max(0, Math.floor((now - Date.parse(sentAt)) / 60_000))

/** The card's colour: a void is red; then amber from kitchen.ticket_warn_minutes, red from ticket_late_minutes. */
export function ageClass(ticket: KdsTicket, minutes: number, warn: number, late: number): '' | 'warn' | 'late' | 'void' {
  if (ticket.is_void) return 'void'
  if (minutes >= late) return 'late'
  if (minutes >= warn) return 'warn'
  return ''
}

/** The card's one button. */
export function nextLabel(ticket: KdsTicket): string {
  if (ticket.is_void) return 'Acknowledge'
  return { new: 'Start preparing', preparing: 'Mark ready', ready: 'Served' }[ticket.status]
}

/** What the button does: the next column, or off the board (null). */
export function nextStatus(ticket: KdsTicket): TicketStatus | null {
  if (ticket.is_void) return null
  return ({ new: 'preparing', preparing: 'ready', ready: null } as const)[ticket.status]
}

/** The board after a tap, before the server answers (taps never wait on the network). */
export function advanced(board: KdsBoard, id: string): KdsBoard {
  const tickets: KdsTicket[] = []
  for (const t of board.tickets) {
    if (t.id !== id) tickets.push(t)
    else {
      const next = nextStatus(t)
      if (next) tickets.push({ ...t, status: next })
    }
  }
  return { ...board, tickets }
}

/** Open tickets of one station (the switch's count). */
export const openAt = (board: KdsBoard, stationId: string): KdsTicket[] =>
  board.tickets.filter((t) => t.station_id === stationId)
