/*
 * F11 cash-up, X and Z reports (spec §11; prototype cashupView, dsel, dstep, ck, cnext, cash-clear,
 * xreport, zclose, drawer, paperReport) against a mocked server. Light and dark, 1366×768.
 */
import type { Page } from '@playwright/test'
import { CONFIG, expect, pairTerminal, signInAs, test, type MockServer } from './fixtures'

const toasts = (page: Page) => page.locator('#toasts .toast')
const dialog = (page: Page) => page.getByRole('dialog').last()
const row = (page: Page, value: string) =>
  page.locator('.drow', { has: page.locator('.dval b', { hasText: new RegExp(`^${value}$`) }) })
const pad = async (page: Page, keys: string) => {
  for (const k of keys)
    await page.locator('.count-side .keypad button', { hasText: new RegExp(`^${k}$`) }).click()
}
const sum = (page: Page, label: string) =>
  page.locator('.sum dt', { hasText: label }).locator('xpath=following-sibling::dd[1]')
const closeKey = (page: Page) => page.getByRole('button', { name: 'Close shift' })

const RESTAURANT = {
  drawer: 'restaurant',
  receipts: 3,
  sales: {
    by_method: [
      { code: 'cash', name: 'Cash', amount: '3205.00' },
      { code: 'visa', name: 'Visa', amount: '4400.00' },
      { code: 'room', name: 'Charge to room', amount: '1650.00' },
    ],
    cash: '3205.00',
    cards: '4400.00',
    other: '0.00',
    rooms: '1650.00',
    total: '9255.00',
  },
  advances: {
    count: 1,
    taken: '5000.00',
    by_method: [] as Array<{ code: string; name: string; amount: string }>,
    used: '0.00',
    refunded: '0.00',
    kept: '0.00',
    cash_net: '0.00',
  },
  opening_float: '10000.00',
  expected: '13205.00',
  discounts: '330.00',
  voids: { count: 1, amount: '1650.00' },
  open_orders: { count: 2, total: '5197.50' },
  rounding: '0.00',
}

type ShiftSummary = typeof RESTAURANT

const FRONT_DESK: ShiftSummary = {
  ...RESTAURANT,
  drawer: 'front_desk',
  receipts: 0,
  sales: { by_method: [], cash: '0.00', cards: '0.00', other: '0.00', rooms: '0.00', total: '0.00' },
  advances: {
    count: 1,
    taken: '15000.00',
    by_method: [
      { code: 'cash', name: 'Cash', amount: '15000.00' },
      { code: 'visa', name: 'Visa', amount: '0.00' },
      { code: 'bank', name: 'Bank transfer', amount: '0.00' },
    ],
    used: '0.00',
    refunded: '0.00',
    kept: '0.00',
    cash_net: '15000.00',
  },
  expected: '25000.00',
  discounts: '0.00',
  voids: { count: 0, amount: '0.00' },
  open_orders: { count: 0, total: '0.00' },
}

interface Calls {
  approvals: Array<Record<string, unknown>>
  closes: Array<{ body: Record<string, unknown>; key: string | undefined }>
  xReports: number
  drawers: number
}

function paper(server: MockServer, summary: ShiftSummary, kind: 'X' | 'Z', counted: string | null) {
  const desk = summary.drawer === 'front_desk'
  return {
    kind,
    title: kind === 'Z' ? 'Z REPORT, END OF SHIFT' : 'X REPORT, MID-SHIFT',
    number: `${kind}-0042`,
    business: {
      name: 'Lavinia Bay Beach Hotel',
      legal_name: null,
      address: null,
      phone: null,
      tax_reg_no: null,
      header_lines: [],
      show_logo: false,
    },
    terminal: desk ? 'FD-01' : 'POS-01',
    staff_label: desk ? 'Receptionist' : 'Cashier',
    staff: server.shift?.opened_by ?? '',
    opened: '13:30',
    time_label: kind === 'Z' ? 'Closed' : 'Printed',
    time: '22:05',
    summary,
    cash_rounding: false,
    counted,
    difference: counted === null ? null : '0.00',
    approved_by: kind === 'Z' ? 'Ruwan' : null,
  }
}

/** GET cashup, POST cashup/x-report, cashup/close, drawer/open and approvals (Ruwan's PIN 5555). */
async function mockCashup(
  page: Page,
  server: MockServer,
  summary: ShiftSummary = RESTAURANT,
  options: { noShift?: boolean } = {},
): Promise<Calls> {
  const calls: Calls = { approvals: [], closes: [], xReports: 0, drawers: 0 }
  await page.route('**/api/payment-methods', (route) =>
    route.fulfill({
      json: {
        data: [
          ['cash', 'Cash', 'cash'],
          ['visa', 'Visa', 'card'],
          ['master', 'Mastercard', 'card'],
          ['amex', 'AMEX', 'card'],
        ].map(([code, name, kind]) => ({
          code,
          name,
          kind,
          reference_label: null,
          allows_change: kind === 'cash',
        })),
      },
    }),
  )
  await page.route('**/api/cashup', (route) =>
    route.fulfill({
      json: {
        data:
          options.noShift || !server.shift
            ? { shift: null, summary: null }
            : {
                shift: {
                  id: 'SHIFT1',
                  terminal_id: '01TERMINAL',
                  status: 'open',
                  opened_at: '2026-12-09T13:30:00+05:30',
                  opened_by: { id: 'u', short: server.shift.opened_by },
                  opening_float: summary.opening_float,
                },
                summary,
              },
      },
    }),
  )
  await page.route('**/api/cashup/x-report', async (route) => {
    calls.xReports += 1
    await route.fulfill({ json: { data: { paper: paper(server, summary, 'X', null) } } })
  })
  await page.route('**/api/cashup/close', async (route) => {
    const body = route.request().postDataJSON() as Record<string, unknown>
    calls.closes.push({ body, key: route.request().headers()['idempotency-key'] })
    const z = paper(server, summary, 'Z', '13205.00')
    server.shift = null
    await route.fulfill({ json: { data: { number: 'Z-0042', paper: z } } })
  })
  await page.route('**/api/drawer/open', async (route) => {
    calls.drawers += 1
    await route.fulfill({ status: 201, json: { data: { id: 'EV1', kind: 'no_sale' } } })
  })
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
  return calls
}

const openCashup = async (page: Page) => {
  await page.locator('.rail .rnav').getByRole('link', { name: 'Cash-up' }).click()
  await expect(page.locator('.cashup')).toBeVisible()
}

/* The shift opened at 13:30 hotel time. */
test.use({ timezoneId: 'Asia/Colombo' })

test('counts the drawer, prints an X report and closes the shift with a manager', async ({
  page,
  errors: _errors,
}) => {
  const server = await pairTerminal(page)
  const calls = await mockCashup(page, server)
  await page.goto('/')
  await signInAs(page, 'Nimali')
  await openCashup(page)

  await expect(page.locator('.count-pane h1')).toHaveText('Count the drawer')
  await expect(page.locator('.count-pane .ttl p')).toHaveText(
    'Tap a note or coin, then key how many. Or use − and +.',
  )
  await expect(page.locator('.drow')).toHaveCount(11)
  await expect(row(page, '5,000').locator('.dval small')).toHaveText('Note')
  await expect(row(page, '10').locator('.dval small')).toHaveText('Coin')
  await expect(row(page, '5,000')).toHaveClass(/sel/)
  await expect(page.locator('.count-side .lbl')).toHaveText('How many notes of 5,000?')

  await expect(page.locator('.sum-pane h1')).toHaveText('Shift summary')
  await expect(page.locator('.sum-pane .ttl p')).toHaveText('Nimali, opened 13:30, 3 receipts')
  await expect(sum(page, 'Opening float')).toHaveText('10,000.00')
  await expect(sum(page, 'Cash sales')).toHaveText('3,205.00')
  await expect(page.locator('.sum dt', { hasText: 'Cash table advances, net' })).toHaveCount(0)
  await expect(sum(page, 'Expected in drawer')).toHaveText('13,205.00')
  await expect(sum(page, 'Card (Visa, Mastercard, AMEX)')).toHaveText('4,400.00')
  await expect(sum(page, 'Charged to rooms')).toHaveText('1,650.00')
  await expect(sum(page, 'All sales')).toHaveText('9,255.00')
  await expect(sum(page, 'Table advances taken (1)')).toHaveText('5,000.00')
  await expect(sum(page, 'Discounts given')).toHaveText('330.00')
  await expect(sum(page, 'Voids (1)')).toHaveText('1,650.00')
  await expect(sum(page, 'Orders still open (2)')).toHaveText('5,197.50')
  await expect(page.locator('.sum-pane .hint')).toHaveText(
    'Open orders stay open and move to the next shift.',
  )
  await expect(closeKey(page)).toBeDisabled()
  await expect(closeKey(page)).toHaveAttribute('title', 'Count the drawer first')

  // Tap a row and key a number; − and +; Next denomination.
  await row(page, '1,000').click()
  await expect(page.locator('.count-side .lbl')).toHaveText('How many notes of 1,000?')
  await pad(page, '3')
  await expect(row(page, '1,000').locator('.damt')).toHaveText('LKR 3,000')
  await row(page, '100').getByRole('button', { name: 'One more 100' }).click()
  await row(page, '100').getByRole('button', { name: 'One more 100' }).click()
  await expect(row(page, '100').locator('.stepper span')).toHaveText('2')
  await row(page, '5').click()
  await pad(page, '1')
  await expect(page.locator('.count-total b')).toHaveText('LKR 3,205.00')
  await expect(page.locator('.var')).toHaveText('Short LKR 10,000.00')
  await expect(page.locator('.var')).toHaveClass(/short/)

  await row(page, '5,000').click()
  await pad(page, '2')
  await expect(page.locator('.var')).toHaveText('Balanced')
  await expect(page.locator('.var')).toHaveClass(/ok/)
  await row(page, '100').getByRole('button', { name: 'One more 100' }).click()
  await expect(page.locator('.var')).toHaveText('Over LKR 100.00')
  await expect(page.locator('.var')).toHaveClass(/over/)
  await row(page, '100').getByRole('button', { name: 'One less 100' }).click()
  await expect(page.locator('.var')).toHaveText('Balanced')

  await page.getByRole('button', { name: 'Next denomination' }).click()
  await expect(page.locator('.count-side .lbl')).toHaveText('How many notes of 50?')
  await expect(closeKey(page)).toBeEnabled()
  expect(await page.evaluate(() => document.documentElement.scrollHeight <= innerHeight + 1)).toBe(true)

  // The count is kept on the terminal through a restart (F11 D6).
  await page.reload()
  await signInAs(page, 'Nimali')
  await expect(page.locator('.cashup')).toBeVisible()
  await expect(page.locator('.count-total b')).toHaveText('LKR 13,205.00')

  // X report: the shift stays open.
  await page.getByRole('button', { name: 'Print X report' }).click()
  const x = dialog(page)
  await expect(x.locator('h2')).toHaveText('X report')
  await expect(x.locator('.m-head p')).toHaveText('A reading of the shift so far. The shift stays open.')
  await expect(x.locator('.paper')).toContainText('X REPORT, MID-SHIFT')
  await expect(x.locator('.paper')).toContainText('X-0042')
  await expect(x.locator('.paper')).toContainText('TABLE ADVANCES')
  await x.getByRole('button', { name: 'Done' }).click()
  expect(calls.xReports).toBe(1)

  // Close shift: a manager approves; the Z report shows over the sign-in screen.
  await closeKey(page).click()
  const a = dialog(page)
  await expect(a.locator('h2')).toHaveText('Close the shift')
  await expect(a.locator('.m-head p')).toHaveText(
    'Counted LKR 13,205.00, expected LKR 13,205.00. Closing prints the Z report and signs everyone out.',
  )
  await expect(a.locator('.optchip')).toHaveText(['End of day', 'Shift change', 'Drawer swap'])
  for (const k of '5555') await a.getByRole('button', { name: k, exact: true }).click()

  await expect(page).toHaveURL(/\/login$/)
  const z = dialog(page)
  await expect(z.locator('h2')).toHaveText('Shift closed')
  await expect(z.locator('.m-head p')).toHaveText('Z report 42 printed. The next cashier opens a new shift.')
  await expect(z.locator('.paper')).toContainText('Z REPORT, END OF SHIFT')
  await expect(z.locator('.paper')).toContainText('Z-0042')
  await expect(z.locator('.paper')).toContainText('Closed with approval of Ruwan')
  expect(calls.approvals.at(-1)).toMatchObject({ action: 'close_shift', reason_id: 'r-eod', pin: '5555' })
  expect(calls.closes).toHaveLength(1)
  expect(calls.closes[0]!.body).toEqual({
    counts: [
      { denomination: '5000.00', quantity: 2 },
      { denomination: '1000.00', quantity: 3 },
      { denomination: '100.00', quantity: 2 },
      { denomination: '5.00', quantity: 1 },
    ],
    approval_id: 'APR-1',
  })
  await z.getByRole('button', { name: 'Done' }).click()
  await expect(page.locator('.staff-tile').first()).toBeVisible()

  // The next cashier opens a new shift, with a fresh count.
  await signInAs(page, 'Dilani')
  await openCashup(page)
  await expect(page.locator('.count-total b')).toHaveText('LKR 0.00')
})

test('Clear all empties the count, and Close shift needs the hotel server', async ({ page, errors }) => {
  const server = await pairTerminal(page)
  const calls = await mockCashup(page, server)
  await page.goto('/')
  await signInAs(page, 'Ruwan')
  await openCashup(page)

  await row(page, '1,000').getByRole('button', { name: 'One more 1,000' }).click()
  await expect(closeKey(page)).toBeEnabled()
  await page.getByRole('button', { name: 'Clear all' }).click()
  await expect(page.locator('.count-total b')).toHaveText('LKR 0.00')
  await expect(closeKey(page)).toBeDisabled()

  await row(page, '1,000').getByRole('button', { name: 'One more 1,000' }).click()
  // The answer is lost: the shift may be closed already, so the next tap sends the same request again.
  await page.route('**/api/cashup/close', (route) => route.abort('connectionfailed'), { times: 1 })
  await closeKey(page).click()
  await dialog(page).getByRole('button', { name: 'Approve as Ruwan' }).click()
  await expect(toasts(page).last()).toHaveText(
    "Closing a shift needs the hotel server. Count again when it's back.",
  )
  errors.length = 0 // the browser logs the failed request

  await closeKey(page).click()
  await expect(page).toHaveURL(/\/login$/)
  expect(calls.approvals).toHaveLength(1)
  expect(calls.approvals[0]).not.toHaveProperty('pin')
  expect(calls.closes).toHaveLength(1)
  expect(calls.closes[0]!.body).toMatchObject({ approval_id: 'APR-1' })
})

test('with no shift open it says so and locks the terminal', async ({ page, errors: _errors }) => {
  const server = await pairTerminal(page)
  await mockCashup(page, server, RESTAURANT, { noShift: true })
  await page.goto('/')
  await signInAs(page, 'Nimali')
  await page.locator('.rail .rnav').getByRole('link', { name: 'Cash-up' }).click()

  await expect(page.locator('main h1')).toHaveText('No shift is open')
  // No sideways scroll at 600px (spec §14).
  await page.setViewportSize({ width: 600, height: 768 })
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.setViewportSize({ width: 1366, height: 768 })
  await expect(page.locator('main p')).toHaveText(
    'Lock the terminal and sign in as a cashier to open a new shift.',
  )
  await page.getByRole('button', { name: 'Lock terminal' }).click()
  await expect(page).toHaveURL(/\/login$/)
})

test('a front desk terminal shows the front desk shift', async ({ page, errors: _errors }) => {
  const desk = {
    ...CONFIG,
    terminal: { ...CONFIG.terminal, kind: 'desk', code: 'FD-01', name: 'Front desk' },
  }
  const server = await pairTerminal(page, desk)
  await mockCashup(page, server, FRONT_DESK)
  await page.goto('/')
  await signInAs(page, 'Sachini')
  await openCashup(page)

  await expect(page.locator('.sum-pane h1')).toHaveText('Front desk shift')
  await expect(page.locator('.sum-pane .ttl p')).toHaveText('Sachini, opened 13:30, 1 room advance')
  await expect(sum(page, 'Cash room advances, net')).toHaveText('15,000.00')
  await expect(sum(page, 'Expected in drawer')).toHaveText('25,000.00')
  await expect(sum(page, 'Room advances taken (1)')).toHaveText('15,000.00')
  await expect(sum(page, 'Bank transfer')).toHaveText('0.00')
  await expect(sum(page, 'Room bills paid at check-out')).toHaveText('0.00')
  await expect(page.locator('.sum dt', { hasText: 'Cash from room bills' })).toHaveCount(0)
  await expect(page.locator('.sum-pane .hint')).toHaveText(
    'Room advances are money held for guests. They come off the room bill at check-out.',
  )

  // No sideways scroll at 600px (spec §14): the panes stack.
  await page.setViewportSize({ width: 600, height: 768 })
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  await page.setViewportSize({ width: 1366, height: 768 })

  await page.getByRole('button', { name: 'Print X report' }).click()
  await expect(dialog(page).locator('.paper')).toContainText('ROOM ADVANCES')
  await expect(dialog(page).locator('.paper')).toContainText('Receptionist')
  await expect(dialog(page).locator('.paper')).toContainText('FD-01')
})

test('the Drawer key logs a no-sale and the Cash-up key opens cash-up', async ({ page, errors: _errors }) => {
  const server = await pairTerminal(page)
  const calls = await mockCashup(page, server)
  await page.goto('/')
  await signInAs(page, 'Nimali')

  const fkey = (name: string) =>
    page.getByRole('toolbar', { name: 'Order functions' }).getByRole('button', { name })
  await expect(fkey('Drawer')).toHaveAttribute('title', 'Open the cash drawer (logged as a no-sale)')
  await fkey('Drawer').click()
  await expect(toasts(page).last()).toHaveText('Cash drawer opened. No-sale logged for Nimali.')
  expect(calls.drawers).toBe(1)

  await fkey('Cash-up').click()
  await expect(page).toHaveURL(/\/cashup$/)
  await expect(page.locator('.cashup')).toBeVisible()
})
