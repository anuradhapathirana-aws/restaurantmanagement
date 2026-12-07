/* Rail clock text (spec §0.4): HH:MM, 24-hour by default (locale.time_format). */
export const CLOCK_MS = 15_000

export function formatClock(date: Date, format: string): string {
  return format === '12h'
    ? date.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
    : date.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
}
