/*
 * F0 shared components, replayed on /__gallery at 1366×768 in light and dark
 * (f00.md §3.7; spec §0.4, §14).
 */
import { expect, pairTerminal, test } from './fixtures'

test.beforeEach(async ({ page }) => {
  await pairTerminal(page)
  await page.goto('/__gallery')
  await expect(page.locator('[data-gallery]')).toBeVisible()
})

test('the page fits 1366×768 and never scrolls sideways at 600px', async ({ page, errors }) => {
  const size = () =>
    page.evaluate(() => ({
      scrollH: document.documentElement.scrollHeight,
      scrollW: document.documentElement.scrollWidth,
      w: window.innerWidth,
      h: window.innerHeight,
    }))
  const full = await size()
  expect(full.scrollH).toBeLessThanOrEqual(full.h)

  await page.setViewportSize({ width: 600, height: 768 })
  const narrow = await size()
  expect(narrow.scrollW).toBeLessThanOrEqual(narrow.w)
  expect(errors).toEqual([])
})

test('every tap target meets the touch sizes (spec §0.3)', async ({ page }) => {
  const small = await page.evaluate(() =>
    [...document.querySelectorAll<HTMLElement>('button, a, input')]
      /* The toast's action button is 28px in the prototype; it is checked separately. */
      .filter((el) => el.offsetParent !== null && !el.closest('.toast'))
      .map((el) => ({ el: el.outerHTML.slice(0, 80), h: el.getBoundingClientRect().height }))
      .filter((t) => t.h < 32),
  )
  expect(small).toEqual([])
})

test('keypad: typing replaces leading zeros and caps each use', async ({ page }) => {
  const display = page.locator('.np-display')
  const tap = async (...keys: string[]) => {
    for (const k of keys) await page.locator('.keypad button', { hasText: new RegExp(`^${k}$`) }).click()
  }

  await page.getByRole('button', { name: 'Quantity' }).click()
  await tap('0', '1', '5', '0')
  await expect(display).toHaveText('99pcs')

  await page.getByRole('button', { name: 'Code' }).click()
  await tap('1', '0', '2', '7')
  await expect(display).toHaveText('102code')
  await page.getByRole('button', { name: 'Delete last digit' }).click()
  await expect(display).toHaveText('10code')

  await page.getByRole('button', { name: 'Money' }).click()
  await expect(page.locator('.keypad button').nth(9)).toHaveText('00')
  await tap('5', '00', '00')
  await expect(display).toHaveText('50000LKR')
})

test('dialog: Esc and × close it; a tap that slides off a button onto the backdrop does not', async ({
  page,
}) => {
  const dialog = page.getByRole('dialog', { name: 'Customer details' })
  await page.getByRole('button', { name: 'Open a dialog' }).click()
  await expect(dialog).toBeVisible()
  await expect(page.getByRole('button', { name: 'Confirm' })).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(dialog).toBeHidden()

  await page.getByRole('button', { name: 'Open a dialog' }).click()
  const confirm = await page.getByRole('button', { name: 'Confirm' }).boundingBox()
  if (!confirm) throw new Error('no Confirm button')
  await page.mouse.move(confirm.x + 10, confirm.y + 10)
  await page.mouse.down()
  await page.mouse.move(20, 20)
  await page.mouse.up()
  await expect(dialog).toBeVisible()

  await page.mouse.click(20, 20)
  await expect(dialog).toBeHidden()

  await page.getByRole('button', { name: 'Open a dialog' }).click()
  await page.getByRole('button', { name: 'Close' }).click()
  await expect(dialog).toBeHidden()
})

test('on-screen keyboard: types into a field and lets the dialog button take the tap', async ({ page }) => {
  const osk = page.locator('#osk')
  await page.getByRole('button', { name: 'Open a dialog' }).click()
  const dialog = page.getByRole('dialog', { name: 'Customer details' })
  await dialog.getByPlaceholder('e.g. Perera').click()
  await expect(osk).toBeVisible()
  await expect(osk.locator('.osk-bar .lbl')).toHaveText('e.g. Perera')

  for (const k of ['shift', 'k', 'a', 's', 'u', 'n']) await osk.locator(`[data-k="${k}"]`).click()
  await expect(osk.locator('.osk-bar .val')).toHaveText('Kasun')

  /* The tap that leaves the field lands on Confirm, then the keyboard closes. */
  await dialog.getByRole('button', { name: 'Confirm' }).click()
  await expect(dialog).toBeHidden()
  await expect(osk).toBeHidden()
  await expect(page.locator('[data-log]')).toHaveText('Confirmed: Kasun')

  /* Phone fields get the phone pad; Esc closes it. */
  await page.getByPlaceholder('077 123 4567').click()
  await expect(osk.locator('.osk-tel')).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(osk).toBeHidden()

  /* Done in search acts as Enter. */
  await page.getByLabel('Search the menu').click()
  await osk.locator('[data-k="k"]').click()
  await osk.locator('[data-k="done"]').click()
  await expect(osk).toBeHidden()
  await expect(page.locator('[data-log]')).toHaveText('Enter in search: k')
})

test('Keys off: text fields no longer open the keyboard', async ({ page }) => {
  await page.getByRole('button', { name: /Keys on/ }).click()
  await expect(page.locator('#toasts .toast')).toHaveText('On-screen keyboard off. Use a physical keyboard.')
  await page.getByPlaceholder('e.g. Perera').click()
  await expect(page.locator('#osk')).toBeHidden()
})

test('manager approval: a wrong PIN clears the dots; the right one approves', async ({ page }) => {
  await page.getByRole('button', { name: 'Manager approval (PIN)' }).click()
  const dialog = page.getByRole('dialog', { name: 'Manager approval needed' })
  await expect(dialog.getByText('Ask a manager to enter their PIN.')).toBeVisible()
  await dialog.getByRole('button', { name: 'Out of stock' }).click()

  const pin = async (digits: string) => {
    for (const d of digits) await dialog.locator('.keypad button', { hasText: new RegExp(`^${d}$`) }).click()
  }
  await pin('12')
  await expect(dialog.locator('.pin-dots i.on')).toHaveCount(2)
  await pin('99')
  await expect(dialog.getByRole('alert')).toHaveText('That PIN is not right. Try again.')
  await expect(dialog.locator('.pin-dots i.on')).toHaveCount(0)

  await pin('1234')
  await expect(dialog).toBeHidden()
  await expect(page.locator('[data-log]')).toHaveText('Approved by Ruwan (manager): Out of stock')
})

test('manager approval: server down, and a signed-in manager', async ({ page }) => {
  await page.getByRole('button', { name: 'Manager approval, server down' }).click()
  let dialog = page.getByRole('dialog', { name: 'Manager approval needed' })
  for (const d of '1234') await dialog.locator('.keypad button', { hasText: new RegExp(`^${d}$`) }).click()
  await expect(dialog.getByRole('alert')).toHaveText(
    "Can't reach the hotel server to check the manager PIN. Try again when it's back.",
  )
  await page.keyboard.press('Escape')

  await page.getByRole('button', { name: 'Manager approval, signed in as manager' }).click()
  dialog = page.getByRole('dialog', { name: 'Manager approval needed' })
  await expect(
    dialog.getByText('You are signed in as a manager, so you can approve this yourself.'),
  ).toBeVisible()
  await dialog.getByRole('button', { name: 'Approve as Ruwan' }).click()
  await expect(page.locator('[data-log]')).toHaveText('Approved by Ruwan: Customer changed mind')
})

test('toasts: at most two, only the action button catches taps, never over a dialog', async ({ page }) => {
  for (let i = 0; i < 3; i++) await page.getByRole('button', { name: 'Show a toast' }).click()
  await expect(page.locator('#toasts .toast')).toHaveCount(2)
  await expect(page.locator('#toasts .toast').first()).toHaveCSS('pointer-events', 'none')

  await page.getByRole('button', { name: 'Toast with an action' }).click()
  const undo = page.locator('#toasts .toast button', { hasText: 'Undo' })
  await expect(undo).toHaveCSS('pointer-events', 'auto')
  await undo.click()
  await expect(page.locator('[data-log]')).toHaveText('Undo tapped')

  const zIndex = (selector: string) =>
    page.evaluate((s) => Number(getComputedStyle(document.querySelector(s)!).zIndex), selector)
  await page.getByRole('button', { name: 'Open a dialog' }).click()
  expect(await zIndex('#toasts')).toBeLessThan(await zIndex('.backdrop'))
})

test('a disabled button says why', async ({ page }) => {
  const disabled = page.getByRole('button', { name: 'Disabled' })
  await expect(disabled).toBeDisabled()
  await expect(disabled).toHaveAttribute('title', 'Needs the hotel server')
})
