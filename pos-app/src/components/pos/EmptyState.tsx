/*
 * Empty states always say what to do next (spec §0.4; prototype .empty), e.g.
 * "Tap a dish, or use 123 to add one by its code." or a no-match message with
 * a Clear search button.
 */
import { Button } from './Button'

export function EmptyState({
  message,
  action,
}: {
  message: string
  action?: { label: string; run: () => void }
}) {
  return (
    <div className="empty">
      {action ? <span>{message}</span> : message}
      {action ? (
        <Button size="sm" onClick={action.run}>
          {action.label}
        </Button>
      ) : null}
    </div>
  )
}
