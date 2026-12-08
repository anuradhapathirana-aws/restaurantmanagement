/*
 * F6 floor plan (spec §6; prototype tablesView, seat, move-table, clear, merge-do, split-do,
 * unmerge) against a small mocked floor server. Light and dark, 1366×768.
 */
import type { Page } from '@playwright/test'
import { expect, MENU, pairTerminal, signInAs, test } from './fixtures'

const toasts = (page: Page) => page.locator('#toasts .toast')
const tileOf = (page: Page, code: string) =>
  page.locator('.tile', { has: page.locator('.tname', { hasText: new RegExp(`^${code},`) }) })

type Shape = 'rect' | 'round' | 'u_shape' | 't_shape' | 'long'
interface MockOrder {
  id: string
  number: string
  guests: number
  tables: string[]
  lines: Array<{ id: string; name: string; quantity: number }>
}

/* The prototype's Indoor section (T1–T8) is enough for these flows. */
const TABLES: Array<[string, number, Shape]> = [
  ['T1', 2, 'rect'],
  ['T2', 4, 'round'],
  ['T3', 4, 'rect'],
  ['T4', 6, 'u_shape'],
  ['T5', 4, 'round'],
  ['T6', 2, 'rect'],
  ['T7', 6, 'long'],
  ['T8', 6, 't_shape'],
]

async function mockFloor(page: Page) {
  const orders = new Map<string, MockOrder>()
  let seq = 119
  const orderAt = (code: string) => [...orders.values()].find((o) => o.tables.includes(code))
  const header = (o: MockOrder) => ({
    id: o.id,
    number: o.number,
    label: `Table ${o.tables.join(' + ')}`,
    order_type: 'dine_in',
    status: 'open',
    guests: o.guests,
    total: '4180.00',
  })
  const json = (data: unknown) => ({ json: { data } })

  await page.route('**/api/tables', (route) =>
    route.fulfill(
      json({
        sections: [
          {
            id: 'S1',
            name: 'Indoor',
            tables: TABLES.map(([code, seats, shape]) => {
              const o = orderAt(code)
              return {
                id: `id-${code}`,
                code,
                seats,
                shape,
                status: o ? 'occupied' : 'free',
                order: o
                  ? {
                      id: o.id,
                      number: o.number,
                      status: 'open',
                      guests: o.guests,
                      opened_at: new Date().toISOString(),
                      total: '4180.00',
                      tables: o.tables,
                    }
                  : null,
              }
            }),
          },
        ],
      }),
    ),
  )
  await page.route('**/api/tables/*/seat', async (route) => {
    const code = route
      .request()
      .url()
      .match(/id-(T\d)/)![1]!
    const seats = TABLES.find((t) => t[0] === code)![1]
    const o: MockOrder = {
      id: `ORD${++seq}`,
      number: `A-0${seq}`,
      guests: Math.min(2, seats),
      tables: [code],
      lines: [],
    }
    orders.set(o.id, o)
    await route.fulfill({ status: 201, ...json(header(o)) })
  })
  await page.route('**/api/tables/merge', async (route) => {
    const ids = (route.request().postDataJSON() as { table_ids: string[] }).table_ids.map((id) => id.slice(3))
    const base = ids.map(orderAt).find(Boolean)!
    for (const code of ids) {
      const o = orderAt(code)
      if (o && o !== base) {
        base.lines.push(...o.lines)
        base.guests += o.guests
        orders.delete(o.id)
      }
      if (!base.tables.includes(code)) base.tables.push(code)
    }
    base.tables.sort()
    await route.fulfill(json(header(base)))
  })
  await page.route(/\/api\/orders\/ORD\d+(\/[a-z-]+)?$/, async (route) => {
    const [, id, action] = route
      .request()
      .url()
      .match(/orders\/(ORD\d+)(?:\/([a-z-]+))?$/)!
    const o = orders.get(id!)!
    if (!action) {
      await route.fulfill(
        json({
          ...header(o),
          note: null,
          customer_name: null,
          opened_at: new Date().toISOString(),
          tables: o.tables.map((c) => `id-${c}`),
          lines: o.lines.map((l) => {
            const item = MENU.items.find((i) => i.name === l.name)!
            return {
              id: l.id,
              menu_item_id: item.id,
              kind: 'item',
              guest_kind: null,
              code: item.code,
              name: l.name,
              quantity: l.quantity,
              unit_price: '1650.00',
              modifiers: [],
              note: null,
              station_id: item.station_id,
              status: 'sent',
              ticket: 'KOT-0001',
              tax_rate_id: 'TAX',
              tax_rate: '18.00',
              discount_percent: '0',
            }
          }),
        }),
      )
      return
    }
    const body = route.request().postDataJSON() as {
      table_id?: string
      moves?: Array<{ line_id: string; quantity: number }>
    }
    if (action === 'move-table') {
      const from = o.tables.join(' + ')
      o.tables = [body.table_id!.slice(3)]
      await route.fulfill(json({ order: header(o), from, to: o.tables[0] }))
    } else if (action === 'release') {
      orders.delete(o.id)
      await route.fulfill(json({ tables: o.tables.join(' + ') }))
    } else if (action === 'separate-tables') {
      const freed = o.tables.slice(1)
      o.tables = o.tables.slice(0, 1)
      await route.fulfill(json({ freed: freed.join(', '), kept: o.tables[0] }))
    } else if (action === 'move-items') {
      const to = body.table_id!.slice(3)
      const dest: MockOrder = orderAt(to) ?? {
        id: `ORD${++seq}`,
        number: `A-0${seq}`,
        guests: 1,
        tables: [to],
        lines: [],
      }
      orders.set(dest.id, dest)
      let count = 0
      for (const m of body.moves!) {
        const line = o.lines.find((l) => l.id === m.line_id)!
        line.quantity -= m.quantity
        dest.lines.push({ id: `${line.id}-m`, name: line.name, quantity: m.quantity })
        count += m.quantity
      }
      o.lines = o.lines.filter((l) => l.quantity > 0)
      await route.fulfill(
        json({ count, from: o.tables.join(' + '), to, from_order: header(o), to_order: header(dest) }),
      )
    }
  })
  return { orders }
}

async function openFloor(page: Page) {
  await pairTerminal(page)
  const floor = await mockFloor(page)
  await page.goto('/tables')
  await signInAs(page, 'Nimali')
  await expect(page.locator('.tables-view h1')).toHaveText('Floor plan')
  return floor
}

test('floor plan: toolbar, sections and tiles as the prototype', async ({ page, errors: _errors }) => {
  await openFloor(page)
  await expect(page.locator('.ttl p')).toHaveText('0 occupied, 8 free, 0 waiting to pay, 0 reserved')
  await expect(page.locator('.legend.shapes .lg')).toHaveText([
    'Rectangle',
    'Round (O)',
    'U-shape',
    'T-shape',
    'I-shape',
  ])
  await expect(page.locator('.section h2')).toHaveText('Indoor 0 of 8 in use')
  await expect(page.getByRole('button', { name: 'Reserve a table' })).toBeDisabled()
  const t4 = tileOf(page, 'T4')
  await expect(t4).toHaveAttribute('title', 'T4: U-shape (curved) table, 6 seats')
  await expect(t4).toHaveClass(/wide/)
  await expect(t4.locator('.tshape')).toHaveText('U-shape (curved)')
  await expect(t4.locator('.tmid')).toHaveText('Ready for guests')
  // The page never scrolls (spec §14).
  expect(await page.evaluate(() => document.documentElement.scrollHeight <= window.innerHeight)).toBe(true)
})

test('seat a table, Move table, then Release table', async ({ page, errors: _errors }) => {
  await openFloor(page)
  await tileOf(page, 'T4').click()
  await expect(toasts(page).last()).toContainText(
    'Table T4 opened: U-shape (curved) table, 6 seats. Order A-0120.',
  )
  await expect(page).toHaveURL(/\/order$/)
  await expect(page.locator('.ctx-main')).toContainText('TableT4')
  await expect(page.locator('.ctx-note')).toContainText('Indoor, U-shape (curved) table, 6 seats, opened ')
  await expect(page.locator('#cart-title')).toHaveText('Table T4')

  await page.getByRole('button', { name: 'Move table' }).click()
  await expect(page.locator('.banner')).toContainText('Choose a free table to move order A-0120 to.')
  await expect(page.locator('.rbtn .badge')).toHaveText('1')
  await tileOf(page, 'T4').click()
  await expect(toasts(page).last()).toContainText('Choose a free table to move the order to.')
  await tileOf(page, 'T1').click()
  await expect(toasts(page).last()).toContainText('Order A-0120 moved from T4 to T1.')
  await expect(page.locator('#cart-title')).toHaveText('Table T1')

  await page.getByRole('button', { name: 'Release table' }).click()
  await expect(toasts(page).last()).toContainText('Table T1 released.')
  await expect(page.locator('.ctx-main')).toContainText('No table yet')
})

test('a dish tapped with no table asks for one first', async ({ page, errors: _errors }) => {
  await openFloor(page)
  await page.locator('.rbtn', { hasText: 'Order' }).click()
  await page.locator('.item').first().click()
  await expect(toasts(page).last()).toContainText('Select a table first, then add dishes.')
  await expect(page.locator('.banner')).toContainText('Choose a table for the new dine-in order.')
  await page.getByRole('button', { name: 'Cancel' }).click()
  await expect(page).toHaveURL(/\/order$/)

  // Leaving the floor plan mid-pick ends the pick (prototype fromHash).
  await page.locator('.item').first().click()
  await expect(page.locator('.banner')).toBeVisible()
  await page.locator('.rbtn', { hasText: 'Order' }).click()
  await page.locator('.rbtn', { hasText: 'Tables' }).click()
  await expect(page.locator('.tables-view h1')).toHaveText('Floor plan')
  await expect(page.locator('.banner')).toHaveCount(0)
})

test('merge tables, move items and separate tables', async ({ page, errors: _errors }) => {
  const floor = await openFloor(page)
  await tileOf(page, 'T7').click()
  await expect(page).toHaveURL(/\/order$/)
  const kottu = MENU.items.find((i) => i.station_id)!
  ;[...floor.orders.values()][0]!.lines.push({ id: 'L1', name: kottu.name, quantity: 3 })
  await page.locator('.rbtn', { hasText: 'Tables' }).click()

  await page.getByRole('button', { name: 'Merge tables' }).click()
  await expect(page.locator('.banner')).toContainText('Tap the tables to join.')
  await tileOf(page, 'T7').click()
  await tileOf(page, 'T8').click()
  await expect(page.locator('.mergebar')).toContainText('Selected: T7, T8')
  await page.getByRole('button', { name: 'Merge 2 tables' }).click()
  await expect(toasts(page).last()).toContainText('Tables T7 + T8 merged. One bill: LKR 4,180.')
  await expect(tileOf(page, 'T8').locator('.tmid')).toContainText('Merged with T7')

  await page.getByRole('button', { name: 'Move items' }).click()
  await tileOf(page, 'T7').click()
  const dialog = page.getByRole('dialog')
  await expect(dialog.locator('h2')).toHaveText('Move items from table T7 + T8')
  await dialog.getByRole('button', { name: 'Move one more' }).click()
  await dialog.getByRole('button', { name: 'Move one more' }).click()
  await dialog.locator('#split-dest').selectOption({ label: 'T2, Indoor, Round, 4 seats, free' })
  await dialog.getByRole('button', { name: 'Move 2 items to T2' }).click()
  await expect(toasts(page).last()).toContainText('2 items moved from T7 + T8 to T2.')

  await tileOf(page, 'T8').click()
  await page.getByRole('dialog').getByRole('button', { name: 'Separate tables' }).click()
  await expect(toasts(page).last()).toContainText('T8 free again. All items stay on T7.')
  await expect(tileOf(page, 'T8').locator('.tpill')).toHaveText('Free')
})

test('Clear frees the table once Undo is no longer offered', async ({ page, errors: _errors }) => {
  const floor = await openFloor(page)
  await tileOf(page, 'T2').click()
  await expect(page).toHaveURL(/\/order$/)
  await page.locator('.item', { has: page.locator('.item-name', { hasText: 'Egg Hoppers (2)' }) }).click()
  await page.getByRole('button', { name: 'Clear order' }).click()
  await expect(toasts(page).last()).toContainText('Order cleared and table T2 released.')
  await toasts(page).last().getByRole('button', { name: 'Undo' }).click()
  await expect(page.locator('#cart-title')).toHaveText('Table T2')
  // Undo kept the table: nothing was released on the server.
  expect(floor.orders.size).toBe(1)

  await page.getByRole('button', { name: 'Clear order' }).click()
  await expect(page.locator('.ctx-main')).toContainText('No table yet')
  await expect.poll(() => floor.orders.size, { timeout: 10_000 }).toBe(0)
})
