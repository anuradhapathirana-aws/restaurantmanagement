/* Kitchen and bar display rules (spec §5; prototype kitchenView, kdsCard, kds-next). */
import { describe, expect, it } from 'vitest'
import {
  advanced,
  ageClass,
  ageMinutes,
  displaySubtitle,
  displayTitle,
  nextLabel,
  openAt,
  pickStation,
  type KdsBoard,
  type KdsTicket,
} from './board'

const ticket = (id: string, extra: Partial<KdsTicket> = {}): KdsTicket => ({
  id,
  number: `KOT-${id}`,
  station_id: 'k',
  status: 'new',
  is_void: false,
  sent_at: '2026-12-08T12:00:00Z',
  label: 'Table T2',
  type_label: 'Dine-in',
  guests: 3,
  lines: [],
  ...extra,
})

const board: KdsBoard = {
  stations: [
    { id: 'k', code: 'kitchen', name: 'Kitchen', printer: { name: 'Kitchen printer', address: '192.168.1.51' } },
    { id: 'b', code: 'bar', name: 'Bar', printer: null },
  ],
  tickets: [ticket('1'), ticket('2', { status: 'ready' }), ticket('3', { station_id: 'b' })],
}

describe('kitchen display', () => {
  it('opens the station asked for, else the first', () => {
    expect(pickStation(board, 'bar')?.id).toBe('b')
    expect(pickStation(board, null)?.id).toBe('k')
    expect(pickStation(board, 'pastry')?.id).toBe('k')
  })

  it('titles the screen after its station and its printer', () => {
    const [kitchen, bar] = board.stations
    expect(displayTitle(kitchen!)).toBe('Kitchen display')
    expect(displaySubtitle(kitchen!)).toBe(
      'Tickets appear as soon as they are sent. A copy prints on the kitchen printer.',
    )
    expect(displaySubtitle(bar!)).toBe('Tickets appear as soon as they are sent.')
  })

  it('counts open tickets per station', () => {
    expect(openAt(board, 'k')).toHaveLength(2)
    expect(openAt(board, 'b')).toHaveLength(1)
  })

  it('turns amber from the warn minutes and red from the late minutes', () => {
    const sent = Date.parse('2026-12-08T12:00:00Z')
    const t = ticket('1')
    expect(ageMinutes(t.sent_at, sent + 9 * 60_000 + 59_000)).toBe(9)
    expect(ageClass(t, 9, 10, 15)).toBe('')
    expect(ageClass(t, 10, 10, 15)).toBe('warn')
    expect(ageClass(t, 15, 10, 15)).toBe('late')
    expect(ageClass({ ...t, is_void: true }, 0, 10, 15)).toBe('void')
    expect(ageMinutes(t.sent_at, sent - 30_000)).toBe(0)
  })

  it('has one button: Start preparing → Mark ready → Served, Acknowledge for a void', () => {
    expect(nextLabel(ticket('1'))).toBe('Start preparing')
    expect(nextLabel(ticket('1', { status: 'preparing' }))).toBe('Mark ready')
    expect(nextLabel(ticket('1', { status: 'ready' }))).toBe('Served')
    expect(nextLabel(ticket('1', { is_void: true }))).toBe('Acknowledge')
  })

  it('moves the card at once; Served and Acknowledge take it off the board', () => {
    expect(advanced(board, '1').tickets.find((t) => t.id === '1')?.status).toBe('preparing')
    expect(advanced(board, '2').tickets.map((t) => t.id)).toEqual(['1', '3'])
    const voided = { ...board, tickets: [ticket('9', { is_void: true })] }
    expect(advanced(voided, '9').tickets).toEqual([])
  })
})
