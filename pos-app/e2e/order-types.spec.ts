/*
 * F3 order types and guest details (spec §3, §3.1; prototype ctxHTML, orderLabelRaw,
 * guestExtraHTML), against the mocked API in fixtures.ts. Light and dark.
 */
import type { Page } from '@playwright/test'
import { CONFIG, expect, pairTerminal, signInAs, test } from './fixtures'

const ctx = (page: Page) => page.locator('.ctx')
const title = (page: Page) => page.locator('#cart-title')
const tab = (page: Page, name: string) => page.getByRole('tab', { name, exact: true })
const field = (page: Page, label: string) => ctx(page).getByLabel(label, { exact: true })
const saveChip = (page: Page) => ctx(page).getByRole('button', { name: 'Save to guest list' })

async function openOrderScreen(page: Page, config: object = CONFIG) {
  await pairTerminal(page, config)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await expect(page.locator('.items .item').first()).toBeVisible()
}

test('each type shows its own fields, the title follows the typing, and each order keeps its details', async ({
  page,
  errors: _errors,
}) => {
  test.slow()
  await openOrderScreen(page)

  // Takeaway: Name, Phone and the chip, disabled until both are typed.
  await tab(page, 'Takeaway').click()
  await expect(field(page, 'Name')).toHaveAttribute('placeholder', 'e.g. Kasun')
  await expect(field(page, 'Phone')).toHaveAttribute('placeholder', '07X XXX XXXX')
  await expect(title(page)).toHaveText('Takeaway')
  await expect(saveChip(page)).toBeDisabled()
  await expect(saveChip(page)).toHaveAttribute('title', 'Enter a name and phone first.')
  await field(page, 'Name').fill('Nuwan')
  await expect(title(page)).toHaveText('Takeaway Nuwan')
  await field(page, 'Phone').fill('076 555 1212')
  await expect(saveChip(page)).toBeEnabled()
  await expect(saveChip(page)).toHaveAttribute(
    'title',
    'Only when the guest agrees. Their name and phone are kept for next time.',
  )
  await saveChip(page).click()
  await expect(saveChip(page)).toHaveAttribute('aria-pressed', 'true')
  await expect(ctx(page)).not.toContainText('Saved guest')

  // Pickup: the time goes into the title.
  await tab(page, 'Pickup').click()
  await expect(title(page)).toHaveText('Pickup')
  await field(page, 'Name').fill('Kasun')
  await field(page, 'Pickup at').fill('20:15')
  await expect(field(page, 'Pickup at')).toHaveAttribute('placeholder', 'e.g. 20:15')
  await expect(title(page)).toHaveText('Pickup Kasun at 20:15')

  // Delivery: the wide Address field.
  await tab(page, 'Delivery').click()
  await expect(field(page, 'Name')).toHaveAttribute('placeholder', 'e.g. Dilani')
  await expect(field(page, 'Address')).toHaveAttribute('placeholder', 'No. 12, Galle Road, Colombo 03')
  await expect(ctx(page).locator('.fi.wide')).toContainText('Address')
  await field(page, 'Name').fill('Dilani')
  await expect(title(page)).toHaveText('Delivery Dilani')

  // PickMe and Uber Eats: the platform's order no. and the rider note.
  await tab(page, 'PickMe').click()
  await expect(field(page, 'PickMe order no.')).toHaveAttribute('placeholder', 'PM-00000')
  await expect(field(page, 'Rider note')).toHaveAttribute('placeholder', 'Rider pickup')
  await expect(ctx(page)).toContainText('Imports automatically when the integration is on')
  await expect(saveChip(page)).toHaveCount(0)
  await field(page, 'PickMe order no.').fill('PM-58213')
  await expect(title(page)).toHaveText('PickMe PM-58213')
  await tab(page, 'Uber Eats').click()
  await expect(field(page, 'Uber Eats order no.')).toHaveAttribute('placeholder', 'UE-XXXX')
  await field(page, 'Uber Eats order no.').fill('UE-7F3K')
  await expect(title(page)).toHaveText('Uber Eats UE-7F3K')

  // Room service: the note; the checked-in rooms come with room booking (F12).
  await tab(page, 'Room service').click()
  await expect(ctx(page)).toContainText('Deliver to')
  await expect(ctx(page)).toContainText('Checked-in rooms only. The bill can go on the room account.')
  await expect(title(page)).toHaveText('Room service')

  // Back to Takeaway: the details are still there, and survive a reload.
  await tab(page, 'Takeaway').click()
  await expect(field(page, 'Name')).toHaveValue('Nuwan')
  await expect(saveChip(page)).toHaveAttribute('aria-pressed', 'true')
  await page.reload()
  await signInAs(page, 'Nimali')
  await expect(title(page)).toHaveText('Takeaway Nuwan')
  await expect(field(page, 'Phone')).toHaveValue('076 555 1212')

  // The page never scrolls (spec §14).
  expect(await page.evaluate(() => document.scrollingElement!.scrollHeight <= window.innerHeight)).toBe(true)
})

test('a saved guest is offered by phone and fills the details', async ({ page, errors: _errors }) => {
  await openOrderScreen(page)
  await tab(page, 'Delivery').click()

  await field(page, 'Phone').fill('077 123 4567')
  await expect(ctx(page)).toContainText('Saved guest: Kasun Perera.')
  await ctx(page).getByRole('button', { name: 'Use these details' }).click()
  await expect(field(page, 'Name')).toHaveValue('Kasun Perera')
  await expect(field(page, 'Address')).toHaveValue('No. 45, Temple Road, Mount Lavinia')
  await expect(saveChip(page)).toHaveAttribute('aria-pressed', 'true')
  await expect(ctx(page)).not.toContainText('Saved guest')
  await expect(title(page)).toHaveText('Delivery Kasun Perera')

  // No match: nothing shows.
  await field(page, 'Phone').fill('077 999 9999')
  await page.waitForTimeout(600)
  await expect(ctx(page)).not.toContainText('Saved guest')
})

test('Dine-in without the Tables module takes a table no. or name and the guests', async ({
  page,
  errors: _errors,
}) => {
  await openOrderScreen(page, {
    ...CONFIG,
    // The server leaves Room service out without the Rooms module (TerminalConfigResource).
    outlet: {
      ...CONFIG.outlet,
      order_types: CONFIG.outlet.order_types.filter((t) => t.type !== 'room_service'),
    },
    installation: {
      ...CONFIG.installation,
      edition: 'pos_lite',
      modules: { tables: false, rooms: false, kds: false },
    },
  })

  await expect(tab(page, 'Room service')).toHaveCount(0)
  await tab(page, 'Takeaway').click()
  await tab(page, 'Dine-in').click()
  await expect(ctx(page)).not.toContainText('No table yet')
  await expect(ctx(page).getByLabel('Table number or name')).toHaveAttribute('placeholder', 'e.g. 5 or Kasun')
  await ctx(page).getByLabel('Table number or name').fill('5')
  await expect(title(page)).toHaveText('Dine-in 5')

  const guests = ctx(page).getByLabel('Guests', { exact: true })
  await expect(guests).toContainText('0')
  await guests.getByRole('button', { name: 'More guests' }).click()
  await guests.getByRole('button', { name: 'More guests' }).click()
  await expect(guests).toContainText('2')
  await guests.getByRole('button', { name: 'Fewer guests' }).click()
  await expect(guests).toContainText('1')
  await guests.getByRole('button', { name: 'Fewer guests' }).click()
  await expect(guests).toContainText('1')
})
