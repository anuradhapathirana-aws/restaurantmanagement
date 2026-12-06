/*
 * Vitest: an in-memory IndexedDB for lib/db.ts. Testing Library cleans the DOM
 * after each test by itself, because `globals` is on in vite.config.ts.
 */
import 'fake-indexeddb/auto'
