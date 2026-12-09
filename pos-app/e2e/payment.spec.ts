/*
 * F10 payment, Print bill and split bill (spec §10; prototype pay, payHTML, tender-add, pay-done,
 * bill, split, billSplitHTML, bsplit-do, bsplit-undo, splitGuard), against a mocked server.
 * Light and dark, 1366×768.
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

/* The seeded methods (backend PaymentMethodSeeder). */
const METHODS = [
  ['cash', 'Cash', 'cash', null],
  ['visa', 'Visa', 'card', null],
  ['master', 'Mastercard', 'card', null],
  ['amex', 'AMEX', 'card', null],
  ['bank', 'Bank transfer', 'bank', 'Transfer reference'],
  ['cheque', 'Cheque', 'cheque', 'Cheque number and bank'],
  ['voucher', 'Voucher', 'voucher', 'Voucher code'],
  ['room', 'Charge to room', 'room_charge', null],
].map(([code, name, kind, reference_label]) => ({
  code,
  name,
  kind,
  reference_label,
  allows_change: kind === 'cash',
}))

interface PaymentCall {
  orderId: string
  key: string | undefined
  body: {
    amount_due: string
    part?: number
    split?: { mode: string; guests: number; assign?: Record<string, number> }
    tenders: Array<{ method: string; amount: string; reference: string | null }>
  }
}

const paper = (heading: string, total: string) => ({
  kind: 'bill',
  number: 'A-0119',
  heading,
  time: '20:14',
  date: '2026-12-08',
  label: 'Takeaway',
  guests: 0,
  staff: 'Nimali',
  terminal: 'POS-01',
  business: {
    name: 'Lavinia Bay Beach Hotel',
    legal_name: null,
    address: 'No. 1, Sample Road, Colombo',
    phone: '011 000 0000',
    tax_reg_no: null,
    header_lines: [],
    show_logo: false,
  },
  lines: [
    {
      quantity: 1,
      name: 'Egg Hoppers (2)',
      amount: '450.00',
      options: [],
      discount_percent: null,
      discount_amount: null,
    },
  ],
  subtotal: '450.00',
  item_discounts: null,
  order_discount: null,
  service: null,
  taxes: [{ label: 'VAT 18%', amount: '81.00' }],
  total,
  rounding: null,
  advance: null,
  balance: null,
  part: null,
  tenders: [],
  change: null,
  footer: 'Thank you. Come again!',
})

/**
 * GET payment-methods, POST orders/send, orders/{id}/bill and orders/{id}/payments. A payment with
 * a split saves it and marks its part paid, as the server does (F10 D3).
 */
async function mockBilling(page: Page, number = 'A-0119') {
  const payments: PaymentCall[] = []
  let receipt = 1086
  let split: {
    mode: string
    guests: number
    parts: Array<{ part: number; label: string; amount: string; paid: boolean }>
  } | null = null

  await page.route('**/api/payment-methods', (route) => route.fulfill({ json: { data: METHODS } }))
  await page.route('**/api/orders/send', async (route) => {
    const body = route.request().postDataJSON() as {
      order_id: string
      lines: Array<{ id: string; menu_item_id: string }>
    }
    const lines = body.lines.map((l) => {
      const item = MENU.items.find((i) => i.id === l.menu_item_id)!
      const bar = MENU.stations.find((s) => s.id === item.station_id)?.code === 'bar'
      return { id: l.id, kind: 'item', status: 'sent', ticket: bar ? 'BOT-0015' : 'KOT-0038' }
    })
    await route.fulfill({
      json: { data: { order: { id: body.order_id, number, label: 'Takeaway' }, lines, tickets: [] } },
    })
  })
  await page.route('**/api/orders/*/bill', async (route) => {
    const id = route.request().url().split('/').at(-2)!
    await route.fulfill({
      json: {
        data: {
          order: { id, number, status: 'bill_printed', bill_printed_at: new Date().toISOString() },
          paper: paper(`Bill, order ${number}`, '584.10'),
          printer: 'Counter printer',
        },
      },
    })
  })
  await page.route('**/api/orders/*/payments', async (route) => {
    const orderId = route.request().url().split('/').at(-2)!
    const body = route.request().postDataJSON() as PaymentCall['body']
    payments.push({ orderId, body, key: route.request().headers()['idempotency-key'] })
    const paid = body.tenders.reduce((a, t) => a + Number(t.amount), 0)
    const change = Math.max(0, paid - Number(body.amount_due)).toFixed(2)
    if (body.split) {
      split = {
        mode: body.split.mode,
        guests: body.split.guests,
        parts: Array.from({ length: body.split.guests }, (_, i) => ({
          part: i + 1,
          label: `Guest ${i + 1}`,
          amount: body.amount_due,
          paid: false,
        })),
      }
    }
    if (split && body.part) split.parts[body.part - 1]!.paid = true
    const allPaid = !split || split.parts.every((p) => p.paid)
    receipt += 1
    await route.fulfill({
      status: 201,
      json: {
        data: {
          receipt: {
            id: `R${receipt}`,
            number: `B01-00${receipt}`,
            total: body.amount_due,
            change,
            part: body.part ?? null,
            methods: body.tenders.map((t) => METHODS.find((m) => m.code === t.method)!.name),
            paper: { ...paper(`Receipt B01-00${receipt}`, body.amount_due), change },
          },
          order: { id: orderId, number, status: allPaid ? 'paid' : 'open' },
          split: split && !allPaid ? { ...split, locked: true } : null,
        },
      },
    })
  })
  return payments
}

async function takeaway(page: Page) {
  await pairTerminal(page)
  const payments = await mockBilling(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await page.getByRole('tab', { name: 'Takeaway' }).click()
  return payments
}

test('cash with change after a card part, on one receipt', async ({ page, errors: _e }) => {
  const payments = await takeaway(page)
  await tile(page, 'Egg Hoppers (2)').click()
  await cart(page).getByRole('button', { name: 'Pay LKR 531.00' }).click()

  // Pay sends the new items first, then opens the payment.
  await expect(dialog(page)).toContainText('Take payment')
  await expect(dialog(page)).toContainText('Takeaway A-0119, order A-0119')
  await expect(dialog(page).locator('.due')).toHaveText('LKR 531.00')
  await expect(dialog(page)).toContainText('One method for the full amount: choose it and tap Complete.')
  // Charge to room waits for the Rooms module (F12).
  await expect(dialog(page).getByRole('button', { name: 'Charge to room' })).toHaveCount(0)
  await expect(dialog(page).locator('.quick button')).toHaveText(['Exact', '1,000', '5,000', '20,000'])

  await dialog(page).getByRole('button', { name: 'Visa', exact: true }).click()
  await expect(dialog(page)).toContainText('Ask the guest to tap or insert their card on the card machine.')
  await press(page, '100')
  await dialog(page).getByRole('button', { name: 'Add LKR 100.00 as visa' }).click()
  await expect(dialog(page).locator('.tender')).toHaveText(['Visa100.00'])
  await expect(dialog(page).locator('.change')).toHaveText('Still to payLKR 431.00')

  await dialog(page).getByRole('button', { name: 'Cash', exact: true }).click()
  await press(page, '500')
  await dialog(page).getByRole('button', { name: 'Complete payment' }).click()

  await expect(dialog(page)).toContainText('Payment complete')
  await expect(dialog(page)).toContainText('Change to give: LKR 69.00. Receipt B01-001087.')
  await expect(toasts(page).last()).toHaveText('Paid. Ready for the next order.')
  expect(payments).toHaveLength(1)
  expect(payments[0]!.body).toEqual({
    amount_due: '531.00',
    tenders: [
      { method: 'visa', amount: '100', reference: null },
      { method: 'cash', amount: '500', reference: null },
    ],
  })
  expect(payments[0]!.key).toBeTruthy()

  await dialog(page).getByRole('button', { name: 'Next order' }).click()
  await expect(dialog(page)).toHaveCount(0)
  await expect(page.locator('#cart-title')).toHaveText('Takeaway')
  await expect(cart(page)).toContainText('Tap a dish, or use 123 to add one by its code.')
})

test('Print bill, then Take payment on the printed bill', async ({ page, errors: _e }) => {
  await pairTerminal(page)
  await page.route('**/api/tables', (route) =>
    route.fulfill({
      json: {
        data: {
          sections: [
            {
              id: 'S1',
              name: 'Indoor',
              tables: [{ id: 'id-T4', code: 'T4', seats: 6, shape: 'u_shape', status: 'free', order: null }],
            },
          ],
        },
      },
    }),
  )
  await page.route('**/api/tables/*/seat', (route) =>
    route.fulfill({
      status: 201,
      json: {
        data: {
          id: 'ORD120',
          number: 'A-0120',
          status: 'open',
          label: 'Table T4',
          order_type: 'dine_in',
          guests: 2,
          total: '0.00',
        },
      },
    }),
  )
  const payments = await mockBilling(page, 'A-0120')
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await page
    .getByRole('group', { name: 'Free tables' })
    .getByRole('button', { name: /^Open table T4,/ })
    .click()
  await tile(page, 'Egg Hoppers (2)').click()

  await cart(page).getByRole('button', { name: 'Print bill' }).click()
  await expect(dialog(page)).toContainText('Bill printed')
  await expect(dialog(page)).toContainText(
    'Printed on the counter printer. The table now shows “Bill printed”.',
  )
  await expect(dialog(page).locator('.paper')).toContainText('Bill, order A-0120')
  await expect(cart(page).locator('.status-note')).toContainText(
    /^Bill printed at \d\d:\d\d\. Waiting for payment\.$/,
  )
  await expect(cart(page).locator('.cart-help')).toHaveText(
    'Bill printed. Take payment when the guest is ready.',
  )

  await dialog(page).getByRole('button', { name: 'Take payment' }).click()
  await expect(dialog(page)).toContainText('Table T4, order A-0120')
  await dialog(page).getByRole('button', { name: 'Complete payment' }).click()
  await expect(dialog(page)).toContainText('Paid by cash. Receipt B01-001087.')
  await expect(toasts(page).last()).toHaveText('Paid. Table T4 is free again.')
  expect(payments[0]!.body.tenders).toEqual([{ method: 'cash', amount: '584.10', reference: null }])
})

test('equal split: each guest pays from the cart; a paid part locks the bill', async ({
  page,
  errors: _e,
}) => {
  const payments = await takeaway(page)
  await tile(page, 'Egg Hoppers (2)').click()
  await tile(page, 'Club Sandwich').click()

  await fkey(page, 'Split').click()
  await expect(dialog(page)).toContainText('Split the bill')
  await expect(dialog(page)).toContainText('Takeaway, total LKR 2,124.00')
  await expect(dialog(page).locator('.part')).toHaveText(['Guest 1LKR 1,062.00', 'Guest 2LKR 1,062.00'])
  await dialog(page).getByRole('button', { name: 'Split into 2 bills' }).click()
  await expect(toasts(page).last()).toHaveText('Bill split into 2. Take each payment from the cart.')
  await expect(cart(page).locator('.parts .part')).toHaveCount(2)

  // The parts wait for Send; Pay Guest 1 sends first.
  await expect(cart(page).locator('.parts .part').first().getByRole('button', { name: 'Pay' })).toBeDisabled()
  await cart(page).getByRole('button', { name: 'Pay Guest 1' }).click()
  await expect(dialog(page)).toContainText('Takeaway A-0119, Guest 1, order A-0119')
  await dialog(page).getByRole('button', { name: 'Complete payment' }).click()
  await expect(dialog(page)).toContainText('Payment complete')
  await expect(toasts(page).last()).toHaveText('Guest 1 paid. 1 still to pay.')
  expect(payments[0]!.body).toMatchObject({
    amount_due: '1062.00',
    part: 1,
    split: { mode: 'equal', guests: 2 },
  })
  await dialog(page).getByRole('button', { name: 'Back to the order' }).click()

  await expect(cart(page).locator('.parts .chip.paid')).toHaveText('Paid')
  await expect(cart(page).getByRole('button', { name: 'Undo split' })).toHaveCount(0)
  await expect(cart(page).getByRole('button', { name: 'Pay Guest 2' })).toBeVisible()

  // Locked: no new split, discount or item change.
  await fkey(page, 'Split').click()
  await expect(toasts(page).last()).toHaveText('This bill is already split and partly paid.')
  await fkey(page, 'Discount').click()
  await expect(toasts(page).last()).toHaveText(
    'Part of this bill is already paid. Discounts are closed for it.',
  )
  await tile(page, 'Watalappan').click()
  await expect(toasts(page).last()).toHaveText(
    'Part of this bill is already paid. Take the remaining payments before changing it.',
  )
  await expect(cart(page)).not.toContainText('Watalappan')

  await cart(page).locator('.parts .part').nth(1).getByRole('button', { name: 'Pay' }).click()
  await expect(dialog(page)).toContainText('Takeaway A-0119, Guest 2, order A-0119')
  await dialog(page).getByRole('button', { name: 'Complete payment' }).click()
  await expect(toasts(page).last()).toHaveText('Paid. Ready for the next order.')
  expect(payments[1]!.body).toMatchObject({ part: 2 })
  expect(payments[1]!.body.split).toBeUndefined()
  await expect(dialog(page).getByRole('button', { name: 'Next order' })).toBeVisible()
})

test('split by item, Undo split, and a split removed by a new item', async ({ page, errors: _e }) => {
  await takeaway(page)
  await tile(page, 'Egg Hoppers (2)').click()
  await tile(page, 'Club Sandwich').click()

  await fkey(page, 'Split').click()
  await dialog(page).getByRole('button', { name: 'By item' }).click()
  await expect(dialog(page)).toContainText('2 items not given to a guest yet.')
  await expect(dialog(page)).toContainText(
    "Service charge and VAT are shared in proportion to each guest's items.",
  )
  const split = dialog(page).getByRole('button', { name: 'Split into 2 bills' })
  await expect(split).toBeDisabled()

  await dialog(page).getByRole('button', { name: 'Give Egg Hoppers (2) to guest 1' }).click()
  await expect(dialog(page)).toContainText('1 item not given to a guest yet.')
  await dialog(page).getByRole('button', { name: 'More guests' }).click()
  await dialog(page).getByRole('button', { name: 'Give Club Sandwich to guest 2' }).click()
  await expect(dialog(page)).toContainText(
    'Every guest needs at least one item, or lower the number of guests.',
  )
  await expect(dialog(page).getByRole('button', { name: 'Split into 3 bills' })).toBeDisabled()
  await dialog(page).getByRole('button', { name: 'Fewer guests' }).click()
  await expect(dialog(page).locator('.part')).toHaveText(['Guest 1LKR 531.00', 'Guest 2LKR 1,593.00'])
  await split.click()
  await expect(cart(page).getByRole('button', { name: 'Pay Guest 1' })).toBeVisible()

  await cart(page).getByRole('button', { name: 'Undo split' }).click()
  await expect(toasts(page).last()).toHaveText('Split removed. One bill again.')
  await expect(cart(page).locator('.parts')).toHaveCount(0)
  await expect(cart(page).getByRole('button', { name: 'Pay LKR 2,124.00' })).toBeVisible()

  // A split not paid yet goes when the items change.
  await fkey(page, 'Split').click()
  await dialog(page).getByRole('button', { name: 'Split into 2 bills' }).click()
  await tile(page, 'Watalappan').click()
  await expect(toasts(page).last()).toHaveText(
    'Split removed because the order changed. Split it again before paying.',
  )
  await expect(cart(page).locator('.parts')).toHaveCount(0)
  await expect(cart(page)).toContainText('Watalappan')
})
