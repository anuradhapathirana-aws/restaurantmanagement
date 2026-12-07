import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError } from './api'
import { forgetDevice, saveDevice } from './device'

const fetchMock = vi.fn<typeof fetch>()
const lastHeaders = () => fetchMock.mock.calls.at(-1)?.[1]?.headers as Record<string, string>

const json = (status: number, body: unknown) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

describe('api client', () => {
  beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock)
    saveDevice({ token: 'device-token', serverUrl: 'http://pos.lan/' })
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    fetchMock.mockReset()
    forgetDevice()
  })

  it('sends the device token to the configured server', async () => {
    fetchMock.mockResolvedValue(json(200, { data: 1 }))
    expect(await api('terminal/config', { query: { since: 4 } })).toEqual({ data: 1 })
    expect(fetchMock.mock.calls[0]?.[0]).toBe('http://pos.lan/api/terminal/config?since=4')
    expect(lastHeaders().Authorization).toBe('Bearer device-token')
    expect(lastHeaders()['Idempotency-Key']).toBeUndefined()
  })

  it('puts an Idempotency-Key on every write, reusing the one given', async () => {
    fetchMock.mockImplementation(async () => json(200, {}))
    await api('orders', { method: 'POST', body: {} })
    expect(lastHeaders()['Idempotency-Key']).toMatch(/^[0-9A-HJKMNP-TV-Z]{26}$/)
    await api('orders', { method: 'POST', body: {}, idempotencyKey: '01JABCDEFGHJKMNPQRSTVWXYZ0' })
    expect(lastHeaders()['Idempotency-Key']).toBe('01JABCDEFGHJKMNPQRSTVWXYZ0')
  })

  it('returns null for 304', async () => {
    fetchMock.mockResolvedValue(new Response(null, { status: 304 }))
    expect(await api('terminal/settings')).toBeNull()
  })

  it("shows the server's own message", async () => {
    fetchMock.mockResolvedValue(json(422, { message: 'Up to 2 decimals, e.g. 10 or 12.5.' }))
    await expect(api('x', { method: 'POST' })).rejects.toMatchObject({
      kind: 'http',
      status: 422,
      message: 'Up to 2 decimals, e.g. 10 or 12.5.',
    })
  })

  it('marks a revoked device token as unauthorised', async () => {
    fetchMock.mockResolvedValue(json(401, { message: 'Unauthenticated.' }))
    await expect(api('terminal/config')).rejects.toMatchObject({ kind: 'unauthorised' })
  })

  it("says it can't reach the hotel server when the network fails", async () => {
    fetchMock.mockRejectedValue(new TypeError('Failed to fetch'))
    const error = await api('terminal/config').catch((e: unknown) => e)
    expect(error).toBeInstanceOf(ApiError)
    expect(error).toMatchObject({ kind: 'network', message: "Can't reach the hotel server." })
  })
})
