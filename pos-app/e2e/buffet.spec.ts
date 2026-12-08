/*
 * F4 buffet (spec §4; prototype ctxHTML buffet, buffetSync, bufcount, bufsession, addItem's
 * buffet branch, remove-line), against the mocked API in fixtures.ts. Light and dark.
 */
import type { Page } from '@playwright/test'
import { expect, pairTerminal, signInAs, test } from './fixtures'

const ctx = (page: Page) => page.locator('.ctx')
const cart = (page: Page) => page.locator('.cart')
const title = (page: Page) => page.locator('#cart-title')
const chip = (page: Page, name: string) => ctx(page).getByRole('button', { name, exact: true })
const lines = (page: Page) =>
  cart(page)
    .locator('.line')
    .evaluateAll((els) =>
      els.map((el) =>
        [
          el.querySelector('.line-name')?.textContent,
          el.querySelector('.qty')?.textContent,
          el.querySelector('.line-amt')?.textContent,
        ].join(' '),
      ),
    )
const line = (page: Page, name: string) =>
  cart(page).locator('.line', { has: page.locator('.line-name', { hasText: name }) })
const tile = (page: Page, name: string) => page.locator('.items .item', { hasText: name })

async function openBuffet(page: Page, time: string) {
  await page.clock.setFixedTime(new Date(`2026-12-08T${time}:00`))
  await pairTerminal(page)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await expect(page.locator('.items .item').first()).toBeVisible()
  await page.getByRole('tab', { name: 'Buffet', exact: true }).click()
}

test('covers follow the counters and the session, at the top of the cart', async ({
  page,
  errors: _errors,
}) => {
  test.slow()
  await openBuffet(page, '13:00')

  // The tab opens the Buffet category; Lunch is running at 13:00.
  await expect(page.locator('.cats .cat.on')).toContainText('Buffet')
  await expect(chip(page, 'Lunch')).toHaveClass(/\bon\b/)
  await expect(chip(page, 'Lunch')).toHaveAttribute('title', '12:00 to 15:30')
  await expect(chip(page, 'Dinner')).toHaveAttribute('title', '19:00 to 22:30')
  await expect(ctx(page)).toContainText('LKR 3,500 adult, LKR 1,800 child')
  await expect(title(page)).toHaveText('Lunch buffet')

  // Adults + + and Children +: covers on top, Send stays off (covers are never sent).
  await page.getByRole('button', { name: 'One more adults' }).click()
  await page.getByRole('button', { name: 'One more adults' }).click()
  await page.getByRole('button', { name: 'One more children' }).click()
  await expect(page.getByLabel('Adults', { exact: true })).toContainText('2')
  await expect
    .poll(() => lines(page))
    .toEqual(['Lunch buffet, adult × 2 7,000', 'Lunch buffet, child × 1 1,800'])
  await expect(line(page, 'Lunch buffet, adult').locator('.chip')).toHaveText('Buffet')
  await expect(cart(page).getByRole('button', { name: /Send to kitchen/ })).toBeDisabled()

  // A drink goes under the covers.
  await page.getByLabel('Search dishes').fill('King Coconut')
  await tile(page, 'King Coconut').click()
  await expect
    .poll(() => lines(page))
    .toEqual(['Lunch buffet, adult × 2 7,000', 'Lunch buffet, child × 1 1,800', 'King Coconut −1+ 400'])

  // Dinner: the covers move to Dinner's dishes and prices.
  await chip(page, 'Dinner').click()
  await expect(page.locator('#toasts .toast').last()).toHaveText(/Dinner buffet prices applied\./)
  await expect(ctx(page)).toContainText('LKR 4,500 adult, LKR 2,200 child')
  await expect(title(page)).toHaveText('Dinner buffet')
  await expect
    .poll(() => lines(page))
    .toEqual(['Dinner buffet, adult × 2 9,000', 'Dinner buffet, child × 1 2,200', 'King Coconut −1+ 400'])

  // A Lunch card switches back and raises that counter, like +.
  await page.getByLabel('Search dishes').fill('')
  await tile(page, 'Lunch buffet, adult').click()
  await expect(page.locator('#toasts .toast').last()).toHaveText(/Lunch buffet prices applied\./)
  await expect(chip(page, 'Lunch')).toHaveClass(/\bon\b/)
  await expect
    .poll(() => lines(page))
    .toEqual(['Lunch buffet, adult × 3 10,500', 'Lunch buffet, child × 1 1,800', 'King Coconut −1+ 400'])

  // × on the child line: Children goes to 0.
  await cart(page).getByRole('button', { name: 'Remove Lunch buffet, child' }).click()
  await expect(page.locator('#toasts .toast').last()).toHaveText(/Lunch buffet, child removed\./)
  await expect(page.getByLabel('Children', { exact: true })).toContainText('0')
  await expect.poll(() => lines(page)).toEqual(['Lunch buffet, adult × 3 10,500', 'King Coconut −1+ 400'])
})

test('a new buffet order starts with Dinner from 17:00', async ({ page, errors: _errors }) => {
  await openBuffet(page, '17:00')

  await expect(chip(page, 'Dinner')).toHaveClass(/\bon\b/)
  await expect(title(page)).toHaveText('Dinner buffet')
})
