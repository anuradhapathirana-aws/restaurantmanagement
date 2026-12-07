/*
 * The menu (spec §2; architecture-plan §3.3a, §3.6): fetched once, kept in the terminal
 * database (`catalog`) and read from there at once on start-up, so the order screen works
 * with the server down. The server copy is checked with an ETag (304 when unchanged):
 * every device.version_check_minutes, and at once when MenuChanged arrives over Reverb.
 */
import { useEffect, useMemo } from 'react'
import { useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query'
import { api } from '@/lib/api'
import { terminalDb } from '@/lib/db'
import { useTerminal } from '@/stores/terminal'
import { indexMenu, type MenuIndex } from './selectors'
import type { Menu } from './types'

export const menuKey = (outletId: string | undefined) => ['menu', outletId ?? ''] as const

const cacheKey = (outletId: string) => `menu:${outletId}`

/** The server's ETag for a menu version (backend MenuController). */
export const menuEtag = (outletId: string, version: number) => `"menu-${outletId}-${version}"`

async function fetchMenu(client: QueryClient, outletId: string): Promise<Menu> {
  const db = terminalDb()
  const cached =
    client.getQueryData<Menu>(menuKey(outletId)) ?? (await db.get<Menu>('catalog', cacheKey(outletId)))
  try {
    const response = await api<{ data: Menu }>('menu', {
      headers: cached ? { 'If-None-Match': menuEtag(outletId, cached.version) } : undefined,
    })
    if (!response) {
      if (cached) return cached
      throw new Error('The server sent no menu.')
    }
    await db.put('catalog', cacheKey(outletId), response.data)
    return response.data
  } catch (error) {
    // Server down: keep taking orders from the cached menu.
    if (cached) return cached
    throw error
  }
}

/** Reload the menu now (MenuChanged); a no-op 304 when this terminal already has it. */
export function refreshMenu(client: QueryClient): Promise<void> {
  return client.invalidateQueries({ queryKey: ['menu'] })
}

export function useMenu(): { index: MenuIndex | null; failed: boolean } {
  const client = useQueryClient()
  const outletId = useTerminal((s) => s.config?.outlet.id)
  const minutes = useTerminal((s) => s.settings?.int('device.version_check_minutes') ?? 5)

  // Show the cached menu at once; the server check below replaces it if it changed.
  useEffect(() => {
    if (!outletId) return
    let live = true
    void terminalDb()
      .get<Menu>('catalog', cacheKey(outletId))
      .then((cached) => {
        if (live && cached && client.getQueryData(menuKey(outletId)) === undefined) {
          client.setQueryData(menuKey(outletId), cached)
        }
      })
    return () => {
      live = false
    }
  }, [client, outletId])

  const query = useQuery({
    queryKey: menuKey(outletId),
    queryFn: () => fetchMenu(client, outletId ?? ''),
    enabled: !!outletId,
    staleTime: Infinity,
    refetchInterval: Math.max(1, minutes) * 60_000,
    networkMode: 'always',
  })

  const index = useMemo(() => (query.data ? indexMenu(query.data) : null), [query.data])
  return { index, failed: query.isError && !query.data }
}
