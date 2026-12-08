/*
 * Sends the terminal's outbox (architecture-plan §3.3a): every write is saved in the terminal
 * database first (lib/db.ts), then sent in the order it was written, each with its own
 * Idempotency-Key, so a retry after a crash or a server outage never does the work twice.
 *
 * - The server can't be reached: everything waits, in order, for the next flush.
 * - The server refuses a write (an http error): it is marked failed and never resent; the
 *   feature that wrote it hears why.
 * - One flush at a time: a second call waits for the running one, then runs again.
 */
import { api, ApiError } from './api'
import { terminalDb, type OutboxEntry } from './db'

export type OutboxResult =
  | { status: 'done'; body: unknown }
  | { status: 'failed'; error: ApiError }
  | { status: 'waiting' }

export interface OutboxHandler {
  /** The server did it; `body` is its answer. */
  done?: (entry: OutboxEntry, body: unknown) => void
  /** The server refused it (validation, a paid order…). */
  failed?: (entry: OutboxEntry, error: ApiError) => void
}

const handlers = new Map<string, OutboxHandler>()

/** What a feature does when its writes (by path, e.g. "orders/send") are sent. */
export function onOutbox(path: string, handler: OutboxHandler): void {
  handlers.set(path, handler)
}

let running: Promise<Map<string, OutboxResult>> | null = null

async function run(): Promise<Map<string, OutboxResult>> {
  const results = new Map<string, OutboxResult>()
  const db = terminalDb()
  for (const entry of await db.pending()) {
    const handler = handlers.get(entry.path)
    try {
      const body = await api<unknown>(entry.path, { method: entry.method, body: entry.body, idempotencyKey: entry.key })
      await db.markDone(entry.key)
      results.set(entry.key, { status: 'done', body })
      handler?.done?.(entry, body)
    } catch (error) {
      if (!(error instanceof ApiError) || error.kind === 'network' || error.status === 409) {
        // Can't reach the server, or it is still busy with this key: stop here, keep the order.
        for (const left of await db.pending()) if (!results.has(left.key)) results.set(left.key, { status: 'waiting' })
        return results
      }
      if (error.kind === 'signed_out' || error.kind === 'unauthorised') {
        // Nobody signed in, or the terminal unpaired: wait for the next person, don't drop the write.
        results.set(entry.key, { status: 'waiting' })
        return results
      }
      await db.markFailed(entry.key, error.message)
      results.set(entry.key, { status: 'failed', error })
      handler?.failed?.(entry, error)
    }
  }
  return results
}

/** Sends every waiting write, in order. Resolves with what happened to each. */
export async function flushOutbox(): Promise<Map<string, OutboxResult>> {
  while (running) await running.catch(() => undefined)
  running = run()
  try {
    return await running
  } finally {
    running = null
  }
}

/** Saves a write first, then sends the outbox; resolves with what happened to this write. */
export async function sendThroughOutbox(entry: Pick<OutboxEntry, 'method' | 'path' | 'body'>): Promise<OutboxResult> {
  const saved = await terminalDb().enqueue(entry)
  const results = await flushOutbox()
  return results.get(saved.key) ?? { status: 'waiting' }
}
