/* The terminal's outbox (architecture-plan §3.3a): saved first, sent in order, never twice. */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from './api'
import { createDexieDb, type TerminalDb } from './db'

const apiMock = vi.hoisted(() => vi.fn())
let db: TerminalDb
let n = 0

vi.mock('./api', async (actual) => ({ ...(await actual<typeof import('./api')>()), api: apiMock }))
vi.mock('./db', async (actual) => ({ ...(await actual<typeof import('./db')>()), terminalDb: () => db }))

const { flushOutbox, onOutbox, sendThroughOutbox } = await import('./outbox')

describe('outbox', () => {
  beforeEach(() => {
    db = createDexieDb(`outbox-${++n}`)
    apiMock.mockReset()
  })

  it('sends each write with its own Idempotency-Key and tells the feature the answer', async () => {
    const done = vi.fn()
    onOutbox('orders/send', { done })
    apiMock.mockResolvedValue({ data: { ok: true } })

    const result = await sendThroughOutbox({ method: 'POST', path: 'orders/send', body: { a: 1 } })

    expect(result).toEqual({ status: 'done', body: { data: { ok: true } } })
    expect(apiMock).toHaveBeenCalledWith('orders/send', {
      method: 'POST',
      body: { a: 1 },
      idempotencyKey: expect.stringMatching(/^[0-9A-HJKMNP-TV-Z]{26}$/),
    })
    expect(done).toHaveBeenCalledOnce()
    expect(await db.pending()).toEqual([])
  })

  it('keeps everything, in order, while the server cannot be reached', async () => {
    apiMock.mockRejectedValue(new ApiError('network', 0, 'offline'))
    await db.enqueue({ method: 'POST', path: 'orders/send', body: 1 })
    const second = await sendThroughOutbox({ method: 'POST', path: 'orders/send', body: 2 })

    expect(second).toEqual({ status: 'waiting' })
    expect(apiMock).toHaveBeenCalledOnce()
    expect((await db.pending()).map((e) => e.body)).toEqual([1, 2])

    apiMock.mockResolvedValue({})
    const results = await flushOutbox()
    expect([...results.values()].map((r) => r.status)).toEqual(['done', 'done'])
    expect(apiMock.mock.calls.map((c) => c[1].body)).toEqual([1, 1, 2])
  })

  it('waits on 409 (the server is still busy with that key)', async () => {
    apiMock.mockRejectedValue(new ApiError('http', 409, 'busy'))
    expect(await sendThroughOutbox({ method: 'POST', path: 'orders/send', body: 1 })).toEqual({ status: 'waiting' })
    expect(await db.pending()).toHaveLength(1)
  })

  it('waits for the next person when nobody is signed in', async () => {
    apiMock.mockRejectedValue(new ApiError('signed_out', 401, 'Sign in'))
    expect(await sendThroughOutbox({ method: 'POST', path: 'orders/send', body: 1 })).toEqual({ status: 'waiting' })
    expect(await db.pending()).toHaveLength(1)
  })

  it('marks a refused write failed, never resends it, and goes on with the next', async () => {
    const failed = vi.fn()
    onOutbox('orders/send', { failed })
    const refused = new ApiError('http', 422, 'This order is already paid.')
    apiMock.mockRejectedValueOnce(refused).mockResolvedValueOnce({ ok: 1 })
    await db.enqueue({ method: 'POST', path: 'orders/send', body: 1 })
    await db.enqueue({ method: 'POST', path: 'orders/send', body: 2 })

    const results = [...(await flushOutbox()).values()]

    expect(results[0]).toEqual({ status: 'failed', error: refused })
    expect(results[1]).toEqual({ status: 'done', body: { ok: 1 } })
    expect(failed).toHaveBeenCalledWith(expect.objectContaining({ body: 1 }), refused)
    apiMock.mockClear()
    await flushOutbox()
    expect(apiMock).not.toHaveBeenCalled()
  })

  it('runs one flush at a time', async () => {
    let release: (v: unknown) => void = () => undefined
    apiMock.mockImplementationOnce(() => new Promise((r) => (release = r))).mockResolvedValue({})
    await db.enqueue({ method: 'POST', path: 'orders/send', body: 1 })

    const first = flushOutbox()
    const second = flushOutbox()
    await vi.waitFor(() => expect(apiMock).toHaveBeenCalledOnce())
    release({})
    await Promise.all([first, second])

    expect(apiMock).toHaveBeenCalledOnce()
  })
})
