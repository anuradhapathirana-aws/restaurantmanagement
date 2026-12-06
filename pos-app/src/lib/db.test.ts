import { describe, expect, it } from 'vitest'
import { assertNoSecrets, createDexieDb } from './db'

let n = 0
const freshDb = () => createDexieDb(`test-${++n}`)

describe('terminal database (architecture-plan §3.3a)', () => {
  it('caches values by area and key', async () => {
    const db = freshDb()
    await db.put('config', 'terminal', { code: 'POS-01' })
    expect(await db.get('config', 'terminal')).toEqual({ code: 'POS-01' })
    expect(await db.get('cart', 'terminal')).toBeUndefined()
    await db.remove('config', 'terminal')
    expect(await db.get('config', 'terminal')).toBeUndefined()
  })

  it('keeps the outbox in the order it was written, each with its own Idempotency-Key', async () => {
    const db = freshDb()
    const send = await db.enqueue({ method: 'POST', path: 'orders/1/send', body: { lines: [1] } })
    const pay = await db.enqueue({ method: 'POST', path: 'orders/1/pay', body: { amount: '1650.00' } })

    expect(send.key).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
    expect(send.key).not.toBe(pay.key)
    expect((await db.pending()).map((e) => e.path)).toEqual(['orders/1/send', 'orders/1/pay'])

    await db.markDone(send.key)
    await db.markFailed(pay.key, 'Rejected')
    expect(await db.pending()).toEqual([])
  })

  it('counts its own sequences without repeating', async () => {
    const db = freshDb()
    const numbers = await Promise.all([
      db.nextSequence('kot'),
      db.nextSequence('kot'),
      db.nextSequence('kot'),
    ])
    expect(numbers.sort()).toEqual([1, 2, 3])
    expect(await db.nextSequence('bot')).toBe(1)
  })

  it('never stores PINs, card data or tokens', async () => {
    const db = freshDb()
    await expect(
      db.enqueue({ method: 'POST', path: 'approvals', body: { reason: 'x', pin: '1234' } }),
    ).rejects.toThrow('never stores "pin"')
    await expect(db.put('session', 'device', { token: 'abc' })).rejects.toThrow()
    expect(() => assertNoSecrets({ payments: [{ card_number: '4111' }] })).toThrow('payments.0.card_number')
    expect(() => assertNoSecrets({ pinned: true, amount: '10.00' })).not.toThrow()
  })
})
