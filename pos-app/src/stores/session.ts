/*
 * Who is signed in on this terminal. F1 fills it from PIN sign-in; until then the
 * development sign-in placeholder does. Permissions are `module.action` names from the
 * server (spec §0.7); the UI only hides what the server would refuse anyway.
 * Kept in memory only: a restart asks for the PIN again.
 */
import { create } from 'zustand'

export type Role = 'admin' | 'manager' | 'cashier' | 'waiter' | 'reception' | 'kitchen' | 'bar'

export interface SessionUser {
  id: string
  name: string
  /** The short name on the rail, e.g. "Nimali". */
  short: string
  role: Role
  permissions: string[]
  photoUrl?: string | null
}

interface SessionState {
  user: SessionUser | null
  /** The screen to open after the next sign-in (prototype S.next). */
  next: string | null
}

export const useSession = create<SessionState>(() => ({ user: null, next: null }))

export function signIn(user: SessionUser): void {
  useSession.setState({ user })
}

/** Lock: back to sign-in, remembering the screen to return to. */
export function lock(currentPath: string | null): void {
  useSession.setState({ user: null, next: currentPath })
}

export function can(user: SessionUser | null, permission: string): boolean {
  return !!user && user.permissions.includes(permission)
}
