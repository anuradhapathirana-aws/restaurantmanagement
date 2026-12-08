/*
 * F5 kitchen and bar display (spec §5; prototype kitchenView, kdsCard, kds-next), on the
 * rail's Kitchen and on a KDS device (/kds), against a mocked board. Light and dark.
 */
import type { Page } from '@playwright/test'
import { expect, pairTerminal, signInAs, test } from './fixtures'

const toasts = (page: Page) => page.locator('#toasts .toast')
const column = (page: Page, title: string) => page.locator('.board .col', { has: page.locator('h2', { hasText: title }) })
const card = (page: Page, no: string) => page.locator(`.kt[data-ticket="${no}"]`)

const minutesAgo = (m: number) => new Date(Date.now() - m * 60_000 - 5_000).toISOString()

function ticket(number: string, station: string, minutes: number, extra: object = {}) {
  return {
    id: `T-${number}`,
    number,
    station_id: station,
    status: 'new',
    is_void: false,
    sent_at: minutesAgo(minutes),
    label: 'Table T2',
    type_label: 'Dine-in',
    guests: 3,
    lines: [
      { quantity: 2, name: 'Chicken Kottu', options: ['Chicken', 'Hot'], note: 'no onions' },
      { quantity: 1, name: 'Egg Hoppers (2)', options: [], note: null },
    ],
    ...extra,
  }
}

/** GET kds/tickets and POST kds/tickets/{id}/advance, keeping the board like the server. */
async function mockBoard(page: Page) {
  const board = {
    stations: [
      { id: 'K', code: 'kitchen', name: 'Kitchen', printer: { name: 'Kitchen printer', address: '192.168.1.51' } },
      { id: 'B', code: 'bar', name: 'Bar', printer: { name: 'Bar printer', address: '192.168.1.52' } },
    ],
    tickets: [
      ticket('KOT-0038', 'K', 2),
      ticket('KOT-0036', 'K', 11, { status: 'preparing' }),
      ticket('KOT-0031', 'K', 17, { status: 'preparing' }),
      ticket('KOT-0037', 'K', 4, { is_void: true, lines: [{ quantity: 1, name: 'Devilled Chicken', options: [], note: null }] }),
      ticket('BOT-0015', 'B', 1, { lines: [{ quantity: 2, name: 'Lion Lager (625 ml)', options: [], note: null }] }),
    ] as Array<ReturnType<typeof ticket>>,
  }
  const steps: Array<{ id: string; from: string }> = []
  await page.route('**/api/kds/tickets', (route) => route.fulfill({ json: { data: board } }))
  await page.route('**/api/kds/tickets/*/advance', async (route) => {
    const id = route.request().url().split('/').at(-2)!
    const { from } = route.request().postDataJSON() as { from: string }
    steps.push({ id, from })
    const t = board.tickets.find((x) => x.id === id)!
    const next = t.is_void ? 'acknowledged' : { new: 'preparing', preparing: 'ready', ready: 'served' }[from]!
    if (['served', 'acknowledged'].includes(next)) board.tickets = board.tickets.filter((x) => x.id !== id)
    else t.status = next
    await route.fulfill({ json: { data: { ...t, status: next } } })
  })
  return steps
}

test('rail → Kitchen: columns, ages, Start preparing → Mark ready → Served, switch to Bar', async ({
  page,
  errors: _errors,
}) => {
  await pairTerminal(page)
  const steps = await mockBoard(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')

  // The rail's badge: every open ticket, kitchen and bar.
  await expect(page.locator('.rail .rbtn', { hasText: 'Kitchen' }).locator('.badge')).toHaveText('5')
  await page.locator('.rail .rbtn', { hasText: 'Kitchen' }).click()

  await expect(page.locator('.kds-view h1')).toHaveText('Kitchen display')
  await expect(page.locator('.kds-view .ttl p')).toHaveText(
    'Tickets appear as soon as they are sent. A copy prints on the kitchen printer.',
  )
  await expect(page.getByRole('tab', { name: 'Kitchen 4' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.getByRole('tab', { name: 'Bar 1' })).toBeVisible()
  await expect(page.locator('.pchip')).toHaveText(['Kitchen printer 192.168.1.51', 'Bar printer 192.168.1.52'])

  // Columns, oldest first; amber from 10 min, red from 15; a void card.
  await expect(column(page, 'New').locator('h2 span')).toHaveText('2')
  await expect(column(page, 'Preparing').locator('.kno')).toHaveText(['KOT-0036', 'KOT-0031'])
  await expect(column(page, 'Ready to serve').locator('.empty')).toHaveText('Nothing waiting to be served right now.')
  await expect(card(page, 'KOT-0036')).toHaveClass(/warn/)
  await expect(card(page, 'KOT-0031')).toHaveClass(/late/)
  await expect(card(page, 'KOT-0031').locator('.kage')).toHaveText('17 min')
  await expect(card(page, 'KOT-0037')).toHaveClass(/void/)
  await expect(card(page, 'KOT-0037')).toContainText('*** VOID ***')
  await expect(card(page, 'KOT-0038').locator('.ksrc')).toHaveText('Table T2, Dine-in, 3 guests')
  await expect(card(page, 'KOT-0038').locator('li').first()).toHaveText('2×Chicken KottuChicken, Hot“no onions”')

  const kot = card(page, 'KOT-0038')
  await kot.getByRole('button', { name: 'Start preparing' }).click()
  await expect(column(page, 'Preparing').locator('.kno')).toContainText(['KOT-0038'])
  await kot.getByRole('button', { name: 'Mark ready' }).click()
  await expect(toasts(page).last()).toHaveText('KOT-0038 is ready for Table T2.')
  await expect(column(page, 'Ready to serve').locator('.kno')).toHaveText(['KOT-0038'])
  await kot.getByRole('button', { name: 'Served' }).click()
  await expect(kot).toHaveCount(0)
  await card(page, 'KOT-0037').getByRole('button', { name: 'Acknowledge' }).click()
  await expect(card(page, 'KOT-0037')).toHaveCount(0)
  expect(steps.map((s) => `${s.id}:${s.from}`)).toEqual([
    'T-KOT-0038:new',
    'T-KOT-0038:preparing',
    'T-KOT-0038:ready',
    'T-KOT-0037:new',
  ])

  await page.getByRole('tab', { name: /^Bar/ }).click()
  await expect(page).toHaveURL(/station=bar/)
  await expect(page.locator('.kds-view h1')).toHaveText('Bar display')
  await expect(column(page, 'New').locator('.kno')).toHaveText(['BOT-0015'])
})

test('a step another screen already took says so and puts the board right', async ({ page }) => {
  await pairTerminal(page)
  await mockBoard(page)
  await page.route('**/api/kds/tickets/*/advance', (route) =>
    route.fulfill({
      status: 422,
      json: {
        message: 'This ticket was already moved on another screen.',
        errors: { status: ['This ticket was already moved on another screen.'] },
      },
    }),
  )
  await page.goto('/kds?station=kitchen')

  await card(page, 'KOT-0038').getByRole('button', { name: 'Start preparing' }).click()
  await expect(toasts(page).last()).toHaveText('This ticket was already moved on another screen.')
  await expect(column(page, 'New').locator('.kno')).toContainText(['KOT-0038'])
})

test('a KDS device opens its station with no rail and no sign-in', async ({ page, errors: _errors }) => {
  await pairTerminal(page)
  await mockBoard(page)
  await page.goto('/kds?station=bar')

  await expect(page.locator('.kds-view h1')).toHaveText('Bar display')
  await expect(page.locator('.rail')).toHaveCount(0)
  await expect(page.locator('.staff-tile')).toHaveCount(0)
  await expect(column(page, 'New').locator('.kno')).toHaveText(['BOT-0015'])

  // 1366×768: no page scroll.
  await page.setViewportSize({ width: 1366, height: 768 })
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= 1366)).toBe(true)
})
