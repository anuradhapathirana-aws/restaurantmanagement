/*
 * Who is signed in on this terminal (spec §1). PIN sign-in (features/auth) fills it.
 * Permissions are `module.action` names from the server (spec §0.7); the UI only hides
 * what the server would refuse anyway.
 *
 * The staff session ("{id}|{secret}") lives in lib/api.ts memory only: a restart asks
 * for the PIN again. F13 adds Carry on from the device's secure store.
 */
import { create } from 'zustand'
import { api, handleSignedOut, setStaffSession } from '@/lib/api'

export type Role = 'admin' | 'manager' | 'cashier' | 'waiter' | 'reception' | 'kitchen' | 'bar'

export interface SessionUser {
  id: string
  name: string
  /** The short name on the rail and in toasts, e.g. "Nimali". */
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

/**
 * Signs the person in on this terminal. `session` is the server's staff session from
 * POST /auth/pin; the development gallery signs in without one.
 */
export function signIn(user: SessionUser, session: string | null = null): void {
  if (session !== null) setStaffSession(session)
  useSession.setState({ user })
}

/** Ends the server session in the background: a Lock never waits for the server. */
export function endStaffSession(): void {
  api('auth/lock', { method: 'POST' }).catch(() => {
    /* Already ended, or the server is unreachable; the session expires on its own. */
  })
  setStaffSession(null)
}

/** Lock: back to sign-in, remembering the screen to return to. */
export function lock(currentPath: string | null): void {
  endStaffSession()
  useSession.setState({ user: null, next: currentPath })
}

export function can(user: SessionUser | null, permission: string): boolean {
  return !!user && user.permissions.includes(permission)
}

/* The server ended the session (switched off in Admin → Staff, or 16 hours): lock the screen. */
handleSignedOut(() => {
  setStaffSession(null)
  useSession.setState((s) => ({ user: null, next: s.next ?? currentPath() }))
})

function currentPath(): string | null {
  return typeof location === 'undefined' ? null : location.pathname
}
