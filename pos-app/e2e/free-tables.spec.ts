/*
 * F7 free-tables bar (spec §7; prototype tableBarHTML, tsec, quick-table) on the seeded floor
 * (TableSeeder: Indoor T1–T8, Terrace P1–P6, Bar counter B1–B4). Light and dark, 1366×768.
 */
import type { Page } from '@playwright/test'
import { expect, pairTerminal, signInAs, test } from './fixtures'

const toasts = (page: Page) => page.locator('#toasts .toast')
const bar = (page: Page) => page.getByRole('group', { name: 'Free tables' })
const dish = (page: Page, name: string) =>
  page.locator('.item', { has: page.locator('.item-name', { hasText: name }) })

type Shape = 'rect' | 'round' | 'u_shape' | 't_shape' | 'long'

/* The seeded floor (backend TableSeeder), section by section. */
const SEEDED: Array<[string, Array<[string, number, Shape]>]> = [
  [
    'Indoor',
    [
      ['T1', 2, 'rect'],
      ['T2', 4, 'round'],
      ['T3', 4, 'rect'],
      ['T4', 6, 'u_shape'],
      ['T5', 4, 'round'],
      ['T6', 2, 'rect'],
      ['T7', 6, 'long'],
      ['T8', 6, 't_shape'],
    ],
  ],
  [
    'Terrace',
    [
      ['P1', 4, 'round'],
      ['P2', 4, 'round'],
      ['P3', 2, 'rect'],
      ['P4', 2, 'rect'],
      ['P5', 6, 'u_shape'],
      ['P6', 4, 'round'],
    ],
  ],
  [
    'Bar counter',
    [
      ['B1', 2, 'long'],
      ['B2', 2, 'long'],
      ['B3', 2, 'long'],
      ['B4', 2, 'long'],
    ],
  ],
]

/** The spec's example, "Indoor 3 | Terrace 4 | Bar counter 3"; P2 is waiting to pay. */
const BUSY = ['T1', 'T2', 'T3', 'T5', 'T6', 'P1', 'P2', 'B1']

async function mockFloor(page: Page, busy: string[] = BUSY) {
  const taken = new Map<string, { id: string; number: string; status: string }>(
    busy.map((code, i) => [
      code,
      { id: `ORD${100 + i}`, number: `A-0${100 + i}`, status: code === 'P2' ? 'bill_printed' : 'open' },
    ]),
  )
  let seq = 119
  await page.route('**/api/tables', (route) =>
    route.fulfill({
      json: {
        data: {
          sections: SEEDED.map(([name, tables], s) => ({
            id: `S${s + 1}`,
            name,
            tables: tables.map(([code, seats, shape]) => {
              const o = taken.get(code)
              return {
                id: `id-${code}`,
                code,
                seats,
                shape,
                status: o ? (o.status === 'bill_printed' ? 'bill_printed' : 'occupied') : 'free',
                order: o
                  ? {
                      ...o,
                      guests: 2,
                      opened_at: new Date().toISOString(),
                      total: '4180.00',
                      tables: [code],
                    }
                  : null,
              }
            }),
          })),
        },
      },
    }),
  )
  await page.route('**/api/tables/*/seat', async (route) => {
    const code = route
      .request()
      .url()
      .match(/id-([A-Z]\d)/)![1]!
    if (taken.has(code)) {
      await route.fulfill({ status: 422, json: { message: `Table ${code} is no longer free.` } })
      return
    }
    const seats = SEEDED.flatMap(([, t]) => t).find((t) => t[0] === code)![1]
    const o = { id: `ORD${++seq}`, number: `A-0${seq}`, status: 'open' }
    taken.set(code, o)
    await route.fulfill({
      status: 201,
      json: {
        data: {
          ...o,
          label: `Table ${code}`,
          order_type: 'dine_in',
          guests: Math.min(2, seats),
          total: '0.00',
        },
      },
    })
  })
  /** Another terminal seats a table: this one's floor is not told yet. */
  return {
    takeElsewhere: (code: string) => taken.set(code, { id: 'ORD999', number: 'A-0999', status: 'open' }),
  }
}

async function openOrderScreen(page: Page, busy?: string[]) {
  await pairTerminal(page)
  const floor = await mockFloor(page, busy)
  await page.goto('/order')
  await signInAs(page, 'Nimali')
  await expect(page.locator('.items .item').first()).toBeVisible()
  return floor
}

test('the bar lists the free tables of each section, Dine-in only', async ({ page, errors: _errors }) => {
  await openOrderScreen(page)
  await expect(bar(page).locator('.lbl')).toHaveText('Free tables')
  await expect(bar(page).getByRole('tab')).toHaveText(['Indoor 3', 'Terrace 4', 'Bar counter 3'])
  await expect(bar(page).getByRole('tab', { name: 'Indoor 3' })).toHaveAttribute('aria-selected', 'true')
  await expect(bar(page).locator('.tbtn')).toHaveText(['T46 seats', 'T76 seats', 'T86 seats'])
  const t4 = bar(page).locator('.tbtn').first()
  await expect(t4).toHaveAttribute('title', 'U-shape (curved) table, 6 seats')
  await expect(t4).toHaveAccessibleName('Open table T4, U-shape (curved) table, 6 seats')
  await expect(t4.locator('.tshape-ic svg')).toBeVisible()
  await expect(t4).toHaveCSS('min-height', '44px')

  // Busy and waiting-to-pay tables are left out.
  await bar(page).getByRole('tab', { name: 'Terrace 4' }).click()
  await expect(bar(page).locator('.tbtn .tbtn-top')).toHaveText(['P3', 'P4', 'P5', 'P6'])

  // The page never scrolls (spec §14).
  expect(await page.evaluate(() => document.documentElement.scrollHeight <= window.innerHeight)).toBe(true)

  await page.getByRole('tab', { name: 'Takeaway' }).click()
  await expect(bar(page)).toHaveCount(0)
  await page.getByRole('tab', { name: 'Dine-in' }).click()
  // The chosen section is kept.
  await expect(bar(page).getByRole('tab', { name: 'Terrace 4' })).toHaveAttribute('aria-selected', 'true')
})

test('tap a free table: a new order sits there at once', async ({ page, errors: _errors }) => {
  await openOrderScreen(page)
  await bar(page)
    .getByRole('button', { name: /^Open table T4,/ })
    .click()
  await expect(toasts(page).last()).toContainText(
    'Table T4 opened: U-shape (curved) table, 6 seats. Order A-0120.',
  )
  await expect(page.locator('#cart-title')).toHaveText('Table T4')
  await expect(page.locator('.ctx-note')).toContainText('Indoor, U-shape (curved) table, 6 seats, opened ')
  await expect(bar(page).getByRole('tab', { name: 'Indoor 2' })).toBeVisible()
  await expect(bar(page).locator('.tbtn .tbtn-top')).toHaveText(['T7', 'T8'])

  // With dishes on the order, the next table leaves it open.
  await dish(page, 'Egg Hoppers (2)').click()
  await bar(page)
    .getByRole('button', { name: /^Open table T7,/ })
    .click()
  await expect(toasts(page)).toHaveText([
    'Table T7 opened: Long (I-shape) table, 6 seats. Order A-0121.',
    'Table T4 stays open under Open orders.',
  ])
  await expect(page.locator('#cart-title')).toHaveText('Table T7')

  // An empty order (T7) gets no such toast.
  await bar(page)
    .getByRole('button', { name: /^Open table T8,/ })
    .click()
  await expect(toasts(page).last()).toHaveText('Table T8 opened: T-shape table, 6 seats. Order A-0122.')
})

test('a table taken on another terminal is refused', async ({ page, errors }) => {
  const floor = await openOrderScreen(page)
  floor.takeElsewhere('T7')
  await bar(page)
    .getByRole('button', { name: /^Open table T7,/ })
    .click()
  await expect(toasts(page).last()).toHaveText('Table T7 is no longer free.')
  // The bar catches up with the floor.
  await expect(bar(page).locator('.tbtn .tbtn-top')).toHaveText(['T4', 'T8'])
  await expect(page.locator('.ctx-main')).toContainText('No table yet')

  // The browser itself logs the refusal's 422 answer; that one entry is expected, nothing else.
  expect(errors).toEqual([
    'Failed to load resource: the server responded with a status of 422 (Unprocessable Entity)',
  ])
  errors.length = 0
})

test('a section with no free table says so', async ({ page, errors: _errors }) => {
  await openOrderScreen(page, [...BUSY, 'B2', 'B3', 'B4'])
  await bar(page).getByRole('tab', { name: 'Bar counter 0' }).click()
  await expect(bar(page).locator('.tbar-empty')).toHaveText('No free tables in Bar counter.')
})
