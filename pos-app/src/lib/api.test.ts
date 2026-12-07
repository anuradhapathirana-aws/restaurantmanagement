import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, ApiError, handleSignedOut, setStaffSession } from './api'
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

describe('the staff session (F1)', () => {
  beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock)
    saveDevice({ token: 'device-token', serverUrl: '' })
  })
  afterEach(() => {
    setStaffSession(null)
    handleSignedOut(() => {})
    vi.unstubAllGlobals()
    fetchMock.mockReset()
    forgetDevice()
  })

  it('sends X-Staff-Session only while someone is signed in', async () => {
    fetchMock.mockImplementation(async () => json(200, {}))
    await api('terminal/config')
    expect(lastHeaders()['X-Staff-Session']).toBeUndefined()

    setStaffSession('S1|secret')
    await api('shifts', { method: 'POST', body: {} })
    expect(lastHeaders()['X-Staff-Session']).toBe('S1|secret')
  })

  it('a 401 for an ended staff session locks the screen; it does not unpair the terminal', async () => {
    const signedOut = vi.fn()
    handleSignedOut(signedOut)
    setStaffSession('S1|secret')
    fetchMock.mockResolvedValue(json(401, { message: 'Sign in again.', code: 'staff_session' }))

    await expect(api('shifts', { method: 'POST', body: {} })).rejects.toMatchObject({ kind: 'signed_out' })
    expect(signedOut).toHaveBeenCalledOnce()
  })

  it.each([
    ['the terminal guard', 'This terminal is not connected. Pair it again in Admin → Terminals.'],
    ['Sanctum, after Unpair deleted the token', 'Unauthenticated.'],
  ])('a 401 from %s is still "unauthorised", even while signed in', async (_from, message) => {
    const signedOut = vi.fn()
    handleSignedOut(signedOut)
    setStaffSession('S1|secret')
    fetchMock.mockResolvedValue(json(401, { message }))

    await expect(api('shifts', { method: 'POST', body: {} })).rejects.toMatchObject({ kind: 'unauthorised' })
    expect(signedOut).not.toHaveBeenCalled()
  })
})
