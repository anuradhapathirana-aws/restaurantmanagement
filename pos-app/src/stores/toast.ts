/*
 * Toasts (spec §0.4; prototype toast()): bottom centre, at most 2 at once (the oldest
 * goes), 3.8 s, or 5.5 s with an action such as Undo or View tickets.
 * Plain functions as well as a hook, so routing and lib code can raise one.
 */
import { create } from 'zustand'

export const TOAST_MS = 3800
export const TOAST_ACTION_MS = 5500
export const TOAST_MAX = 2

export interface ToastAction {
  label: string
  run: () => void
}

export interface Toast {
  id: number
  message: string
  action?: ToastAction
}

interface ToastState {
  toasts: Toast[]
}

export const useToasts = create<ToastState>(() => ({ toasts: [] }))

let nextId = 0
const timers = new Map<number, ReturnType<typeof setTimeout>>()

export function dismissToast(id: number): void {
  clearTimeout(timers.get(id))
  timers.delete(id)
  useToasts.setState((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) }))
}

export function toast(message: string, action?: ToastAction): number {
  const id = ++nextId
  useToasts.setState((s) => {
    const toasts = [...s.toasts, { id, message, action }]
    for (const old of toasts.splice(0, Math.max(0, toasts.length - TOAST_MAX))) {
      clearTimeout(timers.get(old.id))
      timers.delete(old.id)
    }
    return { toasts }
  })
  timers.set(
    id,
    setTimeout(() => dismissToast(id), action ? TOAST_ACTION_MS : TOAST_MS),
  )
  return id
}
