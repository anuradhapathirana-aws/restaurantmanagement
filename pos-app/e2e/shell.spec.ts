/*
 * F0 app shell and rail (spec §0.1, §0.4, §0.7, §0.8; prototype renderRail, fromHash),
 * signing in through the F1 sign-in screen (mocked API).
 */
import { CONFIG, expect, pairTerminal, signInAs, test } from './fixtures'

const railLabels = (page: import('@playwright/test').Page) =>
  page.locator('.rail .rnav .rbtn span:first-of-type').allTextContents()

test("signs in, remembers the screen, and shows only the role's screens", async ({ page }) => {
  await pairTerminal(page)
  await page.goto('/cashup')
  await expect(page).toHaveURL(/\/login$/)
  await expect(page.locator('.app')).toHaveClass(/locked/)

  await signInAs(page, 'Nimali')
  await expect(page).toHaveURL(/\/cashup$/)
  expect(await railLabels(page)).toEqual(['Order', 'Tables', 'Kitchen', 'Cash-up'])
  await expect(page.locator('.rail .rbtn[aria-current="page"]')).toContainText('Cash-up')
  await expect(page.locator('.rail-clock')).toHaveText(/^\d{2}:\d{2}$/)
})

test("a hidden screen opened by link goes to the role's first screen, with one toast", async ({ page }) => {
  await pairTerminal(page)
  await page.goto('/login')
  await signInAs(page, 'Sachini')
  await expect(page).toHaveURL(/\/rooms$/)
  await expect(page.locator('#toasts .toast')).toHaveCount(0, { timeout: 8000 })
  expect(await railLabels(page)).toEqual(['Rooms', 'Cash-up'])

  await page.evaluate(() => {
    history.pushState({}, '', '/order')
    dispatchEvent(new PopStateEvent('popstate'))
  })
  await expect(page).toHaveURL(/\/rooms$/)
  await expect(page.locator('#toasts .toast')).toHaveText([
    'The order screens are for cashiers, waiters and managers.',
  ])
})

test('POS Lite: Tables, Rooms and Kitchen are not part of this installation', async ({ page }) => {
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
  await signInAs(page, 'Ruwan')
  await expect(page.locator('#toasts .toast')).toHaveCount(0, { timeout: 8000 })
  expect(await railLabels(page)).toEqual(['Order', 'Cash-up'])

  await page.evaluate(() => {
    history.pushState({}, '', '/tables')
    dispatchEvent(new PopStateEvent('popstate'))
  })
  await expect(page.locator('#toasts .toast')).toHaveText([
    'Tables is not part of this installation (POS Lite edition).',
  ])
})

test('lock goes back to sign-in', async ({ page }) => {
  await pairTerminal(page)
  await page.goto('/login')
  await signInAs(page, 'Kasun')
  await page.getByTitle('Lock the terminal and switch user').click()
  await expect(page).toHaveURL(/\/login$/)
  await expect(page.locator('.rail')).toBeEmpty()
})

test('an unpaired terminal says so', async ({ page }) => {
  await page.goto('/order')
  await expect(
    page.getByText('This terminal is not connected. Pair it again in Admin → Terminals.'),
  ).toBeVisible()
})
