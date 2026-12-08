/*
 * F5 Send to kitchen & bar (spec §5; prototype send, view-tickets, reprint), against a mocked
 * server that makes one ticket per station. Light and dark.
 */
import type { Page } from '@playwright/test'
import { expect, MENU, pairTerminal, signInAs, test } from './fixtures'

const cart = (page: Page) => page.locator('#cart')
const toasts = (page: Page) => page.locator('#toasts .toast')
const tile = (page: Page, name: string) =>
  page.locator('.item', { has: page.locator('.item-name', { hasText: name }) })
const dialog = (page: Page) => page.getByRole('dialog')

interface SendBodyLine {
  id: string
  menu_item_id: string
  quantity: number
}

/** POST orders/send, GET orders/{id}/tickets and POST orders/{id}/reprint, one ticket per station. */
async function mockKitchen(page: Page) {
  const calls = { send: [] as Array<{ key: string | undefined; body: unknown }>, reprints: 0 }
  let papers: object[] = []
  await page.route('**/api/orders/send', async (route) => {
    const body = route.request().postDataJSON() as { order_id: string; lines: SendBodyLine[] }
    calls.send.push({ key: route.request().headers()['idempotency-key'], body })
    const byStation = new Map<string, SendBodyLine[]>()
    for (const l of body.lines) {
      const item = MENU.items.find((i) => i.id === l.menu_item_id)
      if (!item?.station_id) continue
      byStation.set(item.station_id, [...(byStation.get(item.station_id) ?? []), l])
    }
    const lines: Array<{ id: string; kind: string; status: string; ticket: string | null }> = []
    papers = [...byStation].map(([stationId, ls]) => {
      const station = MENU.stations.find((s) => s.id === stationId)!
      const number = `${station.code === 'bar' ? 'BOT' : 'KOT'}-0001`
      for (const l of ls) lines.push({ id: l.id, kind: 'item', status: 'sent', ticket: number })
      return {
        id: `T-${station.code}`,
        number,
        station: station.name,
        title: station.code === 'bar' ? 'BAR ORDER TICKET' : 'KITCHEN ORDER TICKET',
        is_void: false,
        is_copy: false,
        label: 'Takeaway',
        section: null,
        type_label: 'Takeaway',
        guests: 0,
        order_number: 'A-0119',
        terminal: 'POS-01',
        staff: 'Nimali',
        date: '06/12/2026',
        time: '12:00',
        lines: ls.map((l) => ({
          quantity: l.quantity,
          name: MENU.items.find((i) => i.id === l.menu_item_id)!.name,
          options: [],
          note: null,
        })),
        order_note: null,
        item_count: ls.reduce((n, l) => n + l.quantity, 0),
        printer: { name: `${station.name} printer`, address: station.code === 'bar' ? '192.168.1.52' : '192.168.1.51' },
      }
    })
    await route.fulfill({
      json: {
        data: {
          order: {
            id: body.order_id,
            number: 'A-0119',
            label: 'Takeaway',
            order_type: 'takeaway',
            status: 'open',
            guests: 0,
            subtotal: '0.00',
            discount_amount: '0.00',
            service_amount: '0.00',
            tax_amount: '0.00',
            total: '0.00',
            balance_due: '0.00',
          },
          lines,
          tickets: papers,
        },
      },
    })
  })
  await page.route('**/api/orders/*/tickets', (route) => route.fulfill({ json: { data: papers } }))
  await page.route('**/api/orders/*/reprint', async (route) => {
    calls.reprints += 1
    await route.fulfill({ json: { data: papers } })
  })
  return calls
}

test('Send: toast, View tickets and Reprint', async ({ page, errors: _errors }) => {
  await pairTerminal(page)
  const calls = await mockKitchen(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await page.getByRole('tab', { name: 'Takeaway' }).click()

  const send = cart(page).getByRole('button', { name: /Send to kitchen/ })
  await expect(send).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Reprint' })).toBeDisabled()

  await tile(page, 'Egg Hoppers (2)').click()
  await tile(page, 'Lion Lager (625 ml)').click()
  await expect(send).toBeEnabled()
  await send.click()

  await expect(toasts(page).last()).toContainText('Sent: KOT-0001 to the kitchen, BOT-0001 to the bar.')
  expect(calls.send).toHaveLength(1)
  expect(calls.send[0]!.key).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
  expect((calls.send[0]!.body as { lines: unknown[] }).lines).toHaveLength(2)
  expect(JSON.stringify(calls.send[0]!.body)).not.toContain('price')

  // The cart: the order number, each line's ticket, nothing left to send.
  await expect(cart(page)).toContainText('A-0119')
  await expect(cart(page)).toContainText('KOT-0001')
  await expect(cart(page)).toContainText('BOT-0001')
  await expect(send).toBeDisabled()

  await toasts(page).last().getByRole('button', { name: 'View tickets' }).click()
  await expect(dialog(page)).toContainText('Tickets sent')
  await expect(dialog(page)).toContainText(
    'Printed over the local network and shown on the kitchen and bar screens.',
  )
  await expect(dialog(page)).toContainText('KITCHEN ORDER TICKET')
  await expect(dialog(page)).toContainText('1 x Lion Lager (625 ml)')
  await expect(dialog(page)).toContainText('Printed on Bar printer, 192.168.1.52')
  await dialog(page).getByRole('button', { name: 'Done' }).click()
  await expect(dialog(page)).toHaveCount(0)

  const reprint = page.getByRole('button', { name: 'Reprint' })
  await expect(reprint).toBeEnabled()
  await reprint.click()
  await expect(dialog(page)).toContainText('Reprint tickets')
  await expect(dialog(page)).toContainText('2 tickets for Takeaway A-0119. Reprints are marked COPY and logged.')
  await dialog(page).getByRole('button', { name: 'Reprint all' }).click()
  await expect(toasts(page).last()).toHaveText('Copies sent to the kitchen and bar printers.')
  expect(calls.reprints).toBe(1)
})

test('Send while the server is down keeps the order on the terminal', async ({ page }) => {
  await pairTerminal(page)
  await page.route('**/api/orders/send', (route) => route.abort('connectionrefused'))
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await page.getByRole('tab', { name: 'Takeaway' }).click()
  await tile(page, 'Egg Hoppers (2)').click()
  await cart(page).getByRole('button', { name: /Send to kitchen/ }).click()

  await expect(toasts(page).last()).toHaveText(
    "Can't reach the hotel server. The order is saved on this terminal and will be sent when it's back.",
  )
  await expect(cart(page).locator('.line')).toHaveCount(1)
})
