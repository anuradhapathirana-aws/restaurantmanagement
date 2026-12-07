/*
 * F1 sign-in, PIN and shift open (spec §1; prototype loginView, lpin, shift-open, lock),
 * against the mocked API in fixtures.ts. Runs in light and dark (playwright.config.ts).
 */
import { CONFIG, expect, pairTerminal, signInAs, test } from './fixtures'

const card = (page: import('@playwright/test').Page) => page.locator('.login-main')
const key = (page: import('@playwright/test').Page, label: string) =>
  page.locator('.keypad.big button', { hasText: new RegExp(`^${label}$`) })

test('the prototype flow: name, wrong PIN, right PIN, opening float, Order', async ({ page, errors }) => {
  const server = await pairTerminal(page)
  await page.goto('/order')
  await expect(page).toHaveURL(/\/login$/)

  // Step 1: who is using this terminal?
  await expect(card(page).getByRole('heading', { name: 'Who is using this terminal?' })).toBeVisible()
  await expect(card(page)).toContainText('Tap your name, then enter your PIN.')
  await expect(page.locator('.staff-tile strong')).toHaveText([
    'Nimali Perera',
    'Dilani Fernando',
    'Kasun Jayawardena',
    'Sachini Gunawardena',
    'Ruwan Silva',
  ])
  await expect(page.locator('.login-brand')).toContainText('Lavinia Bay Beach Hotel')
  await expect(page.locator('.login-brand')).toContainText('POS-01, Front counter')
  await expect(page.locator('.login-status li').last()).toHaveText('No shift open on this terminal')
  await expect(page.locator('.card-clock b')).toHaveText(/^\d{2}:\d{2}$/)

  // Step 2: PIN. A wrong one says so and clears the dots.
  await page.locator('.staff-tile', { hasText: 'Nimali Perera' }).click()
  await expect(card(page).getByRole('heading', { name: 'Nimali Perera' })).toBeVisible()
  await expect(card(page)).toContainText('Cashier. Enter your 4-digit PIN.')
  for (const d of '987') await key(page, d).click()
  await expect(page.locator('.pin-dots i.on')).toHaveCount(3)
  await key(page, '6').click()
  await expect(page.locator('.err')).toHaveText('That PIN is not right. Try again.')
  await expect(page.locator('.pin-dots i.on')).toHaveCount(0)

  // The right PIN signs in on the 4th digit; a cashier with no open shift counts the float.
  for (const d of '1111') await key(page, d).click()
  await expect(card(page).getByRole('heading', { name: 'Open a shift' })).toBeVisible()
  await expect(card(page)).toContainText(
    'No shift is open on this terminal. Count the cash in the drawer and enter it as the opening float.',
  )
  await expect(page.locator('.np-display')).toHaveText('LKR 10,000')
  await expect(page.locator('.chips .optchip')).toHaveText(['5,000', '10,000', '15,000', '20,000'])
  const open = page.getByRole('button', { name: 'Open shift with LKR 10,000' })
  await expect(open).toBeEnabled()

  // C empties the amount and disables the button; a chip and the keys set it again.
  await key(page, 'C').click()
  await expect(page.getByRole('button', { name: 'Open shift with LKR 0' })).toBeDisabled()
  await page.locator('.optchip', { hasText: '15,000' }).click()
  await key(page, '0').click()
  await expect(page.locator('.np-display')).toHaveText('LKR 150,000')
  await page.getByRole('button', { name: 'Open shift with LKR 150,000' }).click()

  await expect(page).toHaveURL(/\/order$/)
  await expect(page.locator('#toasts .toast')).toHaveText([
    'Signed in as Nimali.',
    'Shift opened with a float of LKR 150,000.',
  ])
  expect(server.shift?.float).toBe('150000')

  // The browser itself logs the wrong PIN's 422 answer; that one entry is expected, nothing else.
  expect(errors).toEqual([
    'Failed to load resource: the server responded with a status of 422 (Unprocessable Entity)',
  ])
  errors.length = 0
})

test('a waiter goes straight in, with no shift step', async ({ page }) => {
  await pairTerminal(page)
  await page.goto('/login')
  await page.locator('.staff-tile', { hasText: 'Kasun' }).click()
  await expect(card(page)).toContainText('Waiter. Enter your 4-digit PIN.')
  for (const d of '3333') await key(page, d).click()

  await expect(page).toHaveURL(/\/order$/)
  await expect(page.locator('#toasts .toast')).toHaveText(['Signed in as Kasun.'])
})

test('a shift someone opened shows on the sign-in screen, and the next cashier skips the float', async ({
  page,
}) => {
  await pairTerminal(page)
  await page.goto('/login')
  await signInAs(page, 'Nimali')
  await page.getByTitle('Lock the terminal and switch user').click()

  await expect(page.locator('.login-status li').last()).toHaveText(
    /^Shift open since \d{2}:\d{2} \(Nimali\)$/,
  )
  await expect(page.locator('.staff-tile', { hasText: 'Nimali' }).locator('small')).toHaveText(
    /^Cashier, on shift since \d{2}:\d{2}$/,
  )

  await page.locator('.staff-tile', { hasText: 'Dilani' }).click()
  for (const d of '2222') await key(page, d).click()
  await expect(page).toHaveURL(/\/order$/)
})

test('a physical keyboard types the PIN; All staff goes back', async ({ page }) => {
  await pairTerminal(page)
  await page.goto('/login')
  await page.locator('.staff-tile', { hasText: 'Ruwan' }).click()
  await page.keyboard.type('55')
  await expect(page.locator('.pin-dots i.on')).toHaveCount(2)

  await page.getByRole('button', { name: 'All staff' }).click()
  await expect(card(page).getByRole('heading', { name: 'Who is using this terminal?' })).toBeVisible()

  await page.locator('.staff-tile', { hasText: 'Ruwan' }).click()
  await expect(page.locator('.pin-dots i.on')).toHaveCount(0)
  await page.keyboard.type('5555')
  await expect(card(page).getByRole('heading', { name: 'Open a shift' })).toBeVisible()
})

test('All staff from the float step ends the server session', async ({ page }) => {
  const server = await pairTerminal(page)
  await page.goto('/login')
  await page.locator('.staff-tile', { hasText: 'Nimali' }).click()
  for (const d of '1111') await key(page, d).click()
  await page.getByRole('button', { name: 'All staff' }).click()

  await expect(card(page).getByRole('heading', { name: 'Who is using this terminal?' })).toBeVisible()
  await expect.poll(() => server.locks).toBe(1)
})

test('lock returns to sign-in and then to the same screen', async ({ page }) => {
  const server = await pairTerminal(page)
  await page.goto('/login')
  await signInAs(page, 'Ruwan')
  await page.getByRole('link', { name: 'Cash-up' }).click()
  await page.getByTitle('Lock the terminal and switch user').click()

  await expect(page).toHaveURL(/\/login$/)
  await expect.poll(() => server.locks).toBe(1)
  await page.locator('.staff-tile', { hasText: 'Ruwan' }).click()
  for (const d of '5555') await key(page, d).click()
  await expect(page).toHaveURL(/\/cashup$/)
})

test('with Rooms off, the receptionist is not on the sign-in screen and there is no tables count for POS Lite', async ({
  page,
}) => {
  const lite = {
    ...CONFIG,
    installation: {
      edition: 'lite',
      install_type: 'single_pc',
      modules: { tables: false, rooms: false, kds: false },
    },
  }
  await pairTerminal(page, lite)
  await page.goto('/login')

  await expect(page.locator('.staff-tile', { hasText: 'Sachini' })).toHaveCount(0)
  await expect(page.locator('.login-status')).toContainText('0 open orders')
  await expect(page.locator('.login-status')).not.toContainText('tables in use')
})

test('the sign-in screen fits 1366×768, meets the touch sizes, and never scrolls sideways at 600px', async ({
  page,
}) => {
  await pairTerminal(page)
  await page.goto('/login')
  await page.locator('.staff-tile', { hasText: 'Nimali' }).click()

  const fits = () =>
    page.evaluate(() => ({
      page:
        document.documentElement.scrollHeight <= innerHeight &&
        document.documentElement.scrollWidth <= innerWidth,
    }))
  expect(await fits()).toEqual({ page: true })
  for (const button of await page.locator('.keypad.big button').all()) {
    expect((await button.boundingBox())?.height).toBeGreaterThanOrEqual(40)
  }

  await page.getByRole('button', { name: 'All staff' }).click()
  for (const tile of await page.locator('.staff-tile').all()) {
    expect((await tile.boundingBox())?.height).toBeGreaterThanOrEqual(48)
  }

  await page.setViewportSize({ width: 600, height: 768 })
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
})
