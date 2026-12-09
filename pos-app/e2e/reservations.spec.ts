/*
 * F8 table reservations (spec §8; prototype resv-new … res-cancel-do, openOrdersHTML) against a
 * small mocked server. The clock stands at 12:00 on 9 Dec 2026. Light and dark, 1366×768.
 */
import type { Page } from '@playwright/test'
import { expect, test } from './fixtures'
import { openFloor, PERERA } from './reservations.mock'

const toasts = (page: Page) => page.locator('#toasts .toast')
const dialog = (page: Page) => page.getByRole('dialog').last()
const tileOf = (page: Page, code: string) =>
  page.locator('.tile', { has: page.locator('.tname', { hasText: new RegExp(`^${code},`) }) })

test('reserves two tables, checks the details in order and prints the advance receipt', async ({
  page,
  errors: _errors,
}) => {
  const calls = await openFloor(page)
  await page.getByRole('button', { name: 'Reserve a table' }).click()
  await expect(toasts(page).last()).toHaveText(/Tap the tables to reserve, then tap Continue\./)
  await expect(page.locator('.banner')).toContainText('Reserve a table: tap one or more tables.')

  await tileOf(page, 'T2').click()
  await tileOf(page, 'T3').click()
  await expect(page.locator('.banner')).toContainText('Reserving T2 + T3, 8 seats.')
  await expect(tileOf(page, 'T3').locator('.check')).toHaveText('2')
  await page.getByRole('button', { name: 'Continue with 2 tables' }).click()

  const d = dialog(page)
  await expect(d.locator('h2')).toHaveText('Reserve a table')
  await expect(d.locator('.np-display')).toContainText('8,000.00')
  await expect(d.locator('legend')).toContainText(
    'T2 + T3, Round + Rectangle, seats 8. Held 2 hours either side.',
  )
  const body = d.locator('.m-body')
  expect(await body.evaluate((el) => el.scrollHeight <= el.clientHeight + 1)).toBe(true)

  const take = d.getByRole('button', { name: 'Take LKR 8,000 and reserve' })
  await take.click()
  await expect(d.locator('.err')).toHaveText('Enter the guest name.')
  await d.getByLabel('Guest name').fill('Perera')
  await take.click()
  await expect(d.locator('.err')).toHaveText('Enter a phone number so the guest can be reached.')
  await d.getByLabel('Phone').fill('077 999 8888')
  await d.getByRole('button', { name: 'More guests' }).click()
  await take.click()
  await expect(d.locator('.err')).toHaveText('The selected tables seat 8. Add a table for 9 guests.')
  await d.getByRole('button', { name: 'Fewer guests' }).click()
  await d.getByRole('button', { name: 'Visa' }).click()
  await take.click()

  await expect(dialog(page).locator('h2')).toHaveText('Table reserved')
  await expect(dialog(page)).toContainText(
    'RS-0012: Perera, today at 20:00, table T2 + T3. Advance receipt printed.',
  )
  await expect(dialog(page).locator('.paper')).toContainText('ADVANCE RECEIPT')
  await expect(toasts(page).last()).toHaveText(/Advance of LKR 8,000 taken\. RS-0012 is under Open orders\./)
  expect(calls.bodies[0]).toMatchObject({
    name: 'Perera',
    guests: 8,
    time: '20:00',
    advance: '8000',
    method: 'visa',
    table_ids: ['id-T2', 'id-T3'],
  })

  await dialog(page).getByRole('button', { name: 'Done' }).click()
  await expect(tileOf(page, 'T2')).toHaveClass(/st-res/)
  await expect(tileOf(page, 'T2')).toContainText('20:00, Perera')
})

test('seats the booking: the advance is on the bill', async ({ page, errors: _errors }) => {
  await openFloor(page, [{ ...PERERA }])
  await expect(tileOf(page, 'P1')).toContainText('4 guests, advance 5,000')
  await expect(page.locator('.toolbar .muted')).toContainText('1 reserved')
  await tileOf(page, 'P1').click()
  const d = dialog(page)
  await expect(d.locator('h2')).toHaveText('Reservation RS-0012')
  await expect(d).toContainText('Perera, 4 guests, today at 19:30')
  await expect(d).toContainText('LKR 5,000.00, cash, receipt ADV-000231')
  await d.getByRole('button', { name: 'Guests arrived, seat them' }).click()

  await expect(toasts(page).last()).toHaveText(/Perera seated at P1\. Advance LKR 5,000 is on the bill\./)
  await expect(page.locator('.totals')).toContainText('Advance ADV-000231')
  await expect(page.locator('.totals .ttotal')).toContainText('Balance due')
})

test('cancels with a refund a manager approves', async ({ page, errors: _errors }) => {
  const calls = await openFloor(page, [{ ...PERERA }])
  await tileOf(page, 'P1').click()
  await dialog(page).getByRole('button', { name: 'Cancel booking' }).click()
  await expect(dialog(page).locator('h2')).toHaveText('Cancel RS-0012')
  await expect(dialog(page)).toContainText('(24 hours before)')
  await dialog(page).getByRole('button', { name: 'Refund LKR 5,000' }).click()
  await expect(dialog(page).locator('h2')).toHaveText('Approve the refund')
  await dialog(page).getByRole('button', { name: 'Hotel cancelled' }).click()
  for (const k of '5555')
    await dialog(page)
      .locator('.keypad button', { hasText: new RegExp(`^${k}$`) })
      .click()

  await expect(toasts(page).last()).toHaveText(
    /RS-0012 cancelled\. LKR 5,000 refunded by cash, approved by Ruwan\./,
  )
  expect(calls.bodies.find((b) => b.approval)).toMatchObject({
    action: 'refund_advance',
    advance_id: 'A-R12',
    reason_id: 'r-hotel',
    pin: '5555',
  })
  expect(calls.bodies.find((b) => b.action === 'cancel')).toMatchObject({
    refund: true,
    approval_id: 'APR-1',
  })
  await expect(tileOf(page, 'P1')).toHaveClass(/st-free/)
})

test('no-show keeps the advance; merge refuses a reserved table; a walk-in takes it', async ({
  page,
  errors: _errors,
}) => {
  await openFloor(page, [
    { ...PERERA },
    {
      ...PERERA,
      id: 'R13',
      number: 'RS-0013',
      name: 'Gunasekara',
      time: '20:30',
      tables: ['T3'],
      advance: '3000.00',
    },
  ])

  await page.getByRole('button', { name: 'Merge tables' }).click()
  await tileOf(page, 'P1').click()
  await expect(toasts(page).last()).toHaveText(/P1 is reserved\. Seat the reservation first\./)
  await page.getByRole('button', { name: 'Done' }).click()

  await tileOf(page, 'P1').click()
  await dialog(page).getByRole('button', { name: 'No-show' }).click()
  await expect(toasts(page).last()).toHaveText(
    /RS-0012 marked as no-show\. The advance of LKR 5,000 is kept and the table is free\./,
  )

  await tileOf(page, 'T3').click()
  await dialog(page).getByRole('button', { name: 'Give table to a walk-in' }).click()
  await expect(toasts(page).last()).toHaveText(
    /RS-0013 \(Gunasekara\) needs a new table\. Set it from Open orders\./,
  )

  await page.getByRole('button', { name: /^Open orders \(\d+\)$/ }).click()
  await expect(dialog(page).locator('h2')).toHaveText('Open orders')
  await expect(dialog(page)).toContainText('Today 20:30, Gunasekara')
  await expect(dialog(page)).toContainText('No table yet, RS-0013, advance LKR 3,000 by cash')
})
