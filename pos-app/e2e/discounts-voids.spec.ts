/*
 * F9 line edit, discounts, voids and manager approval (spec §9; prototype edit-line, discount,
 * void, remove-line → lineVoid, pinHTML), against a mocked server. Light and dark, 1366×768.
 */
import type { Page } from '@playwright/test'
import { expect, MENU, pairTerminal, signInAs, test } from './fixtures'

const cart = (page: Page) => page.locator('#cart')
const toasts = (page: Page) => page.locator('#toasts .toast')
const dialog = (page: Page) => page.getByRole('dialog')
const tile = (page: Page, name: string) =>
  page.locator('.item', { has: page.locator('.item-name', { hasText: name }) })
const fkey = (page: Page, name: string) =>
  page.getByRole('toolbar', { name: 'Order functions' }).getByRole('button', { name })
const press = async (page: Page, keys: string) => {
  for (const k of keys) await dialog(page).getByRole('button', { name: k, exact: true }).click()
}

interface Calls {
  approvals: Array<Record<string, unknown>>
  sends: Array<Record<string, unknown>>
  voids: Array<{ url: string; body: unknown; key: string | undefined }>
}

/** GET reasons, POST approvals (Ruwan's PIN 5555), POST orders/send and the void endpoints. */
async function mockBilling(page: Page): Promise<Calls> {
  const calls: Calls = { approvals: [], sends: [], voids: [] }
  await page.route('**/api/approvals', async (route) => {
    const body = route.request().postDataJSON() as Record<string, unknown>
    calls.approvals.push(body)
    if ('pin' in body && body.pin !== '5555') {
      await route.fulfill({
        status: 422,
        json: {
          message: 'That PIN is not right. Try again.',
          errors: { pin: ['That PIN is not right. Try again.'] },
        },
      })
      return
    }
    await route.fulfill({
      status: 201,
      json: {
        data: { id: `APR-${calls.approvals.length}`, reason: 'x', approved_by: { id: 'u2', name: 'Ruwan' } },
      },
    })
  })
  await page.route('**/api/orders/send', async (route) => {
    const body = route.request().postDataJSON() as {
      order_id: string
      lines: Array<{ id: string; menu_item_id: string }>
    }
    calls.sends.push(body)
    const lines = body.lines.map((l) => {
      const item = MENU.items.find((i) => i.id === l.menu_item_id)!
      const bar = MENU.stations.find((s) => s.id === item.station_id)?.code === 'bar'
      return { id: l.id, kind: 'item', status: 'sent', ticket: bar ? 'BOT-0015' : 'KOT-0038' }
    })
    await route.fulfill({
      json: {
        data: { order: { id: body.order_id, number: 'A-0119', label: 'Takeaway' }, lines, tickets: [] },
      },
    })
  })
  await page.route(/\/api\/orders\/[^/]+(\/lines\/[^/]+)?\/void$/, async (route) => {
    const url = route.request().url()
    calls.voids.push({
      url,
      body: route.request().postDataJSON(),
      key: route.request().headers()['idempotency-key'],
    })
    const tickets = url.includes('/lines/')
      ? [{ number: 'BOT-0016', station: 'Bar', is_void: true }]
      : [
          { number: 'KOT-0041', station: 'Kitchen', is_void: true },
          { number: 'BOT-0017', station: 'Bar', is_void: true },
        ]
    await route.fulfill({ json: { data: { order: { status: 'open' }, tickets, approved_by: 'Ruwan' } } })
  })
  return calls
}

test('Line edit, and an order discount above the limit approved by a manager PIN', async ({
  page,
  errors,
}) => {
  await pairTerminal(page)
  const calls = await mockBilling(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await page.getByRole('tab', { name: 'Takeaway' }).click()

  await expect(fkey(page, 'Discount')).toBeDisabled()
  await expect(fkey(page, 'Void')).toBeDisabled()
  await tile(page, 'Egg Hoppers (2)').click()

  // ✎ on an unsent line: quantity, discount within the limit, note.
  await cart(page)
    .getByRole('button', { name: /^Edit Egg Hoppers \(2\)/ })
    .click()
  await expect(dialog(page)).toContainText('Code 104')
  await press(page, '3')
  await dialog(page)
    .getByRole('button', { name: /^Discount %/ })
    .click()
  await expect(dialog(page)).toContainText('Cashiers can give up to 10%. A bigger discount needs a manager.')
  await press(page, '5')
  await dialog(page).getByLabel('Note for the kitchen').fill('no chilli')
  await dialog(page).getByRole('button', { name: 'Apply' }).click()
  await expect(dialog(page)).toHaveCount(0)
  await expect(cart(page)).toContainText('no chilli')
  expect(calls.approvals).toHaveLength(0)

  // Discount on the function bar: 25% is above 10%, so a manager approves with a PIN.
  await fkey(page, 'Discount').click()
  await expect(dialog(page)).toContainText('Discount the order')
  await press(page, '25')
  await expect(dialog(page)).toContainText(
    'This is above the cashier limit of 10%. A manager will need to approve it.',
  )
  await dialog(page).getByRole('button', { name: 'Apply discount' }).click()
  await expect(dialog(page)).toContainText('Manager approval needed')
  await expect(dialog(page)).toContainText('25% off on Takeaway is above the cashier limit of 10%.')
  await press(page, '1234')
  await expect(dialog(page).getByRole('alert')).toHaveText('That PIN is not right. Try again.')
  // The browser itself logs the wrong PIN's 422 answer; that one entry is expected, nothing else.
  expect(errors).toEqual([
    'Failed to load resource: the server responded with a status of 422 (Unprocessable Entity)',
  ])
  errors.length = 0
  await press(page, '5555')
  await expect(toasts(page).last()).toContainText('Discount applied: 25% off, approved by Ruwan. New total')
  expect(calls.approvals.at(-1)).toMatchObject({
    action: 'discount',
    reason_id: 'r-regular',
    pin: '5555',
    discount: { type: 'percent', value: '25' },
  })

  // A first Send carries the discounts and their approval.
  await cart(page)
    .getByRole('button', { name: /Send to kitchen/ })
    .click()
  await expect(cart(page)).toContainText('A-0119')
  expect(calls.sends[0]).toMatchObject({
    lines: [{ quantity: 3, discount_percent: '5', note: 'no chilli' }],
    discount: { type: 'percent', value: '25', reason_id: 'r-regular' },
    discount_approval_id: 'APR-2',
  })
})

test('Void a sent line: manager PIN, a VOID ticket at the bar', async ({ page, errors: _e }) => {
  await pairTerminal(page)
  const calls = await mockBilling(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await page.getByRole('tab', { name: 'Takeaway' }).click()
  await tile(page, 'Egg Hoppers (2)').click()
  await tile(page, 'Lion Lager (625 ml)').click()
  await cart(page)
    .getByRole('button', { name: /Send to kitchen/ })
    .click()
  await expect(cart(page)).toContainText('BOT-0015')

  await cart(page).getByRole('button', { name: 'Void Lion Lager (625 ml)' }).click()
  await expect(dialog(page)).toContainText(
    '“Lion Lager (625 ml)” was already sent on BOT-0015. Voiding it prints a VOID ticket at the bar.',
  )
  await press(page, '5555')
  await expect(toasts(page).last()).toHaveText('Void approved by Ruwan. BOT-0016 printed at the bar.')
  await expect(cart(page).locator('.line')).toHaveCount(1)
  expect(calls.approvals[0]).toMatchObject({ action: 'void_line', reason_id: 'r-changed' })
  expect(calls.voids[0]!.url).toMatch(/\/lines\/[^/]+\/void$/)
  expect(calls.voids[0]!.body).toEqual({ approval_id: 'APR-1' })
  expect(calls.voids[0]!.key).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
})

test('A signed-in manager voids an order never sent without a PIN', async ({ page, errors: _e }) => {
  await pairTerminal(page)
  const calls = await mockBilling(page)
  await page.goto('/order')
  await signInAs(page, 'Ruwan')
  await page.getByRole('tab', { name: 'Takeaway' }).click()
  await tile(page, 'Egg Hoppers (2)').click()

  await fkey(page, 'Void').click()
  await expect(dialog(page)).toContainText('Void the whole order')
  await expect(dialog(page)).toContainText('Not sent')
  await dialog(page).getByRole('button', { name: 'Entered by mistake' }).click()
  await dialog(page).getByRole('button', { name: 'Void order' }).click()
  await expect(dialog(page)).toContainText('Approve the void')
  await expect(dialog(page)).toContainText(
    'You are signed in as a manager, so you can approve this yourself.',
  )
  await dialog(page).getByRole('button', { name: 'Approve as Ruwan' }).click()

  await expect(toasts(page).last()).toHaveText('Order voided, approved by Ruwan.')
  await expect(cart(page).locator('.line')).toHaveCount(0)
  expect(calls.approvals[0]).toMatchObject({ action: 'void_order', reason_id: 'r-mistake' })
  expect(calls.approvals[0]).not.toHaveProperty('pin')
  expect(calls.approvals[0]).toHaveProperty('amount')
  expect(calls.voids).toHaveLength(0)
})
