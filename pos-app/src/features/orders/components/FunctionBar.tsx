/*
 * Function bar (spec §2.2 item 6; prototype FGROUPS, fbarHTML): keys grouped by job, a
 * "+" free slot at the end. New modules add keys to a group or take the slot; they never
 * change the layout.
 *
 * Keys whose feature is not built yet stay disabled with "Comes with a later update."
 * (decision D3). The prototype's own reasons come first: "Add a dish first",
 * "Nothing sent yet", "Waiters can't do this".
 */
import { Icon, type PosIconName } from '@/components/pos'
import { toast } from '@/stores/toast'
import { roleLabel } from '../roles'

export const LATER = 'Comes with a later update.'

interface FKey {
  icon: PosIconName
  label: string
  title: string
  needs?: 'order' | 'sent'
  perm?: string
  /** Planned for a later phase: a dashed key with a dot (prototype "soon"). */
  phase?: string
  /** The feature that builds it; until then the key is disabled. */
  builtIn?: string
  /** Built: what the key does. */
  act?: FAct
}

export type FAct = 'reprint' | 'discount' | 'split' | 'void' | 'drawer' | 'cashup'

const GROUPS: Array<{ name: string; keys: FKey[] }> = [
  {
    name: 'Order',
    keys: [
      {
        icon: 'hold',
        label: 'Hold',
        title: 'Park this order and start another',
        needs: 'order',
        builtIn: 'F13',
      },
      {
        icon: 'reprint',
        label: 'Reprint',
        title: 'Reprint kitchen and bar tickets',
        needs: 'sent',
        act: 'reprint',
      },
    ],
  },
  {
    name: 'Bill',
    keys: [
      {
        icon: 'discount',
        label: 'Discount',
        title: 'Discount the whole order',
        needs: 'order',
        act: 'discount',
      },
      {
        icon: 'split',
        label: 'Split',
        title: 'Split the bill between guests',
        needs: 'order',
        act: 'split',
      },
      {
        icon: 'void',
        label: 'Void',
        title: 'Void the whole order (needs a manager)',
        needs: 'order',
        act: 'void',
      },
    ],
  },
  {
    name: 'Shift',
    keys: [
      {
        icon: 'drawer',
        label: 'Drawer',
        title: 'Open the cash drawer (logged as a no-sale)',
        perm: 'drawer.open',
        act: 'drawer',
      },
      {
        icon: 'cashup',
        label: 'Cash-up',
        title: 'Count the drawer and close the shift',
        perm: 'cashup.close',
        act: 'cashup',
      },
      { icon: 'customer', label: 'Customer', title: '', phase: 'Loyalty (phase 8)' },
    ],
  },
]

export function FunctionBar({
  hasLines,
  hasSent,
  can,
  role,
  onAct,
}: {
  hasLines: boolean
  hasSent: boolean
  can: (permission: string) => boolean
  role: string
  onAct: (act: FAct) => void
}) {
  const key = (k: FKey) => {
    if (k.phase) {
      return (
        <button
          key={k.label}
          type="button"
          className="fkey soon"
          title={`Planned: ${k.phase}`}
          onClick={() => toast(`${k.label} is planned for ${k.phase}. Its button is already in place.`)}
        >
          <Icon name={k.icon} />
          {k.label}
          <i aria-hidden="true" />
          <span className="sr">(planned)</span>
        </button>
      )
    }
    const allowed = !k.perm || can(k.perm)
    const ready = !k.needs || (k.needs === 'order' ? hasLines : hasSent)
    const why = !allowed
      ? `${roleLabel(role)}s can't do this`
      : !ready
        ? k.needs === 'order'
          ? 'Add a dish first'
          : 'Nothing sent yet'
        : k.act
          ? k.title
          : LATER
    const live = allowed && ready && !!k.act
    return (
      <button
        key={k.label}
        type="button"
        className="fkey"
        title={why}
        disabled={!live}
        onClick={live && k.act ? () => onAct(k.act as FAct) : undefined}
      >
        <Icon name={k.icon} />
        {k.label}
      </button>
    )
  }

  return (
    <div className="fbar" role="toolbar" aria-label="Order functions">
      {GROUPS.map((g, i) => (
        <div key={g.name} className="fgrp" role="group" aria-label={g.name}>
          {g.keys.map(key)}
          {i === GROUPS.length - 1 ? (
            <button
              type="button"
              className="fkey slot"
              title="Free slot for a future feature"
              onClick={() =>
                toast('Free slot. New modules can add their buttons here without changing the layout.')
              }
            >
              +
            </button>
          ) : null}
        </div>
      ))}
    </div>
  )
}
