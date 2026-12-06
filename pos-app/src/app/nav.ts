/*
 * The rail's screens and who may open them (spec §0.4, §0.7, §0.8; prototype NAV,
 * NAV_DENY, canSee, homeView, fromHash). Hidden, not greyed: a screen shows only when
 * the role has its permission AND its module is on.
 */
import { editionLabel, isModuleOn } from '@/lib/modules'
import type { ModuleName, TerminalConfig } from '@/lib/settings'
import { can, type SessionUser } from '@/stores/session'

export type View = 'order' | 'tables' | 'rooms' | 'kitchen' | 'cashup'
export type IconName = 'order' | 'tables' | 'rooms' | 'kds' | 'cashup'

export interface NavItem {
  view: View
  label: string
  icon: IconName
  permission: string
  module?: ModuleName
}

export const NAV: readonly NavItem[] = [
  { view: 'order', label: 'Order', icon: 'order', permission: 'pos.use' },
  { view: 'tables', label: 'Tables', icon: 'tables', permission: 'pos.use', module: 'tables' },
  { view: 'rooms', label: 'Rooms', icon: 'rooms', permission: 'rooms.book', module: 'rooms' },
  { view: 'kitchen', label: 'Kitchen', icon: 'kds', permission: 'pos.use', module: 'kds' },
  { view: 'cashup', label: 'Cash-up', icon: 'cashup', permission: 'cashup.close' },
]

/** What a role without the permission is told when it opens the screen by link. */
export const NAV_DENY: Record<string, string> = {
  'pos.use': 'The order screens are for cashiers, waiters and managers.',
  'rooms.book': 'Room booking is for reception and managers.',
  'cashup.close': 'Cash-up needs a cashier, a receptionist or a manager.',
}

export const isView = (value: string): value is View => NAV.some((n) => n.view === value)

const navOf = (view: View): NavItem => NAV.find((n) => n.view === view) ?? NAV[0]!

const moduleOn = (item: NavItem, config: TerminalConfig | null): boolean =>
  !item.module || isModuleOn(config, item.module)

export function canSee(view: View, user: SessionUser | null, config: TerminalConfig | null): boolean {
  const item = navOf(view)
  return can(user, item.permission) && moduleOn(item, config)
}

/** The rail's buttons for this user, in order. */
export function visibleNav(user: SessionUser | null, config: TerminalConfig | null): NavItem[] {
  return NAV.filter((n) => canSee(n.view, user, config))
}

/** The role's first screen. */
export function homeView(user: SessionUser | null, config: TerminalConfig | null): View {
  return (visibleNav(user, config)[0] ?? NAV[0]!).view
}

/**
 * Where a link to `view` really goes, and the toast that explains a redirect
 * (prototype fromHash).
 */
export function resolveView(
  view: View,
  user: SessionUser | null,
  config: TerminalConfig | null,
): { view: View; toast: string | null } {
  if (canSee(view, user, config)) return { view, toast: null }
  const item = navOf(view)
  const toast = moduleOn(item, config)
    ? (NAV_DENY[item.permission] ?? null)
    : `${item.label} is not part of this installation (${editionLabel(config)} edition).`
  return { view: homeView(user, config), toast }
}
