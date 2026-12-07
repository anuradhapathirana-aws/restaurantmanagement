/*
 * Start-up: load the terminal (cached config first, then the server), then show the
 * screens. TanStack Query holds server data the features fetch (F1 onwards).
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { RouterProvider } from 'react-router'
import { useTerminal } from '@/stores/terminal'
import { posRouter } from './router'
import { NotConnected } from './screens'
import { TerminalEffects } from './TerminalEffects'

const queryClient = new QueryClient({
  defaultOptions: { queries: { retry: 1, refetchOnWindowFocus: false } },
})

export function App() {
  const status = useTerminal((s) => s.status)

  if (status === 'loading') return null
  if (status === 'unpaired' || status === 'unreachable') return <NotConnected reason={status} />

  return (
    <QueryClientProvider client={queryClient}>
      <TerminalEffects />
      <RouterProvider router={posRouter()} />
    </QueryClientProvider>
  )
}
