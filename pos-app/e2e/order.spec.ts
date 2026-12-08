/*
 * F2 order screen and cart (spec §2; prototype orderView, addItem, codeHTML, modsHTML,
 * cartHTML), against the mocked API in fixtures.ts with the seeded menu. Light and dark.
 */
import type { Page } from '@playwright/test'
import { expect, pairTerminal, signInAs, test } from './fixtures'

const cart = (page: Page) => page.locator('#cart')
const toasts = (page: Page) => page.locator('#toasts .toast')
const tile = (page: Page, name: string) =>
  page.locator('.item', { has: page.locator('.item-name', { hasText: name }) })
const line = (page: Page, name: string) =>
  cart(page).locator('.line', { has: page.locator('.line-name', { hasText: name }) })
const dialog = (page: Page) => page.getByRole('dialog')

/** A scanner: every digit at once (well within 35 ms), then Enter. */
async function scan(page: Page, code: string): Promise<void> {
  await page.evaluate((digits) => {
    for (const key of [...digits, 'Enter'])
      document.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))
  }, code)
}

async function openOrderScreen(page: Page) {
  await pairTerminal(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await expect(page).toHaveURL(/\/order$/)
  await expect(page.locator('.items .item').first()).toBeVisible()
}

test('Dine-in without a table asks for one first', async ({ page, errors: _errors }) => {
  await openOrderScreen(page)

  await expect(page.getByRole('tab', { name: 'Dine-in' })).toHaveAttribute('aria-selected', 'true')
  await expect(page.locator('.ctx')).toContainText('No table yet')
  await expect(page.locator('.ctx')).toContainText('Dine-in orders start from a table.')
  await expect(cart(page).locator('.cart-head')).toContainText('No order open')
  await expect(cart(page).locator('.cart-head h2')).toHaveText('Start an order')
  await expect(cart(page)).toContainText(
    'Pick a table to start a dine-in order, or open one that is already running.',
  )
  await expect(page.locator('.steps li.now')).toHaveText('2Table')

  await tile(page, 'Egg Hoppers (2)').click()
  await expect(toasts(page).last()).toHaveText('Select a table first, then add dishes.')
  await expect(cart(page).locator('.line')).toHaveCount(0)
})

test('Takeaway: taps, options, Add by code, search, scans, remove and Undo, note, totals, reload', async ({
  page,
  errors: _errors,
}) => {
  // One long replay of the prototype flow (about 14 s alone): more time when the workers share the machine.
  test.slow()
  await openOrderScreen(page)

  // Popular first, with its count; the tabs; a new draft says "new order" until it is saved (D1).
  await expect(page.locator('.cat').first()).toHaveText('Popular12')
  await expect(page.locator('.cat.on')).toHaveText('Popular12')
  await page.getByRole('tab', { name: 'Takeaway' }).click()
  await expect(cart(page).locator('.cart-head .lbl')).toHaveText('Takeaway, new order')
  await expect(cart(page).locator('.cart-head h2')).toHaveText('Takeaway')
  await expect(page.locator('.steps li.now')).toHaveText('3Items')
  await expect(cart(page).locator('.cart-help')).toHaveText('Add a dish to send it to the kitchen or bar.')

  // A repeat tap raises the same line.
  await tile(page, 'Egg Hoppers (2)').click()
  await tile(page, 'Egg Hoppers (2)').click()
  await expect(cart(page).locator('.line')).toHaveCount(1)
  await expect(line(page, 'Egg Hoppers (2)').locator('.qty > span')).toHaveText('2')
  await expect(line(page, 'Egg Hoppers (2)').locator('.line-amt')).toHaveText('900')
  await expect(line(page, 'Egg Hoppers (2)').locator('.chip.new')).toHaveText('Not sent')
  await expect(tile(page, 'Egg Hoppers (2)').locator('.inq')).toHaveText('2 in order')
  await expect(page.locator('.steps li.now')).toHaveText('4Send')

  // Options dialog: first option chosen, live price, quantity.
  await tile(page, 'Chicken Kottu').click()
  await expect(dialog(page).locator('h2')).toHaveText('Chicken Kottu')
  await expect(dialog(page)).toContainText('LKR 1,650, goes to the kitchen')
  await expect(dialog(page).getByRole('button', { name: 'Chicken', exact: true })).toHaveAttribute(
    'aria-pressed',
    'true',
  )
  await dialog(page).getByRole('button', { name: /^Egg/ }).click()
  await expect(dialog(page).getByRole('button', { name: /^Egg/ })).toContainText('−150')
  await expect(dialog(page).getByRole('button', { name: 'Add to order, LKR 1,500' })).toBeVisible()
  await dialog(page).getByRole('button', { name: 'One more' }).click()
  await dialog(page).getByRole('button', { name: 'Add to order, LKR 3,000' }).click()
  await expect(dialog(page)).toHaveCount(0)
  await expect(line(page, 'Chicken Kottu').locator('.line-sub')).toContainText('Egg, Mild')
  await expect(line(page, 'Chicken Kottu').locator('.line-amt')).toHaveText('3,000')

  // The next tap on Kottu starts from that line's choices, so Add raises it.
  await tile(page, 'Chicken Kottu').click()
  await expect(dialog(page).getByRole('button', { name: /^Egg/ })).toHaveAttribute('aria-pressed', 'true')
  await dialog(page).getByRole('button', { name: 'Cancel' }).click()

  // Add by code with the 123 button: preview, Add & next, an unknown code.
  await page.getByRole('button', { name: 'Add by item code' }).click()
  await expect(dialog(page)).toContainText('Key the 3-digit code printed on the menu, e.g. 101 or 701.')
  for (const k of '404')
    await dialog(page)
      .locator('.keypad button', { hasText: new RegExp(`^${k}$`) })
      .click()
  await expect(dialog(page).locator('.code-preview')).toHaveText('Fruit SaladLKR 650')
  await dialog(page).getByRole('button', { name: 'Add & next' }).click()
  await expect(dialog(page).locator('.hint')).toHaveText('Added: 1 × Fruit Salad')
  for (const k of '999')
    await dialog(page)
      .locator('.keypad button', { hasText: new RegExp(`^${k}$`) })
      .click()
  await expect(dialog(page).locator('.code-preview')).toHaveText('No dish has the code 999.')
  await dialog(page).getByRole('button', { name: 'Done' }).click()

  // Typing digits on a physical keyboard opens Add by code; Enter adds.
  await page.keyboard.type('701', { delay: 80 })
  await expect(dialog(page).locator('.np-display')).toHaveText('701code')
  await page.keyboard.press('Enter')
  await expect(toasts(page).last()).toHaveText('Added 1 × Lion Lager (625 ml).')

  // Search: / focuses, Enter adds the only match and clears the search.
  await page.keyboard.press('/')
  await expect(page.locator('#menu-search')).toBeFocused()
  await page.keyboard.type('lamp')
  await expect(page.locator('.items .item')).toHaveCount(1)
  await page.keyboard.press('Enter')
  await expect(page.locator('#menu-search')).toHaveValue('')
  await expect(line(page, 'Lamprais')).toHaveCount(1)
  await page.locator('#menu-search').fill('zzz')
  await expect(page.locator('.items .empty')).toContainText(
    'No dish matches “zzz”. Try part of the name or the 3-digit code.',
  )
  await page.getByRole('button', { name: 'Clear search' }).last().click()
  await page.locator('#menu-search').blur()

  // A barcode scan adds 1 like a tap; an unknown barcode explains what to do.
  await scan(page, '4792024000105')
  await expect(line(page, 'Bottled water (500 ml)')).toHaveCount(1)
  await scan(page, '4790000000017')
  await expect(toasts(page).last()).toContainText(
    'No item has the barcode 4790000000017. Add it with 123 and its item code, or ask a manager to add this barcode.',
  )
  await expect(toasts(page).last().getByRole('button', { name: 'Add by code' })).toBeVisible()

  // Remove a line, then Undo.
  await line(page, 'Lamprais').getByRole('button', { name: 'Remove Lamprais' }).click()
  await expect(line(page, 'Lamprais')).toHaveCount(0)
  await expect(toasts(page).last()).toContainText('Lamprais removed.')
  await toasts(page).last().getByRole('button', { name: 'Undo' }).click()
  await expect(line(page, 'Lamprais')).toHaveCount(1)

  // Order note.
  await cart(page).getByRole('button', { name: 'Order note' }).click()
  await expect(dialog(page)).toContainText('Printed on every kitchen and bar ticket for this order.')
  await dialog(page).getByRole('textbox', { name: 'Order note' }).fill('Birthday, serve dessert last')
  await dialog(page).getByRole('button', { name: 'Save note' }).click()
  await expect(toasts(page).last()).toHaveText('Order note saved.')
  await expect(cart(page).locator('.note-row')).toHaveText('“Birthday, serve dessert last”')

  // Totals: 900 + 3,000 + 650 + 1,200 + 2,100 + 200 = 8,050; no service on Takeaway; VAT 18% = 1,449.
  const expectTotals = async () => {
    await expect(cart(page).locator('.tsub')).toHaveText(
      'Subtotal8,050.00Service 10%–Discount–VAT 18%1,449.00',
    )
    await expect(cart(page).locator('.ttotal')).toHaveText('TotalLKR 9,499.00')
    await expect(cart(page).locator('.send .count')).toHaveText('6')
    await expect(cart(page).locator('.pay')).toHaveText('Pay LKR 9,499.00')
    await expect(cart(page).locator('.cart-help')).toHaveText(
      '6 new items not sent yet. Send before taking payment.',
    )
  }
  await expectTotals()

  // A reload keeps the cart (terminal database).
  await page.reload()
  await signInAs(page, 'Nimali')
  await expect(cart(page).locator('.line')).toHaveCount(6)
  await expect(cart(page).locator('.note-row')).toHaveText('“Birthday, serve dessert last”')
  await expectTotals()

  // Clear order, with Undo.
  await cart(page).getByRole('button', { name: 'Clear order' }).click()
  await expect(cart(page).locator('.line')).toHaveCount(0)
  await expect(toasts(page).last()).toContainText('Order cleared.')
  await toasts(page).last().getByRole('button', { name: 'Undo' }).click()
  await expect(cart(page).locator('.line')).toHaveCount(6)
})

test('Buffet adds a 10% service charge before VAT', async ({ page, errors: _errors }) => {
  await openOrderScreen(page)
  await page.getByRole('tab', { name: 'Buffet' }).click()
  // The Buffet tab opens the Buffet category (F4); the dishes are under Popular.
  await page.locator('.cats .cat', { hasText: 'Popular' }).click()
  await tile(page, 'Egg Hoppers (2)').click()
  await tile(page, 'Watalappan').click()
  // 1,000 + 100 service; VAT 18% on 1,100 = 198.
  await expect(cart(page).locator('.tsub')).toHaveText(
    'Subtotal1,000.00Service 10%100.00Discount–VAT 18%198.00',
  )
  await expect(cart(page).locator('.ttotal')).toHaveText('TotalLKR 1,298.00')
})

test('fits 1366×768 with the prototype touch sizes and no page scroll', async ({ page, errors: _errors }) => {
  await openOrderScreen(page)
  await page.getByRole('tab', { name: 'Takeaway' }).click()
  for (const name of ['Egg Hoppers (2)', 'Club Sandwich', 'Watalappan', 'Lion Lager (625 ml)'])
    await tile(page, name).click()

  const sizes = await page.evaluate(() => {
    const h = (sel: string) => Math.round(document.querySelector(sel)?.getBoundingClientRect().height ?? 0)
    const w = (sel: string) => Math.round(document.querySelector(sel)?.getBoundingClientRect().width ?? 0)
    return {
      scroll: document.documentElement.scrollHeight - window.innerHeight,
      otype: h('.otype'),
      cat: h('.cat'),
      fkey: h('.fkey'),
      send: h('.cart-actions .send'),
      cats: w('.cats'),
      cart: w('#cart'),
    }
  })
  expect(sizes).toEqual({ scroll: 0, otype: 52, cat: 48, fkey: 40, send: 48, cats: 136, cart: 376 })

  // Keys for later features stay disabled and say so (D3); Customer and the free slot answer.
  await expect(page.getByRole('button', { name: 'Hold' })).toBeDisabled()
  await expect(page.getByRole('button', { name: 'Hold' })).toHaveAttribute(
    'title',
    'Comes with a later update.',
  )
  await expect(page.getByRole('button', { name: 'Reprint' })).toHaveAttribute('title', 'Nothing sent yet')
  await page.getByRole('button', { name: 'Customer (planned)' }).click()
  await expect(toasts(page).last()).toHaveText(
    'Customer is planned for Loyalty (phase 8). Its button is already in place.',
  )
})
