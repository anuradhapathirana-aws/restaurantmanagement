/*
 * The terminal database (architecture-plan §3.3a): what this terminal keeps so a
 * restart, power cut or server outage never loses work.
 *
 * One interface, two sides: IndexedDB (Dexie) in browsers now; SQLite under Tauri in
 * F21. Feature code uses `TerminalDb` only, never Dexie directly.
 *
 * - Save first, then confirm: write the outbox entry here before the screen says it is
 *   done. Writes use strict durability, so they are on disk when the promise resolves.
 * - Never stored: PINs, card data, a manager's approval, the device token.
 *   `assertNoSecrets` refuses them.
 */
import Dexie, { type EntityTable } from 'dexie'
import { ulid } from 'ulid'

/** Key-value areas: the config and catalog caches, the unsent cart, the session and the drawer count in progress (F11). */
export type CacheArea = 'config' | 'catalog' | 'cart' | 'session' | 'cashup'

export type OutboxStatus = 'pending' | 'done' | 'failed'

export interface OutboxEntry {
  /** Order of writing; the outbox is sent in this order. */
  seq?: number
  /** Idempotency-Key for the server; the same on every retry. */
  key: string
  method: 'POST' | 'PUT' | 'PATCH' | 'DELETE'
  path: string
  body: unknown
  status: OutboxStatus
  createdAt: number
  /** Printed straight to the station printer while the server was unreachable (F21). */
  printedOffline?: boolean
  error?: string
}

export interface TerminalDb {
  get<T>(area: CacheArea, key: string): Promise<T | undefined>
  put(area: CacheArea, key: string, value: unknown): Promise<void>
  remove(area: CacheArea, key: string): Promise<void>
  /** Saves a write to send; resolves once it is on disk. */
  enqueue(entry: Pick<OutboxEntry, 'method' | 'path' | 'body' | 'printedOffline'>): Promise<OutboxEntry>
  pending(): Promise<OutboxEntry[]>
  markDone(key: string): Promise<void>
  markFailed(key: string, error: string): Promise<void>
  /** This terminal's own counter (offline ticket numbers); never repeats, even across restarts. */
  nextSequence(name: string): Promise<number>
}

const FORBIDDEN_KEYS = new Set([
  'pin',
  'manager_pin',
  'approver_pin',
  'approval_pin',
  'card_number',
  'pan',
  'cvv',
  'cvc',
  'track_data',
  'token',
  'device_token',
])

/** Throws if a value about to be stored holds a PIN, card data or a token (§3.3a). */
export function assertNoSecrets(value: unknown, path = ''): void {
  if (value === null || typeof value !== 'object') return
  for (const [k, v] of Object.entries(value as Record<string, unknown>)) {
    if (FORBIDDEN_KEYS.has(k.toLowerCase())) {
      throw new Error(`The terminal database never stores "${path}${k}"`)
    }
    assertNoSecrets(v, `${path}${k}.`)
  }
}

interface CacheRow {
  id: string
  value: unknown
}
interface SequenceRow {
  name: string
  value: number
}

class DexieTerminalDb extends Dexie {
  cache!: EntityTable<CacheRow, 'id'>
  outbox!: EntityTable<OutboxEntry, 'seq'>
  sequences!: EntityTable<SequenceRow, 'name'>

  constructor(name: string) {
    super(name, { chromeTransactionDurability: 'strict' })
    this.version(1).stores({
      cache: 'id',
      outbox: '++seq, &key, status',
      sequences: 'name',
    })
  }
}

const cacheId = (area: CacheArea, key: string): string => `${area}:${key}`

export function createDexieDb(name = 'pos-terminal'): TerminalDb {
  const db = new DexieTerminalDb(name)

  return {
    async get<T>(area: CacheArea, key: string) {
      return (await db.cache.get(cacheId(area, key)))?.value as T | undefined
    },
    async put(area, key, value) {
      assertNoSecrets(value)
      await db.cache.put({ id: cacheId(area, key), value })
    },
    async remove(area, key) {
      await db.cache.delete(cacheId(area, key))
    },
    async enqueue(entry) {
      assertNoSecrets(entry.body)
      const row: OutboxEntry = { ...entry, key: ulid(), status: 'pending', createdAt: Date.now() }
      row.seq = await db.outbox.add(row)
      return row
    },
    async pending() {
      return db.outbox.where('status').equals('pending').sortBy('seq')
    },
    async markDone(key) {
      await db.outbox.where('key').equals(key).modify({ status: 'done', error: undefined })
    },
    async markFailed(key, error) {
      await db.outbox.where('key').equals(key).modify({ status: 'failed', error })
    },
    async nextSequence(name) {
      return db.transaction('rw', db.sequences, async () => {
        const next = ((await db.sequences.get(name))?.value ?? 0) + 1
        await db.sequences.put({ name, value: next })
        return next
      })
    },
  }
}

let shared: TerminalDb | null = null

/** The app's terminal database. Asks the browser to keep it (never cleared under storage pressure). */
export function terminalDb(): TerminalDb {
  if (!shared) {
    shared = createDexieDb()
    void navigator.storage?.persist?.()
  }
  return shared
}
