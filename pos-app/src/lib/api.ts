/*
 * The only way the POS talks to the server.
 * - Authorization: Bearer <device token> (lib/device.ts).
 * - Every write (POST/PUT/PATCH/DELETE) carries an Idempotency-Key ULID. Pass the
 *   outbox entry's own key so a retry after a crash or timeout reuses it and the
 *   server returns the first result instead of doing the work twice.
 * - Errors become ApiError with the server's own message, which is written for staff.
 */
import { ulid } from 'ulid'
import { readDevice } from './device'

export type ApiErrorKind = 'network' | 'unauthorised' | 'http'

export class ApiError extends Error {
  readonly kind: ApiErrorKind
  readonly status: number
  readonly body: unknown

  constructor(kind: ApiErrorKind, status: number, message: string, body: unknown = null) {
    super(message)
    this.name = 'ApiError'
    this.kind = kind
    this.status = status
    this.body = body
  }
}

export interface ApiOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  body?: unknown
  query?: Record<string, string | number | undefined>
  /** Reuse the outbox entry's key; a new ULID is made when a write has none. */
  idempotencyKey?: string
  signal?: AbortSignal
}

/* The prototype's wording (status dialog, F13). Each screen adds what the person can do next. */
const NO_SERVER = "Can't reach the hotel server."
const NOT_CONNECTED = 'This terminal is not connected. Pair it again in Admin → Terminals.'

export function apiUrl(path: string, query?: ApiOptions['query']): string {
  const base = readDevice()?.serverUrl ?? ''
  const params = new URLSearchParams()
  for (const [k, v] of Object.entries(query ?? {})) {
    if (v !== undefined) params.set(k, String(v))
  }
  const qs = params.toString()
  return `${base}/api/${path.replace(/^\/+/, '')}${qs ? `?${qs}` : ''}`
}

/** Calls the API and returns the parsed JSON, or null for 204 and 304. */
export async function api<T>(path: string, options: ApiOptions = {}): Promise<T | null> {
  const method = options.method ?? 'GET'
  const headers: Record<string, string> = { Accept: 'application/json' }
  const token = readDevice()?.token
  if (token) headers.Authorization = `Bearer ${token}`
  if (options.body !== undefined) headers['Content-Type'] = 'application/json'
  if (method !== 'GET') headers['Idempotency-Key'] = options.idempotencyKey ?? ulid()

  let response: Response
  try {
    response = await fetch(apiUrl(path, options.query), {
      method,
      headers,
      body: options.body === undefined ? undefined : JSON.stringify(options.body),
      signal: options.signal,
    })
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error
    throw new ApiError('network', 0, NO_SERVER)
  }

  if (response.status === 204 || response.status === 304) return null

  const body: unknown = await response.json().catch(() => null)
  if (response.ok) return body as T

  const message =
    body && typeof body === 'object' && 'message' in body && typeof body.message === 'string' && body.message
      ? body.message
      : response.status === 401
        ? NOT_CONNECTED
        : `The server could not do this (error ${response.status}).`
  throw new ApiError(response.status === 401 ? 'unauthorised' : 'http', response.status, message, body)
}
