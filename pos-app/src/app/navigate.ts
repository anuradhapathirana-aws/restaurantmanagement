/*
 * Moving to another screen from outside a component (a store or a flow such as Send's
 * after-step), like the prototype's go(). The shell registers the router's navigate.
 */
type Navigate = (path: string) => void

let navigate: Navigate | null = null

export function setNavigate(fn: Navigate | null): void {
  navigate = fn
}

export function goTo(path: string): void {
  navigate?.(path)
}
